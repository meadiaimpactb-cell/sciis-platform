<script setup lang="ts">
/** Choices of one filter: several values with their counts, one threshold, or a range of years. */
import type { ListingList, ListParam } from '~/composables/useListingList'

const props = defineProps<{
  filter: { key: string, label: string, kind: string, param?: ListParam, options?: { key: string, label: string, count?: number }[] }
  list: ListingList
  years: number[]
  wide?: boolean
}>()
const l = props.list
const p = props.filter.param as ListParam
const pick = (v: string) => l.set({ [p]: l.query.value[p] === v ? null : v })
</script>

<template>
  <div v-if="filter.kind === 'years'" class="grid grid-cols-2 gap-3">
    <label v-for="side in (['founded_from', 'founded_to'] as const)" :key="side" class="text-xs text-muted">{{ $t(`directory.filter.${side}`) }}
      <select class="input mt-1 num" :value="list.query.value[side] ?? ''" @change="list.set({ [side]: ($event.target as HTMLSelectElement).value || null })"><option value="">—</option><option v-for="y in years" :key="y" :value="String(y)">{{ y }}</option></select>
    </label>
  </div>
  <ul v-else :class="wide ? 'grid grid-cols-1 sm:grid-cols-2 gap-x-6' : 'max-h-72 overflow-y-auto -mx-1 px-1'">
    <li v-for="o in filter.options" :key="o.key">
      <label class="fopt">
        <input v-if="filter.kind === 'multi'" type="checkbox" :checked="list.values(p).includes(o.key)" @change="list.toggle(p, o.key)">
        <input v-else type="radio" :name="`${filter.key}${wide ? '-w' : ''}`" :checked="list.query.value[p] === o.key" @click="pick(o.key)">
        <span class="flex-1">{{ o.label }}</span><span v-if="o.count != null" class="num text-xs text-muted">{{ o.count }}</span>
      </label>
    </li>
  </ul>
</template>

<style scoped>
.fopt { display: flex; align-items: center; gap: 10px; min-height: 44px; cursor: pointer; color: rgb(var(--c-ink)); font-size: 0.9375rem; }
.fopt input { width: 18px; height: 18px; accent-color: #277770; flex: none; }
</style>
