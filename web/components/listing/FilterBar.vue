<script setup lang="ts">
/**
 * Filters of a directory. Wide screens: one chip per filter that opens a small panel; phones: a full page with every
 * filter. Below them, what is applied and «مسح الكل». Every choice goes to the address (useListingList).
 */
import type { FacetOption } from '~/types/directory'
import type { ListingList, ListParam } from '~/composables/useListingList'

const props = defineProps<{ list: ListingList }>()
const { t } = useI18n()
const { moneyText } = useMoney()
const { number } = useFormat()
const auth = useAuthStore()
const l = props.list
const f = computed(() => l.facets.value)
const startups = l.kind === 'startups'
const money = computed(() => !!f.value?.money_filters)

interface Filter { key: string, label: string, kind: 'multi' | 'single' | 'years' | 'toggle', param?: ListParam, options?: { key: string, label: string, count?: number }[] }
const steps = (values: number[], label: (v: number) => string) => values.map((v) => ({ key: String(v), label: label(v) }))
const filters = computed<Filter[]>(() => {
  const x = f.value
  if (!x) return []
  const multi = (param: ListParam, options: FacetOption[]): Filter => ({ key: param, param, kind: 'multi', label: t(`directory.filter.${param}`), options })
  const ticket: Filter = { key: 'min_ticket_lte', param: 'min_ticket_lte', kind: 'single', label: t('directory.filter.min_ticket_lte'), options: steps(x.ticket_bounds, (v) => t('directory.filter.upTo', { v: moneyText(v) })) }
  const size: Filter = { key: 'amount_lte', param: 'amount_lte', kind: 'single', label: t(startups ? 'directory.filter.amount_sought' : 'directory.filter.amount_lte'), options: steps(startups ? [1e6, 2.5e6, 5e6, 1e7, 2.5e7] : [5e6, 1e7, 2.5e7, 5e7, 1e8, 2.5e8], (v) => t('directory.filter.upTo', { v: moneyText(v) })) }
  const score: Filter = { key: 'score_gte', param: 'score_gte', kind: 'single', label: t('directory.filter.score_gte'), options: steps([3, 3.5, 4, 4.5], (v) => t('directory.filter.atLeast', { v: `${v} / 5` })) }
  const match: Filter[] = x.can_match ? [{ key: 'matches', param: 'matches', kind: 'toggle', label: t('directory.filter.matches') }] : []
  const out: Filter[] = startups
    ? [multi('sector', x.sectors), multi('stage', x.stages), { key: 'raising', param: 'raising', kind: 'toggle', label: t('directory.filter.raising') }, multi('round_type', x.round_types), ...(money.value ? [ticket, size] : []), multi('region', x.regions), { key: 'founded', kind: 'years', label: t('directory.filter.founded') }, multi('impact_area', x.impact_areas), score, ...match]
    : [...(l.fixed.category ? [] : [multi('category', x.categories)]), multi('region', x.regions), ticket, ...(money.value ? [size] : []), multi('instrument', x.instruments), multi('entity_type', x.entity_types), multi('stage', x.stages), ...(money.value ? [{ key: 'return_gte', param: 'return_gte', kind: 'single', label: t('directory.filter.return_gte'), options: steps([4, 6, 8, 10, 12], (v) => t('directory.filter.atLeast', { v: `${v}%` })) } as Filter] : []), multi('impact_area', x.impact_areas), multi('status', x.statuses), ...match]
  return out.filter((i) => i.kind !== 'multi' || (i.options?.length ?? 0) > 0)
})
const isOn = (i: Filter) => (i.kind === 'years' ? !!(l.query.value.founded_from || l.query.value.founded_to) : !!l.query.value[i.param!])
const count = (i: Filter) => (i.kind === 'multi' ? l.values(i.param!).length : 0)

/** What is applied, one removable chip each. */
const applied = computed(() => {
  const q = l.query.value
  const out: { key: string, label: string, remove: () => void }[] = []
  if (q.q) out.push({ key: 'q', label: `«${q.q}»`, remove: () => l.set({ q: null }) })
  for (const i of filters.value) {
    if (i.kind === 'multi') for (const v of l.values(i.param!)) out.push({ key: `${i.key}:${v}`, label: i.options?.find((o) => o.key === v)?.label ?? v, remove: () => l.toggle(i.param!, v) })
    else if (i.kind === 'toggle' && isOn(i)) out.push({ key: i.key, label: i.label, remove: () => l.set({ [i.param!]: null }) })
    else if (i.kind === 'single' && isOn(i)) out.push({ key: i.key, label: `${i.label}: ${i.options?.find((o) => o.key === q[i.param!])?.label ?? number(Number(q[i.param!]))}`, remove: () => l.set({ [i.param!]: null }) })
    else if (i.kind === 'years' && isOn(i)) out.push({ key: i.key, label: `${i.label}: ${q.founded_from ?? '…'} – ${q.founded_to ?? '…'}`, remove: () => l.set({ founded_from: null, founded_to: null }) })
  }
  return out
})

const term = ref(l.query.value.q ?? '')
watch(() => l.query.value.q, (v) => { if ((v ?? '') !== term.value) term.value = v ?? '' })
const search = useDebounceFn(() => l.set({ q: term.value.trim() || null }, { replace: true }), 350)
const sorts = computed(() => (startups ? ['newest', 'score', 'name', ...(money.value ? ['amount', 'ticket', 'last_round'] : [])] : ['newest', 'closing', ...(money.value ? ['ticket'] : []), 'score']))
const sheet = ref(false)
const years = computed(() => {
  const min = f.value?.founded.min ?? new Date().getFullYear() - 10
  const max = f.value?.founded.max ?? new Date().getFullYear()
  return Array.from({ length: Math.max(1, max - min + 1) }, (_, i) => max - i)
})
</script>

<template>
  <div class="fbar">
    <div class="flex flex-wrap items-center gap-3">
      <label class="fbar__search">
        <span class="sr-only">{{ $t('directory.filter.search') }}</span>
        <UiIcon name="search" />
        <input v-model="term" type="search" :placeholder="$t(startups ? 'directory.filter.searchStartups' : 'directory.filter.searchOpportunities')" @input="search">
      </label>
      <label class="fbar__sort"><span class="text-muted">{{ $t('directory.sort.label') }}</span>
        <select class="select-chevron" :value="l.query.value.sort ?? 'newest'" @change="l.set({ sort: ($event.target as HTMLSelectElement).value === 'newest' ? null : ($event.target as HTMLSelectElement).value, dir: null })"><option v-for="s in sorts" :key="s" :value="s">{{ $t(`directory.sort.${s}`) }}</option></select>
      </label>
      <slot name="view" />
      <button type="button" class="fchip lg:!hidden kbd-focus" :class="{ 'fchip--on': l.activeCount.value > 0 }" @click="sheet = true"><UiIcon name="layers" />{{ $t('directory.filter.all') }}<b v-if="l.activeCount.value" class="num">{{ l.activeCount.value }}</b></button>
    </div>

    <div class="mt-3 hidden flex-wrap gap-2 lg:flex" role="group" :aria-label="$t('directory.filter.all')">
      <template v-for="i in filters" :key="i.key">
        <button v-if="i.kind === 'toggle'" type="button" class="fchip kbd-focus" :class="isOn(i) && 'fchip--on'" :aria-pressed="isOn(i)" @click="l.set({ [i.param!]: isOn(i) ? null : '1' })"><UiIcon v-if="isOn(i)" name="check" />{{ i.label }}</button>
        <Popover v-else :label="i.label" width="18rem">
          <template #trigger="{ toggle, attrs, open }"><button type="button" class="fchip kbd-focus" :class="[isOn(i) && 'fchip--on', open && 'fchip--open']" v-bind="attrs" @click="toggle">{{ i.label }}<b v-if="count(i)" class="num">{{ count(i) }}</b><svg class="fchip__caret" viewBox="0 0 12 8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.500 1.500 6 6l4.500-4.500" /></svg></button></template>
          <ListingFilterOptions :filter="i" :list="l" :years="years" />
        </Popover>
      </template>
    </div>
    <p v-if="!money && f" class="mt-2 text-xs text-muted"><UiIcon name="info" class="inline-block align-[-3px]" /> {{ $t('directory.filter.moneyMembers') }} <NuxtLink v-if="!auth.isApprovedMember" :to="$localePath('/membership')" class="link">{{ $t('directory.filter.moneyCta') }}</NuxtLink></p>

    <div v-if="applied.length" class="mt-3 flex flex-wrap items-center gap-2" aria-live="polite">
      <button v-for="a in applied" :key="a.key" type="button" class="fapplied kbd-focus" :aria-label="$t('directory.filter.remove', { v: a.label })" @click="a.remove()">{{ a.label }}<svg viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round" aria-hidden="true"><path d="M2.500 2.500l7 7M9.500 2.500l-7 7" /></svg></button>
      <button type="button" class="link text-xs kbd-focus" @click="l.clear()">{{ $t('directory.filter.clear') }}</button>
    </div>

    <!-- phones and tablets: every filter on one page -->
    <Teleport to="body">
      <div v-if="sheet" class="fsheet" role="dialog" aria-modal="true" :aria-label="$t('directory.filter.all')" @keydown.esc="sheet = false">
        <header><h2 class="text-xl">{{ $t('directory.filter.all') }}</h2><button type="button" class="site-icon-btn kbd-focus" :aria-label="$t('components.modal.close')" @click="sheet = false"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg></button></header>
        <div class="fsheet__body">
          <section v-for="i in filters" :key="i.key">
            <label v-if="i.kind === 'toggle'" class="flex min-h-[44px] items-center justify-between gap-3 font-semibold text-ink">{{ i.label }}<input type="checkbox" class="h-5 w-5 accent-[#277770]" :checked="isOn(i)" @change="l.set({ [i.param!]: isOn(i) ? null : '1' })"></label>
            <template v-else><h3 class="mb-2 text-sm font-semibold">{{ i.label }}</h3><ListingFilterOptions :filter="i" :list="l" :years="years" wide /></template>
          </section>
        </div>
        <footer><AppButton variant="secondary" @click="l.clear()">{{ $t('directory.filter.clear') }}</AppButton><AppButton class="flex-1" @click="sheet = false">{{ $t('directory.filter.show', { n: number(l.meta.value?.total ?? 0) }) }}</AppButton></footer>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.fbar { position: relative; z-index: 5; }
.fbar__search { position: relative; flex: 1 1 260px; display: flex; align-items: center; color: rgb(var(--c-muted)); }
.fbar__search svg { position: absolute; inset-inline-start: 14px; pointer-events: none; }
.fbar__search input { width: 100%; height: 48px; padding-inline: 44px 14px; border-radius: 14px; border: 1px solid rgb(var(--c-input-border)); background: rgb(var(--c-field)); color: rgb(var(--c-ink)); font-size: 1rem; }
.fbar__search input:focus { outline: none; border-color: rgb(var(--c-teal-700)); box-shadow: 0 0 0 4px rgba(var(--accent-rgb), 0.25); }
.fbar__sort { display: inline-flex; align-items: center; gap: 8px; font-size: 0.9375rem; }
.fbar__sort select { height: 48px; padding-inline: 12px; border-radius: 14px; border: 1px solid rgb(var(--c-input-border)); background: rgb(var(--c-field)); color: rgb(var(--c-ink)); max-width: 46vw; }
.fchip { display: inline-flex; align-items: center; gap: 7px; min-height: 44px; padding-inline: 16px; border-radius: 999px; border: 1px solid rgb(var(--c-input-border) / 0.75); background: rgb(var(--c-surface)); color: rgb(var(--c-ink)); font-size: 0.9375rem; transition: border-color 0.15s ease, background-color 0.15s ease; }
.fchip:hover, .fchip--open { border-color: rgb(var(--c-teal-700)); }
.fchip--on { background: rgb(var(--c-teal-50)); border-color: rgb(var(--c-teal-700)); color: rgb(var(--c-teal-700)); font-weight: 600; }
.fchip b { display: inline-flex; align-items: center; justify-content: center; min-width: 20px; height: 20px; padding-inline: 5px; border-radius: 999px; background: rgb(var(--c-teal-700)); color: rgb(var(--c-surface)); font-size: 0.75rem; }
.fchip__caret { width: 11px; height: 7px; opacity: 0.7; }
.fapplied { display: inline-flex; align-items: center; gap: 8px; min-height: 34px; padding-inline: 12px; border-radius: 999px; background: rgb(var(--c-navy-50)); color: rgb(var(--c-ink)); font-size: 0.875rem; }
.fapplied:hover { background: rgb(var(--c-navy-100)); }
.fapplied svg { width: 11px; height: 11px; }
.fsheet { position: fixed; inset: 0; z-index: 60; display: flex; flex-direction: column; background: rgb(var(--c-surface)); color: rgb(var(--c-text)); }
.fsheet header, .fsheet footer { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; border-bottom: 1px solid rgb(var(--c-border)); }
.fsheet footer { border-bottom: 0; border-top: 1px solid rgb(var(--c-border)); }
.fsheet__body { flex: 1; overflow-y: auto; padding: 8px 18px 24px; }
.fsheet__body section { padding-block: 16px; border-bottom: 1px solid rgb(var(--c-border)); }
</style>
