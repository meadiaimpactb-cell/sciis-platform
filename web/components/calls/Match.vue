<script setup lang="ts">
/** CALL — which called organisations fit an investor, by the council's five matching criteria. */
import { CALL_ANY_SECTOR, VERDICT_TONE, labelOf, optionsOf, sectorsOf, type CallGuide, type CallInvestor, type CallRow } from '~/utils/calls'

const props = defineProps<{ rows: CallRow[], guide: CallGuide }>()
defineEmits<{ (e: 'open', id: string): void }>()
const { t } = useI18n()
const { number } = useFormat()
const api = useApi()
const f = reactive({ sector: '', region: '', stage: '', type: '', min: null as number | null, max: null as number | null, ready: '' })
const investors = useAsyncResource(async () => (await api.get<{ data: CallInvestor[] }>('/admin/calls/investors')).data)
const investorId = ref('')
const investor = computed(() => investors.data.value?.find((i) => String(i.id) === investorId.value))
const sectors = computed(() => sectorsOf(props.rows))
const preferences = computed(() => {
  const i = investor.value
  if (!i) return []
  const amount = i.max ? t('calls.match.between', { min: number(i.min ?? 0), max: number(i.max) }) : i.min ? t('calls.match.from', { min: number(i.min) }) : ''
  return [i.sectors.join('، '), i.regions.map((r) => labelOf(props.guide, 'reg', r)).join('، '), amount].filter(Boolean)
})

const fits = (r: CallRow) => {
  const m = r.match
  const i = investor.value
  const inRange = (min: number | null, max: number | null) => (min == null || (m.amount != null && m.amount >= min)) && (max == null || (m.amount != null && m.amount <= max))
  return r.started && !r.blockers.length
    && (!f.sector || r.sector === f.sector || r.sector === CALL_ANY_SECTOR) && (!f.region || m.asked_region === f.region)
    && (!f.stage || m.stage === f.stage) && (!f.type || m.types.includes(f.type)) && inRange(f.min, f.max) && (!f.ready || r.verdict === 'ready')
    && (!i || ((!i.sectors.length || r.sector === CALL_ANY_SECTOR || i.sectors.includes(r.sector ?? '')) && (!i.regions.length || (!!m.asked_region && i.regions.includes(m.asked_region))) && inRange(i.min || null, i.max)))
}
const list = computed(() => props.rows.filter(fits))
const picks = computed(() => [
  { key: 'sector' as const, label: t('calls.fields.sector'), options: sectors.value.map((s) => ({ id: s, label: s })) },
  { key: 'region' as const, label: t('calls.fields.region'), options: optionsOf(props.guide, 'reg') },
  { key: 'stage' as const, label: t('calls.fields.stage'), options: optionsOf(props.guide, 'stage') },
  { key: 'type' as const, label: t('calls.fields.type'), options: optionsOf(props.guide, 'type') },
])
</script>

<template>
  <div class="space-y-5">
    <div><h2 class="card-title">{{ $t('calls.match.title') }}</h2><p class="mt-1 max-w-3xl text-[0.9375rem] leading-7 text-t2">{{ $t('calls.match.sub') }}</p></div>
    <div class="card p-5">
      <div v-if="investors.data.value?.length" class="mb-4 border-b border-border pb-4 sm:max-w-md"><label class="label" for="m-investor">{{ $t('calls.match.investor') }}</label><select id="m-investor" v-model="investorId" class="input"><option value="">{{ $t('calls.match.byHand') }}</option><option v-for="i in investors.data.value" :key="i.id" :value="String(i.id)">{{ i.name }}</option></select><FactLine v-if="investor" class="mt-2 text-[0.8125rem] leading-6 text-muted" :items="preferences.length ? preferences : [$t('calls.match.noPreferences')]" /></div>
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div v-for="p in picks" :key="p.key"><label class="label" :for="`m-${p.key}`">{{ p.label }}</label><select :id="`m-${p.key}`" v-model="f[p.key]" class="input"><option value="">{{ $t('common.all') }}</option><option v-for="o in p.options" :key="o.id" :value="o.id">{{ o.label }}</option></select></div>
        <CallsAmount id="m-min" v-model="f.min" :label="$t('calls.match.min')" />
        <CallsAmount id="m-max" v-model="f.max" :label="$t('calls.match.max')" />
        <div><label class="label" for="m-ready">{{ $t('calls.axes.readiness') }}</label><select id="m-ready" v-model="f.ready" class="input"><option value="">{{ $t('common.all') }}</option><option value="1">{{ $t('calls.match.readyOnly') }}</option></select></div>
      </div>
    </div>
    <p v-if="list.length" class="text-[0.9375rem] text-t2" role="status">{{ $t('calls.match.count', { n: number(list.length) }, list.length) }}</p>
    <EmptyState v-else icon="target" :title="$t('calls.match.empty')" :text="$t('calls.match.emptyText')" />
    <div v-if="list.length" class="card overflow-hidden"><div class="overflow-x-auto" tabindex="0" role="region" :aria-label="$t('calls.match.title')">
      <table class="table-base">
        <thead><tr><th>{{ $t('calls.fields.organisation') }}</th><th>{{ $t('calls.fields.sector') }}</th><th>{{ $t('calls.fields.region') }}</th><th>{{ $t('calls.fields.stage') }}</th><th>{{ $t('calls.fields.type') }}</th><th>{{ $t('calls.fields.amountSar') }}</th><th>{{ $t('common.status') }}</th></tr></thead>
        <tbody>
          <tr v-for="r in list" :key="r.id">
            <td class="min-w-[200px]"><button type="button" class="link min-h-9 text-start kbd-focus" @click="$emit('open', r.id)">{{ r.name }}</button></td><td>{{ r.sector }}</td>
            <td>{{ labelOf(guide, 'reg', r.match.asked_region) || '—' }}</td><td class="min-w-[140px]">{{ labelOf(guide, 'stage', r.match.stage) || '—' }}</td><td class="min-w-[180px]">{{ r.match.types.map((x) => labelOf(guide, 'type', x)).join('، ') || '—' }}</td>
            <td class="num">{{ r.match.amount != null ? number(r.match.amount, { maximumFractionDigits: 0 }) : '—' }}</td><td><StateChip :tone="VERDICT_TONE[r.verdict]">{{ r.verdict_label }}</StateChip></td>
          </tr>
        </tbody>
      </table>
    </div></div>
  </div>
</template>
