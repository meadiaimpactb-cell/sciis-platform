<script setup lang="ts">
/** CALL — what the answers amount to so far, the matching card, the ready messages and what is still unanswered. */
import { CALL_AXES, VERDICT_TONE, labelOf, type CallGuide, type CallLead, type CallQuestion } from '~/utils/calls'
import { confirmDialog, toastError, toastSuccess } from '~/utils/notify'

const props = defineProps<{ lead: CallLead, guide: CallGuide, caller: string, missing: CallQuestion[] }>()
const { t } = useI18n()
const { number, date } = useFormat()
const { label } = useEnumLabel()
const followUp = computed(() => props.lead.texts.follow_up.replaceAll('{caller}', props.caller))
const card = computed(() => {
  const m = props.lead.match
  return [
    [t('calls.fields.sector'), props.lead.sector], [t('calls.fields.region'), labelOf(props.guide, 'reg', m.asked_region)], [t('calls.fields.stage'), labelOf(props.guide, 'stage', m.stage)],
    [t('calls.fields.type'), m.types.map((x) => labelOf(props.guide, 'type', x)).join('، ')], [t('calls.fields.amount'), m.amount ? t('calls.sar', { n: number(m.amount, { maximumFractionDigits: 0 }) }) : ''],
  ]
})
const copy = async (text: string) => {
  try { await navigator.clipboard.writeText(text); toastSuccess(t('calls.copied')) } catch { toastError(t('calls.copyFailed')) }
}
const copySummary = async () => {
  const s = props.lead.texts.summary
  if (s.reveals && !(await confirmDialog(t('calls.lead.revealsTitle'), t('calls.lead.revealsText'), t('calls.lead.copyAnyway'), 'warning'))) return
  if (props.lead.answers.cons !== 'yes' && !(await confirmDialog(t('calls.lead.consentTitle'), t('calls.lead.consentText'), t('calls.lead.copyInternal'), 'warning'))) return
  await copy(s.text)
}
const goTo = (q: CallQuestion) => {
  const el = document.getElementById(`q-${q.id}`)
  el?.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' })
  el?.querySelector<HTMLElement>('input, select, textarea')?.focus({ preventScroll: true })
}
const print = () => window.print()
</script>

<template>
  <div class="card divide-y divide-border">
    <section class="p-5" aria-live="polite">
      <h3 class="sr-only">{{ $t('calls.lead.result') }}</h3>
      <StateChip :tone="VERDICT_TONE[lead.verdict]">{{ lead.verdict_label }}</StateChip>
      <dl class="mt-4 space-y-3">
        <div v-for="k in CALL_AXES" :key="k" class="grid grid-cols-[1fr_auto] items-baseline text-sm"><dt class="text-t2">{{ $t(`calls.axes.${k}`) }}</dt><dd class="num font-semibold text-ink">{{ lead.axes[k] }}%</dd><dd class="meter col-span-2" aria-hidden="true"><i :style="{ width: `${lead.axes[k]}%` }" /><b :style="{ insetInlineStart: `${guide.ready_at}%` }" /></dd></div>
      </dl>
      <p class="mt-3 text-[0.8125rem] leading-6 text-muted">{{ $t('calls.lead.internal', { n: guide.ready_at }) }}</p>
    </section>
    <section v-if="lead.blockers.length" class="p-5">
      <h3 class="flex items-center gap-2 text-sm font-semibold text-danger"><UiIcon name="alert" />{{ $t('calls.lead.blockers') }}</h3>
      <ul class="mt-2 space-y-1.5 text-sm leading-6 text-ink"><li v-for="b in lead.blockers" :key="b" dir="auto">{{ b }}</li></ul>
    </section>
    <section class="p-5">
      <h3 class="text-sm font-semibold text-ink">{{ $t('calls.lead.card') }}</h3>
      <dl class="mt-2.5 space-y-1.5 text-sm leading-6"><div v-for="[k, v] in card" :key="String(k)" class="flex justify-between gap-4"><dt class="shrink-0 text-muted">{{ k }}</dt><dd class="text-end font-medium text-ink" dir="auto">{{ v || '—' }}</dd></div></dl>
      <p v-if="lead.account" class="mt-3 border-t border-border pt-3 text-sm leading-6 text-t2">{{ $t('calls.lead.registered', { date: date(lead.account.since) }) }}<NuxtLink v-if="lead.account.opportunity" class="link block" :to="$localePath(`/app/admin/opportunities/${lead.account.opportunity.uuid}`)">{{ lead.account.opportunity.name }} ({{ label('opportunityStatus', lead.account.opportunity.status) }})</NuxtLink></p>
    </section>
    <section class="space-y-2 p-5 print:hidden">
      <h3 class="mb-3 text-sm font-semibold text-ink">{{ $t('calls.lead.after') }}</h3>
      <AppButton variant="secondary" block @click="copy(followUp)"><UiIcon name="copy" />{{ $t('calls.lead.copyFollowUp') }}</AppButton>
      <AppButton v-if="lead.whatsapp" variant="secondary" block :href="`https://wa.me/${lead.whatsapp}?text=${encodeURIComponent(followUp)}`"><UiIcon name="message" />{{ $t('calls.lead.sendFollowUp') }}</AppButton>
      <AppButton variant="secondary" block @click="copySummary"><UiIcon name="copy" />{{ $t('calls.lead.copySummary') }}</AppButton>
      <AppButton variant="ghost" block @click="print"><UiIcon name="print" />{{ $t('calls.print') }}</AppButton>
    </section>
    <section v-if="lead.started && missing.length" class="p-5 print:hidden">
      <h3 class="text-sm font-semibold text-ink">{{ $t('calls.lead.missing') }}</h3>
      <ul class="mt-2 space-y-0.5"><li v-for="q in missing" :key="q.id"><button type="button" class="w-full rounded-lg px-2 py-1.5 text-start text-sm leading-6 text-t2 transition hover:bg-ink/5 hover:text-ink kbd-focus" dir="auto" @click="goTo(q)">{{ q.text }}</button></li></ul>
    </section>
  </div>
</template>

<style scoped>
.meter { position: relative; height: 6px; margin-top: 6px; border-radius: 3px; background: rgba(var(--fg-rgb), 0.1); }
.meter i { display: block; height: 100%; border-radius: 3px; background: rgb(var(--accent-rgb)); transition: width 250ms ease-out; }
/* the level each axis has to reach */
.meter b { position: absolute; top: -3px; width: 2px; height: 12px; background: rgb(var(--c-ink)); }
@media (prefers-reduced-motion: reduce) { .meter i { transition: none; } }
</style>
