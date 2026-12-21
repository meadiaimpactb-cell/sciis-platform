<script setup lang="ts">
/** CALL — one organisation during the call: how to reach it, what to watch for, the words, the questions and the result. */
import { CALL_KNOWN, VERDICT_TONE, hasAnswer, isAsked, type CallField, type CallGuide, type CallLead, type CallQuestion, type CallRow, type CallSection } from '~/utils/calls'
import { confirmDanger, toastApiError, toastError, toastSuccess } from '~/utils/notify'

const props = defineProps<{ id: string, row: CallRow, guide: CallGuide, fields: CallField[], caller: string, notes: boolean, hasNext: boolean }>()
const emit = defineEmits<{ (e: 'saved', lead: CallLead): void, (e: 'mark', value: -1 | 0 | 1): void, (e: 'back' | 'next' | 'deleted'): void, (e: 'edit', lead: CallLead): void }>()
const { t } = useI18n()
const { date, dateTime, relative } = useFormat()
const api = useApi()
const desk = useCallLead((lead) => emit('saved', lead))
const { lead: loaded, answers, call, state } = desk
const lead = computed(() => loaded.value as CallLead) // the markup reads it only once it is loaded
watch(() => props.id, (id) => { void desk.open(id) }, { immediate: true })
defineExpose({ flush: desk.flush, dirty: desk.dirty, take: desk.take })

const sections = computed(() => props.guide.sections.map((s) => ({ ...s, asked: s.questions.filter((q) => isAsked(q, answers.value)) })).filter((s) => s.asked.length))
const isMissing = (q: CallQuestion) => q.required && !hasAnswer(answers.value[q.id])
const missing = computed(() => sections.value.flatMap((s) => s.asked).filter(isMissing))
const progress = (s: CallSection & { asked: CallQuestion[] }) => `${s.asked.filter((q) => hasAnswer(answers.value[q.id])).length}/${s.asked.length}`
const say = (text: string) => text.replaceAll('{caller}', props.caller || t('calls.lead.yourName'))
const known = computed(() => CALL_KNOWN.map((k) => ({ key: k, label: props.fields.find((f) => f.key === k)?.label ?? k, value: loaded.value?.fields[k] ?? '' })).filter((f) => f.value))
const saveLabel = computed(() => (state.value === 'idle' ? '' : t(`calls.save.${state.value}`)))

const busy = ref(false)
const act = async (run: () => Promise<{ data: CallLead }>, done?: string) => {
  busy.value = true
  try { desk.take((await run()).data); if (done) toastSuccess(done) } catch (e) { void toastApiError(e) } finally { busy.value = false }
}
const attempt = () => act(() => api.post(`/admin/calls/${props.id}/attempts`), t('calls.lead.attemptSaved'))
const undo = (id: number) => act(() => api.del(`/admin/calls/${props.id}/attempts/${id}`))
const copyPhone = async () => { try { await navigator.clipboard.writeText(props.row.phone ?? ''); toastSuccess(t('calls.copied')) } catch { toastError(t('calls.copyFailed')) } }
const remove = async () => {
  if (!(await confirmDanger(t('calls.lead.deleteTitle'), t('calls.lead.deleteText', { name: props.row.name }), t('common.delete')))) return
  try { await api.del(`/admin/calls/${props.id}`); toastSuccess(t('calls.lead.deleted')); emit('deleted') } catch (e) { void toastApiError(e) }
}
const jump = (id: string) => document.getElementById(`s-${id}`)?.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
</script>

<template>
  <div class="min-w-0">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 lg:hidden print:hidden"><AppButton variant="link" @click="$emit('back')"><UiIcon name="arrow" class="ltr:rotate-180" />{{ $t('calls.lead.back') }}</AppButton></div>
    <div v-if="desk.error.value && !loaded"><EmptyState icon="alert" :title="$t('directory.error.title')"><AppButton @click="desk.load(id)">{{ $t('common.tryAgain') }}</AppButton></EmptyState></div>
    <div v-else-if="!loaded" class="space-y-4" aria-busy="true"><span class="skeleton block h-48 rounded-2xl" /><span class="skeleton block h-24 rounded-2xl" /><span class="skeleton block h-96 rounded-2xl" /></div>

    <div v-else class="grid items-start gap-5 2xl:grid-cols-[minmax(0,1fr)_292px]">
      <div class="min-w-0 space-y-4">
        <header class="card p-5 sm:p-6">
          <div class="flex flex-wrap items-center gap-2">
            <StateChip :tone="row.priority === 1 ? 'ok' : row.priority === 2 ? 'wait' : 'off'" icon="flag">{{ $t(`calls.priorityLong.${row.priority}`) }}</StateChip>
            <StateChip v-if="row.origin === 'site'" tone="off" icon="globe">{{ $t('calls.origin.askedRef', { ref: row.reference_no }) }}</StateChip>
            <StateChip v-if="row.team_marks" tone="off" icon="users">{{ $t('calls.lead.teamMarks', { n: row.team_marks }, row.team_marks) }}</StateChip>
          </div>
          <h2 class="mt-3 font-display text-xl font-bold leading-9 text-ink sm:text-[1.375rem]">{{ lead.name }}</h2>
          <FactLine class="mt-1 text-[0.9375rem] leading-7 text-t2" :items="[lead.contact_name, lead.contact_role, lead.city]" />
          <div class="mt-4 flex flex-wrap items-center gap-2 print:hidden">
            <a v-if="lead.phone" class="call-btn kbd-focus" :href="`tel:${row.whatsapp ? `+${row.whatsapp}` : lead.phone}`"><UiIcon name="phone" /><span class="sr-only">{{ $t('calls.lead.call') }}</span><span class="num" dir="ltr">{{ lead.phone }}</span></a>
            <AppButton v-if="lead.whatsapp" variant="secondary" :href="`https://wa.me/${lead.whatsapp}`"><UiIcon name="message" />{{ $t('calls.lead.whatsapp') }}</AppButton>
            <AppButton v-if="lead.phone" variant="secondary" icon :aria-label="$t('calls.lead.copyPhone')" @click="copyPhone"><UiIcon name="copy" /></AppButton>
            <AppButton variant="secondary" :loading="busy" @click="attempt"><UiIcon name="plus" />{{ $t('calls.lead.attempt') }}</AppButton>
          </div>
          <div class="mt-5 grid gap-4 border-t border-border pt-5 sm:grid-cols-2">
            <div><label class="label" for="call-status">{{ $t('calls.fields.status') }}</label><select id="call-status" class="input" :value="call.status" @change="desk.setCall('status', ($event.target as HTMLSelectElement).value)"><option v-for="s in guide.statuses" :key="s.id" :value="s.id">{{ s.label }}</option></select></div>
            <div><label class="label" for="call-next">{{ $t('calls.fields.next') }}</label><input id="call-next" type="date" class="input" :value="call.next_on" @input="desk.setCall('next_on', ($event.target as HTMLInputElement).value)"></div>
          </div>
          <details v-if="lead.attempt_log.length" class="mt-4 text-sm text-t2">
            <summary class="cursor-pointer kbd-focus">{{ $t('calls.lead.attempts', { n: lead.attempts, last: dateTime(lead.last_attempt) }, lead.attempts) }}</summary>
            <ul class="mt-2 space-y-1"><li v-for="a in lead.attempt_log" :key="a.id" class="flex flex-wrap items-center gap-x-3"><span class="num">{{ dateTime(a.at) }}</span><span>{{ a.by }}</span><button v-if="a.mine" type="button" class="link min-h-9 kbd-focus print:hidden" @click="undo(a.id)">{{ $t('calls.lead.undo') }}</button></li></ul>
          </details>
          <p v-if="lead.worked_by" class="mt-3 text-[0.8125rem] text-muted">{{ $t('calls.lead.workedBy', { name: lead.worked_by, when: relative(lead.worked_at) }) }}</p>
          <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-border pt-4 print:hidden">
            <AppButton size="sm" :variant="row.mark > 0 ? 'light' : 'secondary'" :aria-pressed="row.mark > 0" @click="$emit('mark', row.mark > 0 ? 0 : 1)"><UiIcon name="star" :style="row.mark > 0 ? 'fill: currentColor' : ''" />{{ $t(row.mark > 0 ? 'calls.lead.inList' : 'calls.lead.addToList') }}</AppButton>
            <AppButton size="sm" variant="ghost" :aria-pressed="row.mark < 0" @click="$emit('mark', row.mark < 0 ? 0 : -1)">{{ $t(row.mark < 0 ? 'calls.lead.restore' : 'calls.lead.exclude') }}</AppButton>
            <span class="ms-auto flex"><button type="button" class="icon-btn kbd-focus" :aria-label="$t('calls.lead.edit')" @click="$emit('edit', lead)"><UiIcon name="pencil" /></button><button type="button" class="icon-btn kbd-focus" :aria-label="$t('calls.lead.delete')" @click="remove"><UiIcon name="trash" /></button></span>
          </div>
        </header>

        <div v-if="lead.flags.length" class="rounded-2xl border border-warning/35 bg-warning/[0.08] p-5">
          <h3 class="flex items-center gap-2 text-[0.9375rem] font-semibold text-ink"><UiIcon name="alert" class="text-warning" />{{ $t('calls.lead.watch') }}</h3>
          <ul class="mt-2 list-disc space-y-1 ps-5 text-[0.9375rem] leading-7 text-ink marker:text-warning"><li v-for="f in lead.flags" :key="f" dir="auto">{{ f }}</li></ul>
        </div>
        <details class="card fold"><summary class="kbd-focus"><UiIcon name="file" />{{ $t('calls.lead.known') }}<UiIcon name="chevron-down" class="fold__v" /></summary>
          <dl class="grid gap-x-6 gap-y-3 px-5 pb-5 text-[0.9375rem] leading-7 sm:grid-cols-[180px_minmax(0,1fr)]"><template v-for="f in known" :key="f.key"><dt class="text-sm leading-7 text-muted">{{ f.label }}</dt><dd class="-mt-2 whitespace-pre-line break-words text-ink sm:mt-0" dir="auto">{{ f.value }}</dd></template></dl>
        </details>
        <details v-if="guide.faq.length" class="card fold"><summary class="kbd-focus"><UiIcon name="question" />{{ $t('calls.lead.faq') }}<UiIcon name="chevron-down" class="fold__v" /></summary>
          <dl class="space-y-4 px-5 pb-5 text-[0.9375rem] leading-7"><div v-for="f in guide.faq" :key="f.question"><dt class="font-semibold text-ink" dir="auto">{{ f.question }}</dt><dd class="text-t2" dir="auto">{{ f.answer }}</dd></div></dl>
        </details>

        <!-- always in sight during the call: the result so far, whether it is saved, and the five sections -->
        <nav class="call-bar print:hidden" :aria-label="$t('calls.lead.sections')">
          <div class="flex items-center gap-3 px-1 pb-2"><StateChip :tone="VERDICT_TONE[lead.verdict]">{{ lead.verdict_label }}</StateChip><span class="ms-auto text-[0.8125rem] text-t2" role="status">{{ saveLabel }}</span><button v-if="state === 'failed'" type="button" class="link text-[0.8125rem] kbd-focus" @click="desk.flush()">{{ $t('common.tryAgain') }}</button></div>
          <div class="flex gap-1.5 overflow-x-auto scrollbar-thin"><button v-for="s in sections" :key="s.id" type="button" class="call-bar__s kbd-focus" @click="jump(s.id)">{{ s.title }}<span class="num text-muted">{{ progress(s) }}</span></button></div>
        </nav>

        <div class="call-say"><p dir="auto">{{ say(lead.texts.intro) }}</p><p class="mt-2" dir="auto">{{ guide.texts.promise }}</p></div>
        <section v-for="s in sections" :id="`s-${s.id}`" :key="s.id" class="card scroll-mt-44 px-5 pb-2 pt-5 sm:px-6">
          <h3 class="font-display text-lg font-bold text-ink">{{ s.title }}</h3>
          <p v-if="notes && s.note" class="mt-1 text-[0.8125rem] leading-6 text-muted rtl:text-right" dir="auto">{{ s.note }}</p>
          <div class="mt-4"><CallsQuestion v-for="q in s.asked" :key="q.id" :q="q" :value="answers[q.id]" :notes="notes" :missing="isMissing(q)" @answer="(v) => desk.answer(q.id, v)" /></div>
        </section>
        <section class="card p-5 sm:p-6"><label class="label" for="call-notes">{{ $t('calls.fields.notes') }}</label><textarea id="call-notes" class="input" rows="4" maxlength="5000" dir="auto" :value="call.notes" @input="desk.setCall('notes', ($event.target as HTMLTextAreaElement).value)" /></section>
        <div class="call-say"><p dir="auto">{{ guide.texts.closing }}</p></div>
        <div v-if="hasNext" class="flex justify-end print:hidden"><AppButton variant="secondary" @click="$emit('next')">{{ $t('calls.lead.next') }}<UiIcon name="arrow" class="rtl:rotate-180" /></AppButton></div>
      </div>
      <CallsResult class="2xl:sticky 2xl:top-20 2xl:max-h-[calc(100vh-6rem)] 2xl:overflow-y-auto scrollbar-thin" :lead="lead" :guide="guide" :caller="caller" :missing="missing" />
    </div>
    <p class="hidden print:block print:mt-4 text-sm">{{ date(new Date().toISOString()) }}</p>
  </div>
</template>

<style scoped>
.call-btn { display: inline-flex; align-items: center; gap: 10px; min-height: 44px; padding: 0 20px; border-radius: 999px; background: var(--grad-teal); color: #07102A; font-weight: 600; font-size: 1rem; transition: filter 150ms ease-out; }
.call-btn:hover { filter: brightness(1.05); }
/* words to say aloud: larger and calm, with the teal edge of a quotation */
.call-say { padding: 16px 20px; border-inline-start: 3px solid rgb(var(--accent-rgb)); border-radius: 0 14px 14px 0; background: rgba(var(--accent-rgb), 0.09); font-size: 1.0625rem; line-height: 2rem; color: rgb(var(--c-ink)); }
[dir=rtl] .call-say { border-radius: 14px 0 0 14px; }
.fold summary { display: flex; align-items: center; gap: 10px; min-height: 52px; padding: 12px 20px; border-radius: 16px; font-size: 0.9375rem; font-weight: 600; color: rgb(var(--c-ink)); cursor: pointer; list-style: none; }
.fold summary::-webkit-details-marker { display: none; }
.fold__v { margin-inline-start: auto; transition: transform 200ms ease-out; }
.fold[open] .fold__v { transform: rotate(180deg); }
.call-bar { position: sticky; top: 64px; z-index: 20; margin-inline: -4px; padding: 10px 8px 8px; border-radius: 0 0 16px 16px; border: 1px solid rgb(var(--c-border)); border-top: 0; background: rgb(var(--c-surface)); }
.call-bar__s { display: inline-flex; flex: none; align-items: center; gap: 7px; min-height: 40px; padding: 0 12px; border-radius: 10px; font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-ink)); white-space: nowrap; transition: background-color 150ms ease-out; }
.call-bar__s:hover { background: rgba(var(--fg-rgb), 0.06); }
@media (prefers-reduced-motion: reduce) { .fold__v, .call-btn { transition: none; } }
@media print { .fold:not([open]) { display: none; } }
</style>
