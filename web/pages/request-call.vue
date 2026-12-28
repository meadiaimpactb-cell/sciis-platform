<script setup lang="ts">
/**
 * «اطلب اتصالًا» — an organisation with an asset or a project answers the council's first matching questions and is called
 * back: the request lands at the top of the call desk (admin → «دليل المكالمات»). The questions and their options are those
 * of the published call guide; the form is switched on and off in admin → content → «التصفية وطلب الاتصال».
 */
import { z } from 'zod'
import { acceptField, emailField, optionalText, phoneField, requiredChoice, requiredString, vmsg } from '~/utils/validation'

definePageMeta({ layout: 'default' })
interface Question { id: 'reg' | 'stage' | 'type' | 'amt', many: boolean, number: boolean, required: boolean, options: { key: string, label: string }[] }
interface CallForm { open: boolean, questions: Question[], sectors: { key: string, label: string }[], times: { key: string, label: string }[] }
const { t, locale } = useI18n()
const api = useApi()
const applicant = useApplicant()
const localePath = useLocalePath()
const { text } = await usePageContent('request-call')
const title = computed(() => text('title', 'requestCall.title'))
const lead = computed(() => text('lead', 'requestCall.lead'))
const siteUrl = useSiteUrl()
useSeo(() => ({ title: title.value, description: lead.value, jsonLd: { '@type': 'ContactPage', name: title.value, description: lead.value, about: { '@id': `${siteUrl}/#organization` } } }))
const { data: setup, refresh, status } = await useAsyncData(`call-request-${locale.value}`, () => api.get<{ data: CallForm }>('/public/call-request').then((r) => r.data).catch(() => null))
onMounted(() => { void refresh() }) // the page may be older than the guide

const asks = (id: Question['id']) => setup.value?.questions.find((q) => q.id === id)
const options = (list: { key: string, label: string }[] | undefined) => (list ?? []).map((o) => ({ value: o.key, label: o.label }))
// a question the guide asks must be answered; each field says so itself, so every gap shows at the first press
const asked = (id: Question['id']) => z.string().nullish().refine((a) => !asks(id)?.required || !!a, { error: () => vmsg('requiredNamed', { field: t(`requestCall.f.${id}Name`) }) })
const schema = z.object({
  name: requiredString('requestCall.f.name', 3, 190),
  sector: requiredChoice('requestCall.f.sector'),
  reg: asked('reg'), stage: asked('stage'), type: z.array(z.string()), amt: z.number().nullish(),
  contact_name: requiredString('requestCall.f.contact', 3, 120),
  phone: phoneField,
  email: z.union([z.literal(''), emailField]),
  best_time: z.string(),
  about: optionalText(1000),
  consent: acceptField,
  website: z.string().optional(),
})
const empty = { name: '', sector: '', reg: '', stage: '', type: [] as string[], amt: null as number | null, contact_name: '', phone: '', email: '', best_time: 'any', about: '', consent: false, website: '' }
const form = useZodForm(schema as never, { ...empty }, { aliases: { 'answers.reg': 'reg', 'answers.stage': 'stage', 'answers.type': 'type', 'answers.amt': 'amt' } })
const v = form.values as typeof empty
const errors = form.errors
const reference = ref<string | null>(null)
const done = ref<HTMLElement | null>(null)
const submit = () => form.submit(async () => {
  const answers = Object.fromEntries((setup.value?.questions ?? []).map((q) => [q.id, v[q.id]]).filter(([, a]) => a != null && a !== '' && !(Array.isArray(a) && !a.length)))
  const res = await api.post<{ data: { reference_no: string } }>('/public/call-request', {
    name: v.name.trim(), contact_name: v.contact_name.trim(), phone: v.phone, email: v.email.trim() || undefined, sector: v.sector,
    answers, best_time: v.best_time, about: v.about?.trim() || undefined, consent: v.consent, website: v.website || undefined,
  })
  reference.value = res.data.reference_no
  applicant.keep({ name: v.contact_name.trim(), org_name: v.name.trim(), phone: v.phone, email: v.email.trim() })
  await nextTick()
  done.value?.focus()
  done.value?.scrollIntoView({ block: 'center' })
})
const steps = ['send', 'call', 'next'] as const
</script>

<template>
  <div class="container-x grid gap-10 py-10 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-16 lg:py-16">
    <div>
      <h1 class="rc-title">{{ title }}</h1>
      <p class="mt-4 max-w-xl text-lg leading-8 text-t2">{{ lead }}</p>
      <ol class="steps mt-9 max-lg:hidden">
        <li v-for="(s, i) in steps" :key="s"><span class="steps__n" aria-hidden="true">{{ i + 1 }}</span><h2>{{ $t(`requestCall.steps.${s}.title`) }}</h2><p>{{ $t(`requestCall.steps.${s}.text`) }}</p></li>
      </ol>
      <div class="rc-photo pframe max-lg:hidden"><SitePhoto name="heritage-terrace" sizes="480px" /></div>
    </div>

    <div>
      <div v-if="reference" ref="done" tabindex="-1" class="card card-pad outline-none" role="status">
        <UiIcon name="phone" class="h-8 w-8 text-accent-text" />
        <h2 class="mt-4 font-display text-xl font-bold text-ink">{{ $t('requestCall.done.title') }}</h2>
        <p class="mt-2 leading-8 text-t2">{{ $t('requestCall.done.text') }}</p>
        <p class="mt-4 text-ink">{{ $t('requestCall.done.ref') }} <b class="num" dir="ltr">{{ reference }}</b></p>
        <div v-if="$btn('request-call.register') || $btn('request-call.prepare')" class="mt-7 border-t border-border pt-6">
          <p class="leading-8 text-t2">{{ $t('requestCall.done.register') }}</p>
          <div class="mt-4 flex flex-wrap gap-3"><AppButton v-if="$btn('request-call.register')" to="/auth/register?type=opportunity_owner">{{ $t('requestCall.done.registerCta') }}</AppButton><AppButton v-if="$btn('request-call.prepare')" to="/for-opportunity-owners" variant="secondary">{{ $t('requestCall.done.prepare') }}</AppButton></div>
        </div>
      </div>
      <EmptyState v-else-if="setup && !setup.open" icon="phone" :title="$t('requestCall.closed.title')" :text="$t('requestCall.closed.text')"><AppButton to="/contact">{{ $t('nav.contact') }}</AppButton></EmptyState>
      <EmptyState v-else-if="!setup && status !== 'pending'" icon="alert" :title="$t('directory.error.title')" :text="$t('directory.error.text')"><AppButton @click="refresh()">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
      <span v-else-if="!setup" class="skeleton block h-[34rem] rounded-2xl" aria-busy="true" />

      <form v-else class="card card-pad" novalidate @submit.prevent="submit">
        <fieldset class="rc-set">
          <legend>{{ $t('requestCall.groups.org') }}</legend>
          <div class="grid gap-5 sm:grid-cols-2">
            <FormField v-model="v.name" name="name" autocomplete="organization" :label="$t('requestCall.f.name')" :error="errors.name" required />
            <FormField v-model="v.sector" name="sector" type="select" :label="$t('requestCall.f.sector')" :options="options(setup.sectors)" :error="errors.sector" required />
          </div>
        </fieldset>
        <fieldset v-if="setup.questions.length" class="rc-set">
          <legend>{{ $t('requestCall.groups.asset') }}</legend>
          <FormField v-if="asks('stage')" v-model="v.stage" name="stage" type="radio-cards" :label="$t('requestCall.f.stage')" :options="options(asks('stage')!.options)" :error="errors.stage" :required="asks('stage')!.required" />
          <div class="grid gap-5 sm:grid-cols-2">
            <FormField v-if="asks('reg')" v-model="v.reg" name="reg" type="select" :label="$t('requestCall.f.reg')" :options="options(asks('reg')!.options)" :error="errors.reg" :required="asks('reg')!.required" />
            <CallsAmount v-if="asks('amt')" id="rc-amt" v-model="v.amt" :label="$t('requestCall.f.amtSar')" optional />
          </div>
          <FormField v-if="asks('type')" v-model="v.type" name="type" type="chips" :label="$t('requestCall.f.type')" :help="$t('requestCall.f.typeHelp')" :options="options(asks('type')!.options)" :error="errors.type" :required="asks('type')!.required" />
          <FormField v-model="v.about" name="about" type="textarea" :rows="3" :maxlength="1000" :label="$t('requestCall.f.about')" :placeholder="$t('requestCall.f.aboutHint')" :error="errors.about" />
        </fieldset>
        <fieldset class="rc-set">
          <legend>{{ $t('requestCall.groups.person') }}</legend>
          <div class="grid gap-5 sm:grid-cols-2">
            <FormField v-model="v.contact_name" name="contact_name" autocomplete="name" :label="$t('requestCall.f.contact')" :error="errors.contact_name" required />
            <PhoneField v-model="v.phone" name="phone" :label="$t('common.phone')" :error="errors.phone" required />
            <FormField v-model="v.email" name="email" type="email" autocomplete="email" ltr :label="$t('common.email')" :error="errors.email" />
            <FormField v-model="v.best_time" name="best_time" type="select" :label="$t('requestCall.f.time')" :options="options(setup.times)" required />
          </div>
        </fieldset>
        <div class="hidden" aria-hidden="true"><label for="rc-website">Website</label><input id="rc-website" v-model="v.website" type="text" tabindex="-1" autocomplete="off"></div>
        <FormField v-model="v.consent" class="mt-7" name="consent" type="checkbox" required :error="errors.consent"><template #label>{{ $t('requestCall.consent') }} <NuxtLink :to="localePath('/legal/privacy')" target="_blank" class="link">{{ $t('request.dialog.readText') }}</NuxtLink></template></FormField>
        <FormAlert class="mt-5" />
        <AppButton class="mt-6 max-sm:w-full" type="submit" size="lg" :loading="form.submitting.value"><UiIcon name="phone" />{{ $t('requestCall.submit') }}</AppButton>
      </form>
    </div>
  </div>
</template>

<style scoped>
.rc-title { font: 700 clamp(1.5rem, 2.7vw, 2.125rem)/1.5 var(--fd); color: rgb(var(--c-ink)); text-wrap: balance; }
.steps h2 { padding-top: 6px; font: 700 1.0625rem/1.7 var(--fd); color: var(--fg); }
.rc-photo { --pf-r: 20px; position: relative; height: 280px; max-width: 460px; margin-top: 40px; overflow: hidden; border-radius: 20px; }
.rc-set { display: grid; gap: 20px; min-width: 0; }
.rc-set + .rc-set { margin-top: 28px; padding-top: 24px; border-top: 1px solid rgb(var(--c-border)); }
/* a legend sits on its fieldset's border unless it floats */
.rc-set legend { float: inline-start; width: 100%; margin-bottom: 16px; font: 700 1.0625rem/1.7 var(--fd); color: rgb(var(--c-ink)); }
.rc-set legend + * { clear: both; }
</style>
