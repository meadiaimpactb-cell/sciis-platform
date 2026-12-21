<script setup lang="ts">
/** How the profile is read: views, saves, follows and requests over time, and who reads it — in groups, never by name. */
import type { WsInsights, WsListing } from '~/types/directory'

const props = defineProps<{ listing: WsListing }>()
const { t } = useI18n()
const api = useApi()
const { path } = useCompany()
const { number, date } = useFormat()
const days = ref(30)
const { data, loading, refresh } = useAsyncResource(() => api.get<{ data: WsInsights }>(path('/insights'), { days: days.value }).then((r) => r.data))
watch([days, () => props.listing.id], () => refresh())
const views = computed(() => (data.value?.series ?? []).map((s) => ({ label: date(s.date, { day: 'numeric', month: 'short' }), value: s.views })))
const requests = computed(() => (data.value?.series ?? []).map((s) => ({ label: date(s.date, { day: 'numeric', month: 'short' }), value: s.requests })))
const bars = (rows: { label: string, count: number | null }[]) => rows.filter((r) => r.count !== null).map((r) => ({ label: r.label, value: r.count as number }))
const hidden = (rows: { count: number | null }[]) => rows.filter((r) => r.count === null).length
const periods = computed(() => [7, 30, 90].map((n) => ({ key: String(n), label: t('ws.ins.days', { n }) })))
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <p class="max-w-2xl text-t2">{{ $t('ws.ins.lead') }}</p>
      <Tabs :tabs="periods" :model-value="String(days)" variant="pills" @update:model-value="(k) => (days = Number(k))" />
    </div>
    <div v-if="loading && !data" class="grid grid-cols-2 gap-4 lg:grid-cols-4" aria-busy="true"><span v-for="i in 4" :key="i" class="skeleton h-28 rounded-3xl" /></div>
    <template v-else-if="data">
      <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <div v-for="k in (['views', 'saves', 'follows', 'requests'] as const)" :key="k" class="kpi"><span class="kpi__n num">{{ number(data.totals[k]) }}</span><span class="kpi__l">{{ $t(`ws.ins.totals.${k}`) }}</span></div>
      </div>
      <div class="grid gap-6 lg:grid-cols-2">
        <SectionCard :title="$t('ws.ins.viewsTitle')"><LineChart :series="views" /><p class="sr-only">{{ $t('ws.ins.srViews', { n: data.totals.views }) }}</p></SectionCard>
        <SectionCard :title="$t('ws.ins.requestsTitle')"><LineChart :series="requests" /></SectionCard>
        <SectionCard :title="$t('ws.ins.byType')"><BarChart :series="data.by_type.map((x) => ({ label: x.label, value: x.count }))" /></SectionCard>
        <SectionCard :title="$t('ws.ins.byTier')">
          <BarChart v-if="bars(data.by_tier).length" :series="bars(data.by_tier)" />
          <p v-else class="text-t2">{{ $t('ws.ins.few', { n: data.min_group }) }}</p>
          <p v-if="hidden(data.by_tier)" class="mt-3 text-xs text-muted">{{ $t('ws.ins.hidden', { n: data.min_group }) }}</p>
        </SectionCard>
        <SectionCard :title="$t('ws.ins.byFocus')" class="lg:col-span-2">
          <BarChart v-if="bars(data.by_focus).length" :series="bars(data.by_focus)" />
          <p v-else class="text-t2">{{ $t('ws.ins.few', { n: data.min_group }) }}</p>
          <p v-if="hidden(data.by_focus)" class="mt-3 text-xs text-muted">{{ $t('ws.ins.hidden', { n: data.min_group }) }}</p>
        </SectionCard>
      </div>
      <InlineAlert tone="info">{{ $t('ws.ins.privacy', { n: data.min_group }) }}</InlineAlert>
    </template>
  </div>
</template>
