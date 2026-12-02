<script setup lang="ts">
/**
 * Opportunities by stage (design v5): one tile per stage in its status colour — the count, the stage name and its
 * share of all opportunities — each linking to the list filtered on that stage, so the whole journey can be followed
 * from one place. Stages are shown in the journey order they arrive in.
 */
import { opportunityStatusColor } from '~/composables/useStatusColor'
import type { OpportunityStatus } from '~/types/enums'
const props = defineProps<{ items: { status: OpportunityStatus; count: number }[]; to?: string }>()
const { label } = useEnumLabel()
const { number } = useFormat()
const total = computed(() => props.items.reduce((a, b) => a + (b.count ?? 0), 0) || 1)
const tiles = computed(() => props.items.map((p, i) => ({ ...p, n: i + 1, color: opportunityStatusColor(p.status), share: Math.round(((p.count ?? 0) / total.value) * 100) })))
</script>

<template>
  <ol class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6 gap-3">
    <li v-for="s in tiles" :key="s.status">
      <NuxtLink :to="$localePath(`${to ?? '/app/admin/opportunities'}?status=${s.status}`)" class="group relative flex h-full flex-col overflow-hidden rounded-2xl border border-border bg-surface p-4 shadow-card transition duration-200 hover:-translate-y-0.5 hover:shadow-lift kbd-focus" :class="!s.count && 'opacity-70'">
        <span class="absolute inset-x-0 top-0 h-1" :style="{ background: s.color }" aria-hidden="true" />
        <span class="absolute -top-8 -end-8 h-20 w-20 rounded-full opacity-[0.12] blur-xl" :style="{ background: s.color }" aria-hidden="true" />
        <span class="relative flex items-center justify-between gap-2">
          <span class="text-xs font-semibold text-muted num">{{ String(s.n).padStart(2, '0') }}</span>
          <span class="h-2.5 w-2.5 rounded-full ring-4" :style="{ background: s.color, '--tw-ring-color': `color-mix(in srgb, ${s.color} 20%, transparent)` }" aria-hidden="true" />
        </span>
        <span class="relative mt-2 font-display text-[1.75rem] leading-9 font-bold text-ink num">{{ number(s.count) }}</span>
        <span class="relative text-sm font-medium text-t2 leading-6">{{ label('opportunityStatus', s.status) }}</span>
        <span class="relative mt-3 block h-1.5 overflow-hidden rounded-full bg-ink/[0.07]" aria-hidden="true"><span class="block h-full rounded-full transition-[width] duration-700" :style="{ width: `${Math.max(s.share, s.count ? 4 : 0)}%`, background: s.color }" /></span>
        <span class="sr-only">{{ s.share }}%</span>
      </NuxtLink>
    </li>
  </ol>
</template>
