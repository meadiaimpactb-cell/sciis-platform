<script setup lang="ts">
/** Startups as a sortable table; the company column stays in view while the rest scrolls sideways. */
import type { ListingList } from '~/composables/useListingList'

const props = defineProps<{ list: ListingList }>()
const localePath = useLocalePath()
const { date } = useFormat()
const l = props.list
const member = computed(() => !!l.facets.value?.money_filters)
const COLUMNS = [
  { key: 'company', sort: 'name' }, { key: 'sector' }, { key: 'stage' }, { key: 'city' }, { key: 'founded', sort: 'founded' },
  { key: 'raised', sort: 'raised', money: true }, { key: 'lastRound', sort: 'last_round', money: true }, { key: 'ask', sort: 'amount', money: true }, { key: 'ticket', sort: 'ticket', money: true }, { key: 'score', sort: 'score' },
] as const
/** first click: the useful direction (largest or newest first, names from A); second click: the other one */
const natural = (s: string) => (['name', 'ticket', 'closing'].includes(s) ? 'asc' : 'desc')
const dirOf = (s?: string) => (s && l.query.value.sort === s ? (l.query.value.dir ?? natural(s)) : null)
const sort = (s: string) => {
  const now = dirOf(s)
  const next = now === natural(s) ? (natural(s) === 'asc' ? 'desc' : 'asc') : natural(s)
  return l.set({ sort: s, dir: next === natural(s) ? null : next })
}
</script>

<template>
  <div class="stable" tabindex="0" role="region" :aria-label="$t('directory.table.label')">
    <table>
      <thead><tr>
        <th v-for="c in COLUMNS" :key="c.key" scope="col" :aria-sort="'sort' in c && dirOf(c.sort) ? (dirOf(c.sort) === 'asc' ? 'ascending' : 'descending') : undefined">
          <button v-if="'sort' in c && (!('money' in c) || member)" type="button" class="kbd-focus" @click="sort(c.sort)">{{ $t(`directory.table.${c.key}`) }}<svg viewBox="0 0 10 14" aria-hidden="true"><path d="M5 1l3.500 4.500h-7z" :opacity="dirOf(c.sort) === 'asc' ? 1 : 0.3" fill="currentColor" /><path d="M5 13l3.500-4.500h-7z" :opacity="dirOf(c.sort) === 'desc' ? 1 : 0.3" fill="currentColor" /></svg></button>
          <template v-else>{{ $t(`directory.table.${c.key}`) }}</template>
        </th>
      </tr></thead>
      <tbody>
        <tr v-for="i in l.cards.value" :key="i.id">
          <th scope="row"><span class="flex items-center gap-3"><ListingLogo :src="i.logo_url" :name="openValue(i.name)" :size="38" /><span class="min-w-0"><NuxtLink v-if="i.path" :to="localePath(i.path)" class="stable__name kbd-focus">{{ openValue(i.name) }}</NuxtLink><span v-else>{{ $t('directory.hiddenName') }}</span><StateChip v-if="i.is_raising" tone="ok" icon="trend" class="!flex w-fit" :label="$t('directory.raisingNow')" /></span></span></th>
          <td>{{ i.sector?.label ?? '—' }}</td><td>{{ i.stage?.label ?? '—' }}</td><td>{{ placeOf(i) ?? '—' }}</td><td class="num">{{ i.founded_year ?? '—' }}</td>
          <td><ListingLocked v-if="isLocked(i.total_raised)" inline :reason="i.total_raised.reason" /><Money v-else :value="i.total_raised" /></td>
          <td><ListingLocked v-if="isLocked(i.last_round)" inline :reason="i.last_round.reason" /><template v-else-if="i.last_round">{{ i.last_round.type?.label }}<span class="block text-2xs text-muted num">{{ date(i.last_round.date) }}</span></template><template v-else>—</template></td>
          <td><ListingLocked v-if="isLocked(i.amount_sought)" inline :reason="i.amount_sought.reason" /><Money v-else :value="i.amount_sought" /></td>
          <td><ListingLocked v-if="isLocked(i.min_ticket)" inline :reason="i.min_ticket.reason" /><Money v-else :value="i.min_ticket" /></td>
          <td><ListingEvaluationBadge :value="i.evaluation" plain /></td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.stable { overflow-x: auto; border-radius: 22px; border: 1px solid rgb(var(--c-border)); background: rgb(var(--c-surface)); }
.stable table { width: 100%; min-width: 1080px; border-collapse: separate; border-spacing: 0; font-size: 0.9375rem; }
.stable thead th { position: sticky; top: 0; background: rgb(var(--c-navy-50)); font-size: 0.8125rem; font-weight: 600; color: rgb(var(--c-text)); text-align: start; white-space: nowrap; padding: 6px 14px; border-bottom: 1px solid rgb(var(--c-border)); height: 48px; }
.stable thead button { display: inline-flex; align-items: center; gap: 6px; min-height: 44px; font-weight: 600; }
.stable thead svg { width: 9px; height: 13px; }
.stable td, .stable tbody th { padding: 12px 14px; border-bottom: 1px solid rgb(var(--c-border)); vertical-align: middle; white-space: nowrap; color: rgb(var(--c-text)); }
.stable tbody tr:last-child > * { border-bottom: 0; }
.stable tbody tr:hover > * { background: rgb(var(--c-teal-50) / 0.5); }
.stable tbody th { position: sticky; inset-inline-start: 0; z-index: 1; min-width: 240px; background: rgb(var(--c-surface)); text-align: start; font-weight: 500; box-shadow: 1px 0 0 rgb(var(--c-border)); }
.stable tbody tr:hover th { background: rgb(var(--c-teal-50)); }
.stable thead th:first-child { inset-inline-start: 0; z-index: 2; }
.stable__name { font-weight: 600; color: rgb(var(--c-ink)); white-space: normal; }
.stable__name:hover { color: rgb(var(--c-teal-700)); }
</style>
