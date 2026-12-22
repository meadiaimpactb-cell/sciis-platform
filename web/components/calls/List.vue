<script setup lang="ts">
/** CALL — the opportunities beside the call: search, filters, who comes next, and the colour of what the team concluded. */
import { CALL_CATEGORIES, callCategory, callToday, type CallGuide, type CallRow } from '~/utils/calls'

export interface ListFilters { q: string, region: string, status: string, priority: string, mark: string, due: boolean }
const props = defineProps<{ rows: CallRow[], all: CallRow[], guide: CallGuide, current: string }>()
const filters = defineModel<ListFilters>({ required: true })
defineEmits<{ (e: 'open', id: string): void }>()
const { t } = useI18n()
const { date, number } = useFormat()
const today = callToday()
const regions = computed(() => [...new Set(props.all.map((r) => r.region).filter((r): r is string => !!r))].sort((a, b) => a.localeCompare(b, 'ar')))
const status = computed(() => Object.fromEntries(props.guide.statuses.map((s) => [s.id, s.label])))
const done = computed(() => props.all.filter((r) => r.status === 'done').length)
const due = computed(() => props.all.filter((r) => r.next_on && r.next_on <= today).length)
const active = computed(() => !!(filters.value.q || filters.value.region || filters.value.status || filters.value.priority || filters.value.mark || filters.value.due))
const clear = () => { filters.value = { q: '', region: '', status: '', priority: '', mark: '', due: false } }
/** The conclusion in words, beside its colour: the outcome, and the fast track of an exceptional opportunity. */
const concluded = (r: CallRow) => [
  r.outcome && t(`calls.triage.${r.outcome}`),
  r.exceptional && (r.account_manager ? t('calls.triage.fastWith', { name: r.account_manager }) : t('calls.triage.fast')),
]

// the open organisation stays in view while the list scrolls on its own
const box = ref<HTMLElement | null>(null)
watch(() => props.current, () => nextTick(() => {
  const item = box.value?.querySelector<HTMLElement>('[aria-current=true]')
  if (!item || !box.value || box.value.scrollHeight <= box.value.clientHeight) return
  const top = item.offsetTop - box.value.offsetTop
  if (top < box.value.scrollTop || top + item.offsetHeight > box.value.scrollTop + box.value.clientHeight) box.value.scrollTop = top - 60
}), { immediate: true })
</script>

<template>
  <section class="card flex flex-col overflow-hidden" :aria-label="$t('calls.list.title')">
    <div class="space-y-2.5 border-b border-border p-3">
      <input v-model="filters.q" type="search" class="input" :placeholder="$t('calls.list.search')" :aria-label="$t('common.search')">
      <div class="grid grid-cols-2 gap-2">
        <select v-model="filters.region" class="input" :aria-label="$t('calls.fields.region')"><option value="">{{ $t('calls.list.allRegions') }}</option><option v-for="r in regions" :key="r" :value="r">{{ r }}</option></select>
        <select v-model="filters.status" class="input" :aria-label="$t('calls.fields.status')"><option value="">{{ $t('calls.list.allStatuses') }}</option><option v-for="s in guide.statuses" :key="s.id" :value="s.id">{{ s.label }}</option></select>
        <select v-model="filters.priority" class="input" :aria-label="$t('calls.fields.priority')"><option value="">{{ $t('calls.list.allPriorities') }}</option><option v-for="p in ['1', '2', '3']" :key="p" :value="p">{{ $t(`calls.priorityLong.${p}`) }}</option></select>
        <select v-model="filters.mark" class="input" :aria-label="$t('calls.fields.list')"><option value="">{{ $t('calls.list.everyone') }}</option><option value="1">{{ $t('calls.list.mine') }}</option><option value="0">{{ $t('calls.list.undecided') }}</option><option value="-1">{{ $t('calls.list.excluded') }}</option></select>
      </div>
      <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-[0.8125rem] text-t2">
        <p role="status">{{ $t('calls.list.count', { n: number(rows.length), total: number(all.length), done: number(done) }) }}</p>
        <button v-if="active" type="button" class="link min-h-8 kbd-focus" @click="clear">{{ $t('calls.list.clear') }}</button>
      </div>
      <button v-if="due" type="button" class="chip w-full justify-center" :class="filters.due && 'chip-active'" :aria-pressed="filters.due" @click="filters = { ...filters, due: !filters.due }"><UiIcon name="calendar" />{{ $t('calls.list.due', { n: number(due) }, due) }}</button>
    </div>
    <ul v-if="rows.length" ref="box" class="min-h-0 flex-1 overflow-y-auto scrollbar-thin">
      <li v-for="r in rows" :key="r.id" class="border-b border-border last:border-0">
        <button type="button" class="lead-row kbd-focus" :class="callCategory(r) && `cat-row cat-${callCategory(r)}`" :aria-current="r.id === current" @click="$emit('open', r.id)">
          <span class="lead-row__p num" :class="`lead-row__p--${r.priority}`" :title="$t(`calls.priorityLong.${r.priority}`)"><span class="sr-only">{{ $t('calls.fields.priority') }}</span>{{ r.priority }}</span>
          <span class="min-w-0 flex-1">
            <span class="flex items-start gap-1.5">
              <UiIcon v-if="r.exceptional" name="bolt" class="lead-row__bolt mt-1" /><span v-if="r.exceptional" class="sr-only">{{ $t('calls.triage.exc') }}</span>
              <span class="min-w-0 flex-1 font-medium leading-6">{{ r.name }}</span>
              <UiIcon v-if="r.mark > 0" name="star" class="lead-row__star mt-1" /><span v-if="r.mark > 0" class="sr-only">{{ $t('calls.list.mine') }}</span>
            </span>
            <FactLine class="lead-row__meta" :items="[$t(`calls.origin.${r.origin}`), r.city, status[r.status]]" />
            <FactLine v-if="r.outcome || r.exceptional" class="lead-row__class" :items="concluded(r)" />
            <span v-if="r.origin === 'site'" class="lead-row__meta mt-0.5 flex items-center gap-1"><UiIcon name="phone" />{{ $t('calls.origin.asked', { date: date(r.requested_at) }) }}</span>
            <span v-if="r.next_on" class="lead-row__meta num mt-0.5 flex items-center gap-1" :class="r.next_on <= today && r.id !== current && 'text-danger'"><UiIcon name="calendar" />{{ date(r.next_on) }}</span>
          </span>
        </button>
      </li>
    </ul>
    <p v-else class="p-6 text-center text-sm text-muted">{{ $t('calls.list.none') }}</p>
    <ul class="lead-legend" :aria-label="$t('calls.triage.legend')">
      <li v-for="c in CALL_CATEGORIES" :key="c" :class="`cat-${c}`"><i aria-hidden="true" />{{ $t(`calls.triage.cat.${c}`) }}</li>
    </ul>
  </section>
</template>

<style scoped>
.lead-row { display: flex; width: 100%; gap: 10px; padding: 11px 12px; text-align: start; font-size: 0.875rem; color: rgb(var(--c-ink)); transition: background-color 150ms ease-out; }
.lead-row:not(.cat-row):hover { background: rgba(var(--fg-rgb), 0.04); }
.lead-row:focus-visible { outline-offset: -2px; --tw-ring-inset: inset; }
.lead-row__meta { font-size: 0.8125rem; line-height: 1.35rem; color: rgb(var(--c-muted)); }
/* on a tint the small print needs the stronger grey to stay readable */
.cat-row .lead-row__meta { color: rgb(var(--c-text)); }
.lead-row__class { font-size: 0.8125rem; line-height: 1.35rem; font-weight: 600; color: var(--cc); }
.lead-row__star { color: var(--chip-wait-icon); fill: currentColor; }
.lead-row__bolt { color: var(--cat-exc); fill: currentColor; }
/* the order to call in: 1 is filled, 3 is only an outline */
.lead-row__p { flex: none; display: grid; place-items: center; width: 24px; height: 24px; margin-top: 1px; border-radius: 7px; border: 1px solid rgba(var(--fg-rgb), 0.25); font-size: 0.75rem; font-weight: 600; }
.lead-row__p--1 { background: rgb(var(--c-ink)); border-color: transparent; color: rgb(var(--c-surface)); }
.lead-row__p--2 { background: rgba(var(--fg-rgb), 0.09); border-color: transparent; }
/* the open one: the accent on a plain row, a ring of its own colour on a classified one */
.lead-row[aria-current=true]:not(.cat-row) { background: rgba(var(--accent-rgb), 0.16); box-shadow: inset 3px 0 0 rgb(var(--accent-rgb)); }
[dir=rtl] .lead-row[aria-current=true]:not(.cat-row) { box-shadow: inset -3px 0 0 rgb(var(--accent-rgb)); }
.lead-row.cat-row[aria-current=true] { box-shadow: inset 0 0 0 2px var(--cc); }
.lead-legend { display: flex; flex-wrap: wrap; gap: 4px 14px; padding: 10px 12px; border-top: 1px solid rgb(var(--c-border)); font-size: 0.75rem; line-height: 1.25rem; color: rgb(var(--c-text)); }
.lead-legend li { display: inline-flex; align-items: center; gap: 6px; }
.lead-legend i { width: 9px; height: 9px; border-radius: 3px; background: var(--cc); }
@media (prefers-reduced-motion: reduce) { .lead-row { transition: none; } }
</style>
