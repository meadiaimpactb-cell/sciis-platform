<script setup lang="ts">
/** The anonymous card a company reads before it accepts: tier, kind of investor, sectors, ticket — never a name. */
import type { InvestorSummary } from '~/types/directory'

const props = defineProps<{ summary: InvestorSummary | null, plain?: boolean }>()
const { number } = useFormat()
const { moneyText, bandText } = useMoney()
const ticket = computed(() => {
  const v = props.summary?.ticket
  if (v == null || v === '') return null
  if (typeof v === 'object') return bandText(v)
  return typeof v === 'number' || /^\d+(\.\d+)?$/.test(String(v)) ? moneyText(Number(v)) : String(v)
})
const rows = computed(() => {
  const s = props.summary
  if (!s) return []
  const sectors = [...new Set([...s.focus, ...s.sectors])]
  return [
    { key: 'tier', value: s.tier?.label },
    { key: 'kind', value: s.kind },
    { key: 'sectors', value: sectors.slice(0, 6).join('، ') + (sectors.length > 6 ? ` +${number(sectors.length - 6)}` : '') },
    { key: 'ticket', value: ticket.value },
    { key: 'regions', value: s.regions.join('، ') },
  ].filter((r) => r.value)
})
</script>

<template>
  <dl class="grid gap-x-6 gap-y-2.5 sm:grid-cols-2" :class="!plain && 'rounded-2xl border border-border bg-navy-50/60 p-4'">
    <div v-for="r in rows" :key="r.key" class="min-w-0">
      <dt class="text-xs text-muted">{{ $t(`request.summary.${r.key}`) }}</dt>
      <dd class="font-medium text-ink">{{ r.value }}</dd>
    </div>
    <p v-if="!rows.length" class="text-sm text-muted sm:col-span-2">{{ $t('request.summary.empty') }}</p>
  </dl>
</template>
