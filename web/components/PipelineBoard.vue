<script setup lang="ts">
/**
 * Opportunities by stage as one ruled board: the count, the stage name and its share of all
 * opportunities in the status colour, each linking to the list filtered on that stage, so the whole journey can be followed
 * from one place. Stages are shown in the journey order they arrive in.
 */
import { opportunityStatusColor } from '~/composables/useStatusColor'
import type { OpportunityStatus } from '~/types/enums'
const props = defineProps<{ items: { status: OpportunityStatus; count: number }[]; to?: string }>()
const { label } = useEnumLabel()
const { number } = useFormat()
const total = computed(() => props.items.reduce((a, b) => a + (b.count ?? 0), 0) || 1)
const tiles = computed(() => props.items.map((p) => ({ ...p, color: opportunityStatusColor(p.status), share: Math.round(((p.count ?? 0) / total.value) * 100) })))
</script>

<template>
  <ol class="board">
    <li v-for="s in tiles" :key="s.status">
      <NuxtLink :to="$localePath(`${to ?? '/app/admin/opportunities'}?status=${s.status}`)" class="board__stage kbd-focus" :class="!s.count && 'board__stage--none'">
        <span class="board__n num">{{ number(s.count) }}</span>
        <span class="block leading-6 text-t2">{{ label('opportunityStatus', s.status) }}</span>
        <span class="board__bar" aria-hidden="true"><span :style="{ width: `${Math.max(s.share, s.count ? 4 : 0)}%`, background: s.color }" /></span>
        <span class="sr-only">{{ s.share }}%</span>
      </NuxtLink>
    </li>
  </ol>
</template>

<style scoped>
.board { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(50% - 1px, 170px), 1fr)); gap: 1px; overflow: hidden; border: 1px solid rgb(var(--c-border)); border-radius: 18px; }
.board > li { box-shadow: 0 0 0 1px rgb(var(--c-border)); }
.board__stage { display: flex; flex-direction: column; height: 100%; padding: 18px; transition: background-color 0.15s ease; }
.board__stage:hover { background: rgb(var(--c-navy-50) / 0.7); }
.board__n { font-size: 1.75rem; line-height: 1.3; font-weight: 600; color: rgb(var(--c-ink)); }
.board__stage--none .board__n { color: rgb(var(--c-muted)); font-weight: 400; }
.board__bar { display: block; margin-top: auto; height: 4px; background: rgb(var(--c-ink) / 0.08); }
.board__bar span { display: block; height: 100%; }
.board__stage > .board__bar { transform: translateY(6px); }
</style>
