<script setup lang="ts">
/**
 * Investment profile wizard (council specification, step 3 of the sign-up): 1 sectors (chips), 2 yearly amount (slider
 * and number), 3 one stage (+ risk appetite), 4 regions and instruments, 5 experience and declarations. Every change
 * is saved on its own (PUT /investor/profile, the step's section only); the completion and the number of listings
 * that match right now follow live (POST /investor/directory/match-count). The file can be sent from 80 %.
 * Documents and the rest of the membership file: /app/investor/membership-file.
 */
import { RISK_APPETITES } from '~/types/enums'
import { parseApiError } from '~/utils/apiError'
import { toastError } from '~/utils/notify'

definePageMeta({ layout: 'portal', middleware: ['investor'] })
const { t } = useI18n()
useHead({ title: t('iw.profile.title') })
const api = useApi()
const auth = useAuthStore()
const tax = useTaxonomyStore()
await tax.load().catch(() => {})
const { data: options } = await useDirectoryOptions()
const { label } = useEnumLabel()
const { locale } = useI18n()
const termLabel = (x: { label_ar: string, label_en: string }) => (locale.value === 'en' ? x.label_en || x.label_ar : x.label_ar)
const { moneyText } = useMoney()

type Term = { id: number, key: string }
type ProfileApi = {
  basics?: Record<string, unknown> & { how_heard?: Term | null }
  interests?: { focus_areas?: string[], annual_amount?: number | null, stage_preference?: string | null, risk_appetite?: string | null, regions?: Term[], investment_types?: Term[] }
  experience?: Record<string, unknown>
  declarations?: Record<string, unknown>
  completion_percent?: number
  missing_items?: string[]
}
const f = reactive({
  focus_areas: [] as string[], annual_amount: null as number | null, stage_preference: null as string | null, risk_appetite: null as string | null,
  region_ids: [] as number[], investment_type_ids: [] as number[],
  country: '', city: '', job_title: '', preferred_contact: null as string | null, how_heard_id: null as number | null,
  experience_years: null as number | null, prior_investments_count: null as number | null, experience_desc: '', conflicts_disclosure: '', commit_meetings: false,
})
const percent = ref(0)
const ready = ref(false)
const apply = (p: ProfileApi) => {
  const i = p.interests ?? {}; const b = p.basics ?? {}; const e = p.experience ?? {}; const d = p.declarations ?? {}
  Object.assign(f, {
    focus_areas: i.focus_areas ?? [], annual_amount: i.annual_amount ?? null, stage_preference: i.stage_preference ?? null, risk_appetite: i.risk_appetite ?? null,
    region_ids: (i.regions ?? []).map((x) => x.id), investment_type_ids: (i.investment_types ?? []).map((x) => x.id),
    country: (b.country as string) ?? '', city: (b.city as string) ?? '', job_title: (b.job_title as string) ?? '', preferred_contact: (b.preferred_contact as string) ?? null, how_heard_id: b.how_heard?.id ?? null,
    experience_years: (e.experience_years as number) ?? null, prior_investments_count: (e.prior_investments_count as number) ?? null, experience_desc: (e.experience_desc as string) ?? '',
    conflicts_disclosure: (d.conflicts_disclosure as string) ?? '', commit_meetings: !!d.commit_meetings,
  })
  percent.value = p.completion_percent ?? 0
}
onMounted(async () => {
  try { apply((await api.get<{ data: ProfileApi }>('/investor/profile')).data) } catch { /* empty profile */ }
  await nextTick(); ready.value = true
  // a new profile starts from what was looked for in the quick search; the change is saved like any other
  const looked = useLookingFor().read()
  if (looked) {
    const area = ({ real_estate: 'real_estate', waqf: 'waqf', heritage_tourism: 'heritage', professional: 'professional' } as Record<string, string>)[(looked.category ?? '').replace('-', '_')]
    if (area && !f.focus_areas.length) f.focus_areas = [area]
    if (looked.stage && !looked.stage.includes(',') && !f.stage_preference) f.stage_preference = looked.stage
    const regions = tax.list('regions').filter((x) => (looked.region ?? '').split(',').includes(x.key)).map((x) => x.id)
    if (regions.length && !f.region_ids.length) f.region_ids = regions
    useLookingFor().clear()
  }
  count()
})

const STEPS = ['sectors', 'amount', 'stage', 'where', 'experience'] as const
type Step = (typeof STEPS)[number]
const route = useRoute()
const step = ref(Math.min(4, Math.max(0, (Number(route.query.step) || 1) - 1)))
const stepKey = computed<Step>(() => STEPS[step.value]!)
const steps = computed(() => STEPS.map((k) => ({ key: k, label: t(`iw.profile.steps.${k}`) })))
const payload = (k: Step) => {
  const n = (v: unknown) => (v === '' || v === null || v === undefined ? null : Number(v))
  const s = (v: string) => (v.trim() === '' ? null : v.trim())
  switch (k) {
    case 'sectors': return { interests: { focus_areas: f.focus_areas } }
    case 'amount': return { interests: { annual_amount: n(f.annual_amount) } }
    case 'stage': return { interests: { stage_preference: f.stage_preference, risk_appetite: f.risk_appetite } }
    case 'where': return { interests: { region_ids: f.region_ids, investment_type_ids: f.investment_type_ids } }
    default: return {
      basics: { country: s(f.country), city: s(f.city), job_title: s(f.job_title), preferred_contact: f.preferred_contact, how_heard_id: n(f.how_heard_id) },
      experience: { experience_years: n(f.experience_years), prior_investments_count: n(f.prior_investments_count), experience_desc: s(f.experience_desc) },
      declarations: { conflicts_disclosure: s(f.conflicts_disclosure), commit_meetings: f.commit_meetings },
    }
  }
}

// ---- autosave: each change of the open step is saved after a short pause
const saveState = ref<'idle' | 'saving' | 'saved' | 'error'>('idle')
let saveTimer: ReturnType<typeof setTimeout> | undefined
const save = async (k: Step) => {
  saveState.value = 'saving'
  try {
    const res = await api.put<{ data: ProfileApi }>('/investor/profile', payload(k))
    percent.value = res.data.completion_percent ?? percent.value
    saveState.value = 'saved'
  } catch (e) {
    saveState.value = 'error'
    toastError(parseApiError(e).message)
  }
}
const FIELDS: Record<Step, (keyof typeof f)[]> = {
  sectors: ['focus_areas'], amount: ['annual_amount'], stage: ['stage_preference', 'risk_appetite'], where: ['region_ids', 'investment_type_ids'],
  experience: ['country', 'city', 'job_title', 'preferred_contact', 'how_heard_id', 'experience_years', 'prior_investments_count', 'experience_desc', 'conflicts_disclosure', 'commit_meetings'],
}
for (const k of STEPS) {
  watch(() => FIELDS[k].map((x) => JSON.stringify(f[x])).join('|'), () => {
    if (!ready.value) return
    clearTimeout(saveTimer)
    saveState.value = 'saving'
    saveTimer = setTimeout(() => save(k), 800)
  })
}
const go = async (i: number) => {
  if (saveTimer && saveState.value === 'saving') { clearTimeout(saveTimer); await save(stepKey.value) }
  step.value = Math.max(0, Math.min(STEPS.length - 1, i))
}

// ---- live count of matching listings
const matching = ref<{ opportunities: number, startups: number } | null>(null)
let countTimer: ReturnType<typeof setTimeout> | undefined
const count = () => {
  clearTimeout(countTimer)
  countTimer = setTimeout(async () => {
    try {
      matching.value = (await api.post<{ data: { opportunities: number, startups: number } }>('/investor/directory/match-count', {
        focus: f.focus_areas, stage: f.stage_preference, amount: f.annual_amount, region_ids: f.region_ids, investment_type_ids: f.investment_type_ids,
      })).data
    } catch { matching.value = null }
  }, 400)
}
watch(() => [f.focus_areas, f.stage_preference, f.annual_amount, f.region_ids, f.investment_type_ids].map((v) => JSON.stringify(v)).join('|'), () => { if (ready.value) count() })

const focusOpts = computed(() => (options.value?.focus_areas ?? []).map((o) => ({ value: o.key, label: o.label })))
const stageOpts = computed(() => (options.value?.stages ?? []).map((o) => ({ value: o.key, label: o.label, hint: t(`iw.profile.stageHint.${o.key}`) })))
const riskOpts = RISK_APPETITES.map((r) => ({ value: r, label: label('riskAppetite', r) }))
const regionOpts = computed(() => tax.list('regions').map((x) => ({ value: x.id, label: termLabel(x) })))
const instrumentOpts = computed(() => tax.list('investment_types').map((x) => ({ value: x.id, label: termLabel(x) })))
const heardOpts = computed(() => tax.list('how_heard').map((x) => ({ value: x.id, label: termLabel(x) })))
const contactOpts = [{ value: 'email', label: t('common.email') }, { value: 'phone', label: t('common.phone') }, { value: 'whatsapp', label: t('contact.whatsapp') }]
const MAX = 10_000_000
const amountModel = computed({ get: () => f.annual_amount ?? 0, set: (v: number) => { f.annual_amount = Number(v) || null } })
const canSubmit = computed(() => ['registered', 'needs_completion'].includes(String(auth.me?.membership?.status ?? '')))
</script>

<template>
  <div>
    <PageHeader :title="$t('iw.profile.title')" :sub="$t('iw.profile.sub')" />
    <div class="grid gap-6 lg:grid-cols-[minmax(0,8fr)_minmax(0,4fr)] lg:items-start">
      <SectionCard>
        <p class="text-sm font-semibold text-accent-text">{{ $t('auth.quick.stepOf', { n: 3, m: 3 }) }}<i class="sep" aria-hidden="true" />{{ $t('auth.quick.steps.profile') }}</p>
        <Stepper class="mt-4 border-y border-border py-4" :steps="steps" :current="step" clickable free @go="go" />
        <div class="mt-6 min-h-[18rem]">
          <template v-if="stepKey === 'sectors'">
            <h2 class="font-display text-xl font-bold text-ink">{{ $t('iw.profile.q.sectors') }}</h2>
            <p class="mt-1 text-t2">{{ $t('iw.profile.h.sectors') }}</p>
            <FormField v-model="f.focus_areas" class="mt-5" type="chips" name="focus_areas" :label="$t('iw.profile.steps.sectors')" :options="focusOpts" />
          </template>
          <template v-else-if="stepKey === 'amount'">
            <h2 class="font-display text-xl font-bold text-ink">{{ $t('iw.profile.q.amount') }}</h2>
            <p class="mt-1 text-t2">{{ $t('iw.profile.h.amount') }}</p>
            <p class="mt-6 font-display text-3xl font-bold text-ink num" aria-live="polite">{{ f.annual_amount ? moneyText(f.annual_amount) : '—' }}</p>
            <label for="amount-range" class="sr-only">{{ $t('iw.profile.steps.amount') }}</label>
            <input id="amount-range" v-model.number="amountModel" type="range" min="0" :max="MAX" step="50000" class="mt-4 w-full accent-[rgb(var(--c-teal-700))]" :aria-valuetext="f.annual_amount ? moneyText(f.annual_amount) : '0'">
            <div class="mt-1 flex justify-between text-xs text-muted num"><span>0</span><span>{{ moneyText(MAX) }}+</span></div>
            <FormField v-model="f.annual_amount" class="mt-5 max-w-xs" type="number" name="annual_amount" ltr :min="0" :step="10000" :label="$t('iw.profile.amountExact')" :help="$t('iw.profile.amountHelp')" />
          </template>
          <template v-else-if="stepKey === 'stage'">
            <h2 class="font-display text-xl font-bold text-ink">{{ $t('iw.profile.q.stage') }}</h2>
            <FormField v-model="f.stage_preference" class="mt-5" type="radio-cards" name="stage_preference" :label="$t('iw.profile.steps.stage')" :options="stageOpts" />
            <FormField v-model="f.risk_appetite" class="mt-6" type="radio-cards" name="risk_appetite" :label="$t('auth.register.riskAppetite')" :options="riskOpts" />
          </template>
          <template v-else-if="stepKey === 'where'">
            <h2 class="font-display text-xl font-bold text-ink">{{ $t('iw.profile.q.where') }}</h2>
            <FormField v-model="f.region_ids" class="mt-5" type="chips" name="region_ids" :label="$t('auth.register.regions')" :options="regionOpts" />
            <FormField v-model="f.investment_type_ids" class="mt-6" type="chips" name="investment_type_ids" :label="$t('iw.profile.instruments')" :options="instrumentOpts" />
          </template>
          <template v-else>
            <h2 class="font-display text-xl font-bold text-ink">{{ $t('iw.profile.q.experience') }}</h2>
            <div class="mt-5 grid gap-5 sm:grid-cols-3">
              <FormField v-model="f.country" name="country" :label="$t('auth.register.country')" />
              <FormField v-model="f.city" name="city" :label="$t('auth.register.city')" />
              <FormField v-model="f.job_title" name="job_title" :label="$t('auth.register.jobTitle')" />
            </div>
            <div class="mt-5 grid gap-5 sm:grid-cols-2">
              <FormField v-model="f.experience_years" type="number" name="experience_years" ltr :min="0" :label="$t('auth.register.experienceYears')" />
              <FormField v-model="f.prior_investments_count" type="number" name="prior_investments_count" ltr :min="0" :label="$t('auth.register.priorInvestmentsCount')" />
            </div>
            <FormField v-model="f.experience_desc" class="mt-5" type="textarea" name="experience_desc" :rows="3" :label="$t('auth.register.experienceDesc')" />
            <div class="mt-5 grid gap-5 sm:grid-cols-2">
              <FormField v-model="f.preferred_contact" type="select" name="preferred_contact" :label="$t('auth.register.preferredContact')" :options="contactOpts" />
              <FormField v-model="f.how_heard_id" type="select" name="how_heard_id" :label="$t('auth.register.howHeard')" :options="heardOpts" />
            </div>
            <FormField v-model="f.conflicts_disclosure" class="mt-5" type="textarea" name="conflicts_disclosure" :rows="3" :label="$t('auth.register.conflicts')" />
            <FormField v-model="f.commit_meetings" class="mt-5" type="checkbox" name="commit_meetings" :label="$t('auth.register.commitMeetings')" />
            <p class="mt-5 text-sm text-t2">{{ $t('iw.profile.documents') }} <NuxtLink :to="$localePath('/app/investor/membership-file')" class="link">{{ $t('iw.profile.documentsCta') }}</NuxtLink></p>
          </template>
        </div>
        <div class="mt-8 flex items-center justify-between gap-3 border-t border-border pt-5">
          <AppButton v-if="step > 0" variant="secondary" @click="go(step - 1)">{{ $t('common.previous') }}</AppButton><span v-else />
          <span class="text-sm text-muted" aria-live="polite">{{ saveState === 'idle' ? '' : $t(`iw.profile.save.${saveState}`) }}</span>
          <AppButton v-if="step < STEPS.length - 1" @click="go(step + 1)">{{ $t('common.next') }}</AppButton>
          <AppButton v-else to="/app/investor/dashboard" variant="secondary">{{ $t('iw.profile.done') }}</AppButton>
        </div>
      </SectionCard>

      <aside class="space-y-6 lg:sticky lg:top-24">
        <SectionCard>
          <div class="flex items-center gap-4"><CompletionRing :percent="percent" :size="80" /><div><p class="font-semibold text-ink">{{ $t('iw.profile.completion') }}</p><p class="text-sm text-t2">{{ $t('iw.profile.completionHint') }}</p></div></div>
          <div class="mt-5">
            <MembershipSubmit v-if="canSubmit" :percent="percent" block />
            <p v-else class="text-sm text-t2">{{ $t('iw.profile.submitted') }}</p>
          </div>
        </SectionCard>
        <SectionCard :title="$t('iw.profile.liveTitle')">
          <p v-if="matching" class="text-t2" aria-live="polite"><span class="font-display text-2xl font-bold text-ink num">{{ matching.opportunities }}</span> {{ $t('iw.profile.liveOpp', {}, matching.opportunities) }}<i class="sep" aria-hidden="true" /><span class="font-display text-2xl font-bold text-ink num">{{ matching.startups }}</span> {{ $t('iw.profile.liveStartups', {}, matching.startups) }}</p>
          <p v-else class="text-sm text-muted">{{ $t('iw.profile.liveNone') }}</p>
          <p class="mt-2 text-xs text-muted">{{ $t('iw.profile.liveNote') }}</p>
        </SectionCard>
      </aside>
    </div>
  </div>
</template>
