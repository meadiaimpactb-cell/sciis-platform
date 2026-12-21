<script setup lang="ts">
import type { ResultsTab } from '~/types/directory'

const props = defineProps<{ data: ResultsTab }>()
const emit = defineEmits<{ request: [] }>()
const { t } = useI18n()
const allLocked = computed(() => isLocked(props.data.revenue) && isLocked(props.data.customers))
const row = (year: number, note: string | null, values: Record<string, number | null>) => ({ label: String(year), note, values })
const revenue = computed(() => (openValue(props.data.revenue) ?? []).map((r) => row(r.year, r.note, { revenue: r.revenue, growth: r.growth })))
const customers = computed(() => (openValue(props.data.customers) ?? []).map((r) => row(r.year, r.note, { customers: r.customers, beneficiaries: r.beneficiaries })))
const margin = computed(() => (openValue(props.data.margin) ?? []).map((r) => row(r.year, r.note, { margin: r.gross_margin })))
const burn = computed(() => (openValue(props.data.burn) ?? []).map((r) => row(r.year, r.note, { burn: r.burn, runway: r.runway_months })))
const customerSeries = computed(() => (['customers', 'beneficiaries'] as const).filter((k) => customers.value.some((r) => r.values[k] != null)).map((k) => ({ key: k, label: t(`directory.overview.${k}`) })))
const period = computed(() => (props.data.years.length ? (props.data.years.length > 1 ? `${props.data.years[0]}–${props.data.years[props.data.years.length - 1]}` : String(props.data.years[0])) : ''))
</script>

<template>
  <div>
    <ListingLocked v-if="allLocked" :reason="lockOf(data.revenue)" shape="bars" :title="$t('directory.results_tab.locked')" @request="emit('request')" />
    <EmptyState v-else-if="data.empty" icon="chart" :title="$t('directory.results_tab.none')" :text="$t('directory.results_tab.noneText')" />
    <ListingSection v-else :title="$t('directory.results_tab.title')" :meta="data.meta" note>
      <p class="-mt-2 mb-5 text-sm text-muted num">{{ $t('directory.results_tab.period', { v: period }) }}</p>
      <div class="grid gap-5 xl:grid-cols-2">
        <ListingGated :value="data.revenue" shape="bars" @request="emit('request')"><ListingChartBox class="xl:col-span-2" :title="$t('directory.results_tab.revenue')" :rows="revenue" :series="[{ key: 'revenue', label: $t('directory.results_tab.revenue') }]" :extras="[{ key: 'growth', label: $t('directory.results_tab.growth'), format: 'percent' }]" format="money" /></ListingGated>
        <ListingGated :value="data.customers" shape="bars" @request="emit('request')"><ListingChartBox v-if="customerSeries.length" :title="$t('directory.results_tab.customers')" :rows="customers" :series="customerSeries" /></ListingGated>
        <ListingGated :value="data.margin" shape="lines" @request="emit('request')"><ListingChartBox :title="$t('directory.results_tab.margin')" :rows="margin" :series="[{ key: 'margin', label: $t('directory.results_tab.margin') }]" kind="line" format="percent" /></ListingGated>
        <ListingGated v-if="data.burn" :value="data.burn" shape="bars" @request="emit('request')"><ListingChartBox class="xl:col-span-2" :title="$t('directory.results_tab.burn')" :rows="burn" :series="[{ key: 'burn', label: $t('directory.results_tab.burn') }]" :extras="[{ key: 'runway', label: $t('directory.results_tab.runway'), format: 'months' }]" format="money" /></ListingGated>
      </div>
    </ListingSection>
  </div>
</template>
