<script setup lang="ts">
/**
 * CALL — the most attractive opportunities: before the calls (from the application) or after them, with the reasons, what
 * the team concluded about each and a quick note on what to do next.
 */
import { CALL_ANY_SECTOR, callCategory, callToday, downloadCsv, labelOf, optionsOf, sectorsOf, type CallGuide, type CallOutcome, type CallRow } from '~/utils/calls'
import { toastError, toastSuccess, toastWarning } from '~/utils/notify'

export interface ShortlistPatch { outcome?: CallOutcome | null, exceptional?: boolean, todo?: string | null }
const props = defineProps<{ rows: CallRow[], guide: CallGuide }>()
const emit = defineEmits<{ (e: 'open' | 'start', id: string): void, (e: 'mark', row: CallRow, value: -1 | 0 | 1): void, (e: 'classify', row: CallRow, patch: ShortlistPatch): void }>()
const { t } = useI18n()
const { number } = useFormat()
type View = 'mine' | 'team' | 'all' | 'excluded'
const f = reactive({ basis: props.rows.some((r) => r.started) ? 'post' : 'pre', count: '', sector: '', region: '', stage: '', type: '', max: null as number | null, least: null as number | null, view: 'mine' as View })
const post = computed(() => f.basis === 'post')

interface Item { row: CallRow, score: number | null, good: string[], check: string[] }
const reasons = (r: CallRow): Pick<Item, 'good' | 'check'> => {
  const called = post.value && r.started
  const good = called ? r.good : r.application_good
  const check = !post.value ? r.application_gaps : r.started ? r.gaps : [...r.gaps, ...r.application_gaps]
  return { good, check: r.blockers.length ? [t('calls.short.blocker', { what: r.blockers.join('، ') }), ...check] : check }
}
const all = computed<Item[]>(() => {
  const mine = f.view === 'mine'
  const seen = new Set<string>()
  return props.rows
    .filter((r) => mine || (!r.blockers.length && (!post.value || r.started)))
    .filter((r) => (!f.sector || r.sector === f.sector || r.sector === CALL_ANY_SECTOR) && (!f.region || r.match.region === f.region))
    .filter((r) => !post.value || ((!f.stage || r.match.stage === f.stage) && (!f.type || r.match.types.includes(f.type)) && (f.max == null || (r.match.amount != null && r.match.amount <= f.max))))
    .filter((r) => ({ mine: r.mark > 0, team: r.mark > 0 || r.team_marks > 0, all: r.mark >= 0, excluded: r.mark < 0 })[f.view])
    .map((row) => ({ row, score: post.value ? (row.started ? row.score : null) : row.application_score, ...reasons(row) }))
    .filter((x) => f.least == null || (x.score ?? -1) >= f.least)
    .sort((a, b) => Number(b.row.exceptional) - Number(a.row.exceptional) || Number(b.row.mark > 0) - Number(a.row.mark > 0) || (b.score ?? -1) - (a.score ?? -1) || b.row.application_score - a.row.application_score || (a.row.source_row ?? 1e9) - (b.row.source_row ?? 1e9))
    // an organisation registered twice shows once, with its better application
    .filter((x) => mine || !x.row.duplicate_of || (!seen.has(x.row.duplicate_of) && !!seen.add(x.row.duplicate_of)))
})
const list = computed(() => (f.count ? all.value.slice(0, Number(f.count)) : all.value))
const mineCount = computed(() => props.rows.filter((r) => r.mark > 0).length)
const region = (r: CallRow) => labelOf(props.guide, 'reg', r.match.region) || r.region || ''

const start = () => {
  const first = props.rows.find((r) => r.mark > 0)
  if (first) emit('start', first.id)
  else toastWarning(t('calls.short.emptyMine'))
}
const copy = async () => {
  const text = `${t('calls.short.copyTitle')}\n\n${list.value.map((x, i) => [
    `${i + 1}. ${x.row.name} (${x.score == null ? t('calls.short.waiting') : `${x.score}/100`})`, [x.row.sector, region(x.row)].filter(Boolean).join('، '), x.good.join('، '),
    x.check.length ? `${t('calls.short.check')} ${x.check.join('، ')}` : '',
  ].filter(Boolean).join('\n')).join('\n\n')}`
  try { await navigator.clipboard.writeText(text); toastSuccess(t('calls.copied')) } catch { toastError(t('calls.copyFailed')) }
}
const csv = () => downloadCsv(`sciis-shortlist-${callToday()}.csv`, [
  [t('calls.short.rank'), t('calls.short.score'), t('calls.list.mine'), t('calls.fields.organisation'), t('calls.fields.sector'), t('calls.fields.region'), t('calls.fields.contact'), t('calls.fields.phone'), t('calls.short.reasons'), t('calls.short.checkHead')],
  ...list.value.map((x, i) => [i + 1, x.score, x.row.mark > 0 ? t('common.yes') : '', x.row.name, x.row.sector, region(x.row), x.row.contact_name, x.row.phone, x.good.join('، '), x.check.join('، ')]),
])
const print = () => window.print()

// the quick note is saved a moment after the typing stops; what is on the screen is this caller's until then
const drafts = reactive<Record<string, string>>({})
const timers: Record<string, ReturnType<typeof setTimeout>> = {}
const todoOf = (r: CallRow) => drafts[r.id] ?? r.todo ?? ''
const sendTodo = (r: CallRow) => {
  clearTimeout(timers[r.id])
  delete timers[r.id]
  const text = drafts[r.id]
  if (text !== undefined && text.trim() !== (r.todo ?? '')) emit('classify', r, { todo: text.trim() || null })
}
const typeTodo = (r: CallRow, text: string) => {
  drafts[r.id] = text
  clearTimeout(timers[r.id])
  timers[r.id] = setTimeout(() => sendTodo(r), 800)
}
onBeforeUnmount(() => { for (const id of Object.keys(timers)) { const r = props.rows.find((x) => x.id === id); if (r) sendTodo(r) } })
const picks = computed(() => [
  { key: 'sector' as const, label: t('calls.fields.sector'), options: sectorsOf(props.rows).map((s) => ({ id: s, label: s })), show: true },
  { key: 'region' as const, label: t('calls.fields.region'), options: optionsOf(props.guide, 'reg'), show: true },
  { key: 'stage' as const, label: t('calls.fields.stage'), options: optionsOf(props.guide, 'stage'), show: post.value },
  { key: 'type' as const, label: t('calls.fields.type'), options: optionsOf(props.guide, 'type'), show: post.value },
])
</script>

<template>
  <div class="space-y-5">
    <div><h2 class="card-title">{{ $t('calls.short.title') }}</h2><p class="mt-1 max-w-3xl text-[0.9375rem] leading-7 text-t2">{{ $t(post ? 'calls.short.subPost' : 'calls.short.subPre') }}</p></div>
    <div class="card grid gap-4 p-5 print:hidden sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
      <div><label class="label" for="s-basis">{{ $t('calls.short.basis') }}</label><select id="s-basis" v-model="f.basis" class="input"><option value="post">{{ $t('calls.short.post') }}</option><option value="pre">{{ $t('calls.short.pre') }}</option></select></div>
      <div><label class="label" for="s-view">{{ $t('calls.short.view') }}</label><select id="s-view" v-model="f.view" class="input"><option v-for="v in ['mine', 'team', 'all', 'excluded']" :key="v" :value="v">{{ $t(`calls.short.views.${v}`) }}</option></select></div>
      <div><label class="label" for="s-count">{{ $t('calls.short.number') }}</label><select id="s-count" v-model="f.count" class="input"><option v-for="n in ['5', '10', '20']" :key="n" :value="n">{{ n }}</option><option value="">{{ $t('common.all') }}</option></select></div>
      <template v-for="p in picks" :key="p.key"><div v-if="p.show"><label class="label" :for="`s-${p.key}`">{{ p.label }}</label><select :id="`s-${p.key}`" v-model="f[p.key]" class="input"><option value="">{{ $t('common.all') }}</option><option v-for="o in p.options" :key="o.id" :value="o.id">{{ o.label }}</option></select></div></template>
      <CallsAmount v-if="post" id="s-max" v-model="f.max" :label="$t('calls.short.max')" />
      <CallsAmount id="s-least" v-model="f.least" :label="$t('calls.short.least')" />
    </div>
    <div class="flex flex-wrap items-center gap-2 print:hidden">
      <AppButton @click="start"><UiIcon name="phone" />{{ $t('calls.short.start') }}</AppButton>
      <AppButton variant="secondary" :disabled="!list.length" @click="copy"><UiIcon name="copy" />{{ $t('calls.short.copy') }}</AppButton>
      <AppButton variant="secondary" :disabled="!list.length" @click="csv"><UiIcon name="file" />{{ $t('calls.short.csv') }}</AppButton>
      <AppButton variant="ghost" :disabled="!list.length" @click="print"><UiIcon name="print" />{{ $t('calls.print') }}</AppButton>
      <p v-if="all.length" class="ms-auto text-sm text-t2" role="status">{{ $t('calls.short.shown', { n: number(list.length), total: number(all.length) }) }}</p>
    </div>

    <EmptyState v-if="!all.length" icon="star" :title="$t(f.view === 'mine' && !mineCount ? 'calls.short.emptyMine' : 'calls.short.empty')" :text="$t(f.view === 'mine' && !mineCount ? 'calls.short.emptyMineText' : post ? 'calls.short.emptyPost' : 'calls.short.emptyText')"><AppButton v-if="f.view === 'mine' && !mineCount" variant="secondary" @click="f.view = 'all'">{{ $t('calls.short.seeAll') }}</AppButton></EmptyState>
    <ol v-else class="card overflow-hidden divide-y divide-border">
      <li v-for="(x, i) in list" :key="x.row.id" class="pick" :class="callCategory(x.row) && `cat-row cat-${callCategory(x.row)}`">
        <span class="pick__n num" aria-hidden="true">{{ i + 1 }}</span>
        <div class="pick__s"><span class="num">{{ x.score ?? '—' }}</span><small>{{ $t(x.score == null ? 'calls.short.waiting' : 'calls.short.of100') }}</small></div>
        <div class="min-w-0">
          <h3 class="flex items-start gap-2 text-base font-semibold leading-7 text-ink"><UiIcon v-if="x.row.exceptional" name="bolt" class="pick__bolt" /><span>{{ x.row.name }}</span><UiIcon v-if="x.row.mark > 0" name="star" class="pick__star" /></h3>
          <FactLine v-if="x.row.exceptional" class="pick__fast" :items="[$t('calls.triage.cat.exc'), $t('calls.triage.fast'), x.row.account_manager ? $t('calls.triage.managerOf', { name: x.row.account_manager }) : null]" />
          <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1"><span class="cat-chip" :class="`src-${x.row.origin}`">{{ $t(`calls.origin.${x.row.origin}`) }}</span><FactLine class="min-w-0 text-sm leading-6 text-t2" :items="[x.row.sector, region(x.row), x.row.team_marks ? $t('calls.lead.teamMarks', { n: x.row.team_marks }, x.row.team_marks) : null]" /></div>
          <p v-if="x.row.match.asset || x.row.asset" class="mt-1 text-[0.9375rem] leading-7 text-t2" dir="auto">{{ x.row.match.asset || x.row.asset }}</p>
          <ul v-if="x.good.length" class="pick__r"><li v-for="g in x.good" :key="g" dir="auto"><UiIcon name="check" class="text-success" />{{ g }}</li></ul>
          <ul v-if="x.check.length" class="pick__r"><li v-for="g in x.check" :key="g" dir="auto"><UiIcon name="alert" class="text-warning" /><span class="sr-only">{{ $t('calls.short.check') }}</span>{{ g }}</li></ul>
        </div>
        <div class="pick__a print:hidden">
          <AppButton size="sm" variant="secondary" @click="$emit('open', x.row.id)">{{ $t('calls.short.open') }}</AppButton>
          <AppButton size="sm" variant="ghost" :aria-pressed="x.row.mark > 0" @click="$emit('mark', x.row, x.row.mark > 0 ? 0 : 1)">{{ $t(x.row.mark > 0 ? 'calls.short.remove' : 'calls.short.add') }}</AppButton>
          <AppButton size="sm" variant="ghost" @click="$emit('mark', x.row, x.row.mark < 0 ? 0 : -1)">{{ $t(x.row.mark < 0 ? 'calls.lead.restore' : 'calls.lead.exclude') }}</AppButton>
        </div>
        <div class="pick__more">
          <CallsTriage class="print:hidden" short :outcome="x.row.outcome" :exceptional="x.row.exceptional" @change="(p) => $emit('classify', x.row, p)" />
          <div class="mt-3 print:hidden"><label class="label" :for="`todo-${x.row.id}`">{{ $t('calls.short.todo') }}</label><textarea :id="`todo-${x.row.id}`" class="input pick__todo" rows="2" maxlength="2000" dir="auto" :placeholder="$t('calls.short.todoPh')" :value="todoOf(x.row)" @input="typeTodo(x.row, ($event.target as HTMLTextAreaElement).value)" @blur="sendTodo(x.row)" /></div>
          <p v-if="todoOf(x.row)" class="hidden text-sm leading-6 print:block" dir="auto"><b class="font-semibold">{{ $t('calls.short.todo') }}:</b> {{ todoOf(x.row) }}</p>
        </div>
      </li>
    </ol>

    <details class="card p-5 text-[0.9375rem] leading-7 text-t2 print:hidden">
      <summary class="cursor-pointer font-semibold text-ink kbd-focus">{{ $t('calls.short.how') }}</summary>
      <p class="mt-3"><b class="font-semibold text-ink">{{ $t('calls.short.post') }}:</b> {{ $t('calls.short.howPost', guide.weights) }}</p>
      <p class="mt-2"><b class="font-semibold text-ink">{{ $t('calls.short.pre') }}:</b> {{ $t('calls.short.howPre', guide.application_weights) }}</p>
      <p class="mt-2">{{ $t('calls.short.howNote') }}</p>
    </details>
  </div>
</template>

<style scoped>
.pick { display: grid; grid-template-columns: 32px 76px minmax(0, 1fr) 136px; gap: 4px 16px; align-items: start; padding: 20px; }
.pick__n { padding-top: 4px; font-size: 1.0625rem; font-weight: 600; color: rgb(var(--c-muted)); }
.pick__s { display: flex; flex-direction: column; }
.pick__s span { font-size: 1.625rem; line-height: 1.3; font-weight: 600; color: rgb(var(--c-ink)); }
.pick__s small { font-size: 0.78125rem; color: rgb(var(--c-muted)); }
.pick__star { margin-top: 5px; color: var(--chip-wait-icon); fill: currentColor; }
.pick__bolt { margin-top: 5px; color: var(--cat-exc); fill: currentColor; }
.pick__fast { font-size: 0.875rem; line-height: 1.6rem; font-weight: 600; color: var(--cat-exc); }
.pick__more { grid-column: 3 / -1; margin-top: 6px; }
.pick__todo { min-height: 64px; resize: vertical; background: rgb(var(--c-surface)); }
.pick__r { display: flex; flex-wrap: wrap; gap: 2px 18px; margin-top: 8px; font-size: 0.875rem; line-height: 1.6rem; color: rgb(var(--c-ink)); }
.pick__r li { display: inline-flex; align-items: flex-start; gap: 6px; min-width: 0; overflow-wrap: anywhere; }
.pick__r :deep(svg) { margin-top: 5px; }
.pick__a { display: grid; gap: 4px; }
@media (max-width: 767px) {
  .pick { grid-template-columns: 32px minmax(0, 1fr); padding: 18px 16px; }
  .pick > :not(.pick__n) { grid-column: 2; }
  .pick__n { grid-row: 1; padding-top: 6px; }
  .pick__s { flex-direction: row; align-items: baseline; gap: 6px; }
  .pick__a { display: flex; flex-wrap: wrap; margin-top: 10px; }
  .pick__more { grid-column: 2; }
}
@media print { .pick { grid-template-columns: 28px 70px minmax(0, 1fr); padding: 14px 16px; break-inside: avoid; } .pick__a { display: none; } .pick__more { grid-column: 3; margin-top: 2px; } }
</style>
