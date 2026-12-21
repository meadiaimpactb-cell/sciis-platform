<script setup lang="ts">
/** CALL — the council's own editor of the call guide: questions, statuses, points, texts, expected questions and versions. */
import { CALL_AXES, type CallGuide, type CallQuestion } from '~/utils/calls'
import { confirmDialog, toastApiError, toastSuccess } from '~/utils/notify'

definePageMeta({ layout: 'portal', middleware: ['role'], roles: [] })
interface Payload { guide: CallGuide, system: { questions: Record<string, string[]>, statuses: string[] }, versions: { id: number, by: string | null, at: string }[] }
const { t } = useI18n()
useHead({ title: t('calls.guide.title') })
const api = useApi()
const auth = useAuthStore()
const { dateTime, number } = useFormat()
const allowed = computed(() => auth.canAny('calls.manage') && auth.canAny('settings.manage'))
const guide = ref<CallGuide | null>(null)
const system = ref<Payload['system']>({ questions: {}, statuses: [] })
const versions = ref<Payload['versions']>([])
let stored = ''
const dirty = computed(() => !!guide.value && JSON.stringify(guide.value) !== stored)
const take = (p: Payload) => {
  // PHP writes an empty map as a list
  system.value = { ...p.system, questions: { ...p.system.questions } }
  versions.value = p.versions
  stored = JSON.stringify(p.guide)
  guide.value = JSON.parse(stored) as CallGuide
}
const page = useAsyncResource(async () => { if (allowed.value) take((await api.get<{ data: Payload }>('/admin/call-guide')).data); return true })

const tab = ref('questions')
const tabs = computed(() => ['questions', 'points', 'texts', 'faq', 'statuses', 'versions'].map((key) => ({ key, label: t(`calls.guide.tabs.${key}`) })))
const uid = (p: string) => `${p}_${Date.now().toString(36)}`
function move<T>(list: T[], i: number, by: -1 | 1) { const [x] = list.splice(i, 1); list.splice(i + by, 0, x!) }

// ---------------------------------------------------------------- one question
const editing = ref<{ section: number, index: number | null, question: CallQuestion } | null>(null)
const add = (section: number) => { editing.value = { section, index: null, question: { id: uid('q'), text: '', note: '', type: 'text', required: false, active: true, judge: false, scoring: null, options: [], show: null } } }
const keep = (q: CallQuestion) => { const e = editing.value!; const list = guide.value!.sections[e.section]!.questions; if (e.index == null) list.push(q); else list[e.index] = q; editing.value = null }
const removeQuestion = () => { const e = editing.value!; if (e.index != null) guide.value!.sections[e.section]!.questions.splice(e.index, 1); editing.value = null }
const removable = (s: CallGuide['sections'][number]) => !s.questions.some((q) => q.id in system.value.questions)

const sum = (w: Record<string, number>) => Object.values(w).reduce((a, b) => a + (Number(b) || 0), 0)
const APPLICATION = ['asset', 'value', 'commercial', 'partnership', 'market', 'uplift', 'commitment']
const TEXTS = [['intro', 3], ['promise', 2], ['closing', 3], ['follow_up', 12], ['summary_title', 1], ['summary_note', 2]] as const
const HOLDERS: Partial<Record<(typeof TEXTS)[number][0], string[]>> = { intro: ['contact', 'caller', 'organization'], follow_up: ['contact', 'caller', 'organization', 'asset', 'documents', 'date'] }

const busy = ref(false)
const save = async () => {
  if (!guide.value) return
  busy.value = true
  try { take((await api.put<{ data: Payload }>('/admin/call-guide', { guide: guide.value })).data); toastSuccess(t('calls.guide.saved')) } catch (e) { void toastApiError(e) } finally { busy.value = false }
}
const discard = () => { guide.value = JSON.parse(stored) as CallGuide }
const restore = async (version: number) => {
  if (!(await confirmDialog(t('calls.guide.restoreTitle'), t('calls.guide.restoreText'), t('calls.guide.restore'), 'warning'))) return
  try { take((await api.post<{ data: Payload }>('/admin/call-guide/restore', { version })).data); toastSuccess(t('calls.guide.restored')) } catch (e) { void toastApiError(e) }
}
onBeforeRouteLeave(() => (dirty.value ? confirmDialog(t('calls.guide.leaveTitle'), t('calls.guide.leaveText'), t('calls.guide.leaveYes'), 'warning') : true))
const warn = (e: BeforeUnloadEvent) => { if (dirty.value) e.preventDefault() }
onMounted(() => window.addEventListener('beforeunload', warn))
onBeforeUnmount(() => window.removeEventListener('beforeunload', warn))
const holder = (h: string) => `{${h}}`
</script>

<template>
  <div>
    <PageHeader :title="$t('calls.guide.title')" :sub="$t('calls.guide.sub')" icon="pencil"><template #actions><AppButton variant="secondary" to="/app/admin/calls"><UiIcon name="arrow" class="ltr:rotate-180" />{{ $t('calls.guide.back') }}</AppButton></template></PageHeader>
    <InlineAlert v-if="!allowed" tone="warning" :title="$t('portal.roleGate.title')">{{ $t('portal.roleGate.text') }}</InlineAlert>
    <EmptyState v-else-if="page.error.value && !guide" icon="alert" :title="$t('directory.error.title')"><AppButton @click="page.refresh()">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <div v-else-if="!guide" class="space-y-4" aria-busy="true"><span v-for="i in 3" :key="i" class="skeleton block h-40 rounded-2xl" /></div>
    <template v-else>
      <Tabs v-model="tab" class="mb-6" :tabs="tabs" />
      <div class="pb-24">
        <div v-if="tab === 'questions'" id="panel-questions" role="tabpanel" aria-labelledby="tab-questions" class="space-y-5">
          <section v-for="(s, si) in guide.sections" :key="s.id" class="card p-5 sm:p-6">
            <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)_180px_auto] md:items-end">
              <div><label class="label" :for="`st-${s.id}`">{{ $t('calls.guide.sectionTitle') }}</label><input :id="`st-${s.id}`" v-model="s.title" class="input font-semibold" maxlength="120"></div>
              <div><label class="label" :for="`sn-${s.id}`">{{ $t('calls.guide.sectionNote') }}</label><input :id="`sn-${s.id}`" v-model="s.note" class="input" maxlength="300" dir="auto"></div>
              <div><label class="label" :for="`sa-${s.id}`">{{ $t('calls.guide.axis') }}</label><select :id="`sa-${s.id}`" v-model="s.axis" class="input"><option v-for="k in CALL_AXES" :key="k" :value="k">{{ $t(`calls.axes.${k}`) }}</option></select></div>
              <div class="flex"><button type="button" class="icon-btn kbd-focus" :disabled="si === 0" :aria-label="$t('calls.guide.up', { v: s.title })" @click="move(guide.sections, si, -1)"><UiIcon name="chevron-up" /></button><button type="button" class="icon-btn kbd-focus" :disabled="si === guide.sections.length - 1" :aria-label="$t('calls.guide.down', { v: s.title })" @click="move(guide.sections, si, 1)"><UiIcon name="chevron-down" /></button><button v-if="removable(s)" type="button" class="icon-btn kbd-focus" :aria-label="$t('calls.guide.removeSection', { v: s.title })" @click="guide.sections.splice(si, 1)"><UiIcon name="trash" /></button></div>
            </div>
            <ol class="mt-5 divide-y divide-border border-y border-border">
              <li v-for="(q, qi) in s.questions" :key="q.id" class="flex items-center gap-2 py-2.5" :class="!q.active && 'opacity-60'">
                <div class="min-w-0 flex-1"><p class="text-[0.9375rem] leading-7 text-ink" dir="auto">{{ q.text }}</p><FactLine class="text-[0.8125rem] leading-6 text-muted" :items="[$t(`calls.guide.types.${q.type}`), q.options.length ? $t('calls.guide.optionCount', { n: q.options.length }, q.options.length) : null, q.required && $t('common.required'), q.scoring && $t('calls.guide.scored'), q.show && $t('calls.guide.conditional'), !q.active && $t('calls.guide.off')]" /></div>
                <div class="flex shrink-0"><button type="button" class="icon-btn max-sm:!hidden kbd-focus" :disabled="qi === 0" :aria-label="$t('calls.guide.up', { v: q.text })" @click="move(s.questions, qi, -1)"><UiIcon name="chevron-up" /></button><button type="button" class="icon-btn max-sm:!hidden kbd-focus" :disabled="qi === s.questions.length - 1" :aria-label="$t('calls.guide.down', { v: q.text })" @click="move(s.questions, qi, 1)"><UiIcon name="chevron-down" /></button><button type="button" class="icon-btn kbd-focus" :aria-label="$t('calls.guide.edit', { v: q.text })" @click="editing = { section: si, index: qi, question: q }"><UiIcon name="pencil" /></button></div>
              </li>
            </ol>
            <AppButton class="mt-4" size="sm" variant="secondary" @click="add(si)"><UiIcon name="plus" />{{ $t('calls.guide.newQuestion') }}</AppButton>
          </section>
          <AppButton variant="secondary" @click="guide.sections.push({ id: uid('s'), title: $t('calls.guide.newSection'), note: '', axis: 'readiness', questions: [] })"><UiIcon name="plus" />{{ $t('calls.guide.newSection') }}</AppButton>
        </div>

        <div v-else-if="tab === 'points'" id="panel-points" role="tabpanel" aria-labelledby="tab-points" class="grid items-start gap-5 lg:grid-cols-2">
          <SectionCard :title="$t('calls.guide.afterCalls')" :sub="$t('calls.guide.afterCallsSub')">
            <div v-for="k in CALL_AXES" :key="k" class="weight"><label :for="`w-${k}`">{{ $t(`calls.axes.${k}`) }}</label><input :id="`w-${k}`" v-model.number="guide.weights[k]" type="number" min="0" max="100" class="input num" dir="ltr"></div>
            <p class="weight weight--sum" :class="sum(guide.weights) !== 100 && 'text-danger'" role="status">{{ $t('calls.guide.sum') }}<span class="num">{{ number(sum(guide.weights)) }}</span></p>
            <div class="weight mt-4 border-t border-border pt-4"><label for="w-ready">{{ $t('calls.guide.readyAt') }}<span class="block text-[0.8125rem] font-normal leading-6 text-muted">{{ $t('calls.guide.readyAtHelp') }}</span></label><input id="w-ready" v-model.number="guide.ready_at" type="number" min="1" max="100" class="input num" dir="ltr"></div>
          </SectionCard>
          <SectionCard :title="$t('calls.guide.beforeCalls')" :sub="$t('calls.guide.beforeCallsSub')">
            <div v-for="k in APPLICATION" :key="k" class="weight"><label :for="`a-${k}`">{{ $t(`calls.guide.application.${k}`) }}</label><input :id="`a-${k}`" v-model.number="guide.application_weights[k]" type="number" min="0" max="100" class="input num" dir="ltr"></div>
            <p class="weight weight--sum" :class="sum(guide.application_weights) !== 100 && 'text-danger'" role="status">{{ $t('calls.guide.sum') }}<span class="num">{{ number(sum(guide.application_weights)) }}</span></p>
          </SectionCard>
        </div>

        <div v-else-if="tab === 'texts'" id="panel-texts" role="tabpanel" aria-labelledby="tab-texts" class="card space-y-6 p-5 sm:p-6">
          <div v-for="[k, n] in TEXTS" :key="k"><label class="label" :for="`t-${k}`">{{ $t(`calls.guide.texts.${k}`) }}</label><textarea :id="`t-${k}`" v-model="guide.texts[k]" class="input leading-7" :rows="n" :maxlength="k === 'follow_up' ? 3000 : 1500" dir="auto" /><p v-if="HOLDERS[k]" class="help leading-6">{{ $t('calls.guide.holders') }} <span v-for="h in HOLDERS[k]" :key="h" class="me-3 inline-block"><bdi dir="ltr" class="font-semibold text-ink">{{ holder(h) }}</bdi> {{ $t(`calls.guide.holder.${h}`) }}</span></p></div>
        </div>

        <div v-else-if="tab === 'faq'" id="panel-faq" role="tabpanel" aria-labelledby="tab-faq" class="space-y-4">
          <div v-for="(f, i) in guide.faq" :key="i" class="card flex items-start gap-2 p-5"><div class="min-w-0 flex-1 space-y-3"><input v-model="f.question" class="input font-semibold" maxlength="200" dir="auto" :aria-label="$t('calls.guide.faqQuestion', { n: i + 1 })"><textarea v-model="f.answer" class="input leading-7" rows="2" maxlength="1000" dir="auto" :aria-label="$t('calls.guide.faqAnswer', { n: i + 1 })" /></div><button type="button" class="icon-btn kbd-focus" :aria-label="$t('calls.guide.faqRemove', { n: i + 1 })" @click="guide.faq.splice(i, 1)"><UiIcon name="trash" /></button></div>
          <AppButton variant="secondary" @click="guide.faq.push({ question: '', answer: '' })"><UiIcon name="plus" />{{ $t('calls.guide.faqAdd') }}</AppButton>
        </div>

        <div v-else-if="tab === 'statuses'" id="panel-statuses" role="tabpanel" aria-labelledby="tab-statuses" class="card max-w-2xl p-5 sm:p-6">
          <p class="mb-4 text-sm leading-6 text-t2">{{ $t('calls.guide.statusesHelp') }}</p>
          <ul class="space-y-2"><li v-for="(s, i) in guide.statuses" :key="s.id" class="flex items-center gap-1"><input v-model="s.label" class="input" maxlength="60" :aria-label="$t('calls.guide.status', { n: i + 1 })"><button type="button" class="icon-btn shrink-0 kbd-focus" :disabled="i === 0" :aria-label="$t('calls.guide.up', { v: s.label })" @click="move(guide.statuses, i, -1)"><UiIcon name="chevron-up" /></button><button type="button" class="icon-btn shrink-0 kbd-focus" :disabled="i === guide.statuses.length - 1" :aria-label="$t('calls.guide.down', { v: s.label })" @click="move(guide.statuses, i, 1)"><UiIcon name="chevron-down" /></button><button type="button" class="icon-btn shrink-0 kbd-focus" :disabled="system.statuses.includes(s.id)" :aria-label="$t('calls.guide.removeStatus', { v: s.label })" @click="guide.statuses.splice(i, 1)"><UiIcon name="trash" /></button></li></ul>
          <AppButton class="mt-4" size="sm" variant="secondary" @click="guide.statuses.push({ id: uid('s'), label: '' })"><UiIcon name="plus" />{{ $t('calls.guide.addStatus') }}</AppButton>
        </div>

        <div v-else id="panel-versions" role="tabpanel" aria-labelledby="tab-versions" class="card max-w-2xl p-5 sm:p-6">
          <p class="mb-3 text-sm leading-6 text-t2">{{ $t('calls.guide.versionsHelp') }}</p>
          <ul class="divide-y divide-border">
            <li v-for="(v, i) in versions" :key="v.id" class="flex flex-wrap items-center gap-3 py-3 text-sm"><span class="min-w-0 flex-1"><span class="num block font-medium text-ink">{{ dateTime(v.at) }}</span><span class="text-muted">{{ v.by }}</span></span><StateChip v-if="i === 0" tone="ok">{{ $t('calls.guide.inUse') }}</StateChip><AppButton v-else size="sm" variant="secondary" @click="restore(v.id)">{{ $t('calls.guide.restore') }}</AppButton></li>
            <li class="flex flex-wrap items-center gap-3 py-3 text-sm"><span class="min-w-0 flex-1 font-medium text-ink">{{ $t('calls.guide.original') }}</span><StateChip v-if="!versions.length" tone="ok">{{ $t('calls.guide.inUse') }}</StateChip><AppButton v-else size="sm" variant="secondary" @click="restore(0)">{{ $t('calls.guide.restore') }}</AppButton></li>
          </ul>
        </div>
      </div>
      <div v-if="dirty" class="save-bar"><p class="text-sm font-medium text-ink" role="status">{{ $t('calls.guide.unsaved') }}</p><span class="flex gap-2"><AppButton variant="ghost" @click="discard">{{ $t('calls.guide.discard') }}</AppButton><AppButton :loading="busy" @click="save">{{ $t('calls.guide.save') }}</AppButton></span></div>
    </template>
    <CallsGuideQuestion v-if="guide" :question="editing?.question ?? null" :guide="guide" :system="system.questions" :is-new="editing?.index == null" @close="editing = null" @save="keep" @remove="removeQuestion" />
  </div>
</template>

<style scoped>
.weight { display: flex; align-items: center; justify-content: space-between; gap: 16px; min-height: 52px; font-size: 0.9375rem; line-height: 1.6rem; color: rgb(var(--c-ink)); }
.weight .input { width: 92px; flex: none; }
.weight--sum { font-weight: 600; border-top: 1px solid rgb(var(--c-border)); }
.weight--sum.text-danger { color: rgb(var(--c-bad)); }
.save-bar { position: sticky; bottom: 16px; z-index: 20; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px 12px 20px; border-radius: 18px; border: 1px solid rgb(var(--c-border)); background: rgb(var(--c-surface)); box-shadow: 0 8px 24px rgb(20 28 70 / 0.14); }
@media (max-width: 1023px) { .save-bar { bottom: 84px; } }
</style>
