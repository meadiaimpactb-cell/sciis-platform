<script setup lang="ts">
/** Category fact sheet as a two-column definition list. Locked: the labels stay readable, the values do not. */
import type { FactRow, FactSheet } from '~/types/directory'

const props = defineProps<{ sheet: FactSheet }>()
const emit = defineEmits<{ request: [] }>()
const { number } = useFormat()
const { moneyText } = useMoney()
const { t } = useI18n()
const rows = computed(() => openValue(props.sheet.rows) ?? [])
const show = (r: FactRow) => {
  if (r.value == null || r.value === '') return '—'
  if (typeof r.value === 'boolean') return t(r.value ? 'common.yes' : 'common.no')
  if (r.kind === 'area') return `${number(Number(r.value))} ${t('directory.unit.sqm')}`
  if (r.kind === 'percent') return `${number(Number(r.value))}%`
  if (r.kind === 'money') return moneyText(Number(r.value), false)
  if (r.kind === 'number') return number(Number(r.value))
  return String(r.value)
}
</script>

<template>
  <div v-if="isLocked(sheet.rows)" class="grid gap-5">
    <ul class="flex flex-wrap gap-2" :aria-label="$t('directory.facts.includes')"><li v-for="l in sheet.labels" :key="l" class="chip !cursor-default">{{ l }}</li></ul>
    <ListingLocked :reason="sheet.rows.reason" shape="rows" @request="emit('request')" />
  </div>
  <dl v-else class="grid gap-x-10 rounded-3xl border border-border bg-surface px-6 py-2 md:grid-cols-2">
    <div v-for="r in rows" :key="r.key" class="flex items-baseline justify-between gap-6 border-b border-border py-3.5 last:border-b-0"><dt class="text-muted">{{ r.label }}</dt><dd class="text-end font-semibold text-ink num">{{ show(r) }}</dd></div>
  </dl>
</template>
