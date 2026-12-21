<script setup lang="ts">
import type { FundingTab } from '~/types/directory'

const props = defineProps<{ data: FundingTab }>()
const emit = defineEmits<{ request: [] }>()
const { number, date } = useFormat()
const totals = computed(() => openValue(props.data.totals))
const allLocked = computed(() => isLocked(props.data.totals) && isLocked(props.data.rounds))
</script>

<template>
  <div class="space-y-10">
    <ListingLocked v-if="allLocked" :reason="lockOf(data.totals)" shape="rows" :title="$t('directory.funding.locked')" @request="emit('request')" />
    <template v-else>
      <dl v-if="totals" class="grid gap-4 sm:grid-cols-2">
        <ListingStatTile :label="$t('directory.totalRaised')"><Money :value="totals.total_raised" /></ListingStatTile>
        <ListingStatTile :label="$t('directory.funding.roundsCount')"><span class="num">{{ number(totals.rounds_count) }}</span></ListingStatTile>
      </dl>
      <ListingSection :title="$t('directory.funding.rounds')" :meta="data.meta" note>
        <ListingGated :value="data.rounds" shape="rows" @request="emit('request')">
          <template #default="{ value }">
            <div class="overflow-x-auto rounded-3xl border border-border bg-surface">
              <table class="table-base min-w-[640px]">
                <thead><tr><th scope="col">{{ $t('common.date') }}</th><th scope="col">{{ $t('directory.funding.round') }}</th><th scope="col">{{ $t('directory.funding.amount') }}</th><th scope="col">{{ $t('directory.funding.instrument') }}</th><th scope="col">{{ $t('directory.funding.lead') }}</th><th scope="col">{{ $t('directory.funding.others') }}</th></tr></thead>
                <tbody><tr v-for="(r, i) in value" :key="i"><td class="num whitespace-nowrap">{{ date(r.date, { year: 'numeric', month: 'short' }) }}</td><td class="font-medium text-ink">{{ r.round_type?.label ?? '—' }}</td><td class="font-semibold text-ink"><template v-if="r.undisclosed || r.amount == null">{{ $t('directory.funding.undisclosed') }}</template><Money v-else :value="r.amount" /></td><td>{{ r.instrument?.label ?? '—' }}</td><td>{{ r.lead_investor ?? '—' }}</td><td>{{ r.investors.join('، ') || '—' }} <a v-if="r.source_url" :href="r.source_url" target="_blank" rel="noopener nofollow" class="link block text-sm">{{ $t('directory.funding.source') }}</a></td></tr></tbody>
              </table>
            </div>
          </template>
          <template #empty><p class="text-muted">{{ $t('directory.funding.none') }}</p></template>
        </ListingGated>
      </ListingSection>
      <ListingGated :value="data.investors" shape="cards" @request="emit('request')"><template #default="{ value }"><ListingSection :title="$t('directory.funding.investors')"><ul class="flex flex-wrap gap-3"><li v-for="n in value" :key="n" class="flex items-center gap-3 rounded-2xl border border-border bg-surface py-2 pe-5 ps-2 font-medium text-ink"><ListingLogo :name="n" :size="40" />{{ n }}</li></ul></ListingSection></template></ListingGated>
      <ListingGated :value="data.grants" shape="rows" @request="emit('request')"><template #default="{ value }"><ListingSection :title="$t('directory.funding.grants')"><ul class="divide-y divide-border rounded-3xl border border-border bg-surface"><li v-for="(g, i) in value" :key="i" class="flex flex-wrap items-center justify-between gap-3 p-5"><span><b class="font-semibold text-ink">{{ g.name }}</b><span class="block text-sm text-muted">{{ [g.source, g.year].filter(Boolean).join(' | ') }}</span></span><Money v-if="g.amount" :value="g.amount" class="font-semibold text-ink" /></li></ul></ListingSection></template></ListingGated>
      <ListingGated v-if="data.cap_table" :value="data.cap_table" shape="bars" @request="emit('request')">
        <template #default="{ value }">
          <ListingSection :title="$t('directory.funding.capTable')" :meta="data.meta">
            <ul class="space-y-4 rounded-3xl border border-border bg-surface p-6"><li v-for="(c, i) in value" :key="i"><span class="flex justify-between gap-3"><span class="text-text">{{ c.holder }}</span><span class="num font-semibold text-ink">{{ number(c.percent) }}%</span></span><span class="mt-1.5 block h-2 rounded-full bg-ink/10" aria-hidden="true"><span class="block h-full rounded-full bg-[var(--series-1)]" :style="{ width: `${c.percent}%` }" /></span></li></ul>
          </ListingSection>
        </template>
      </ListingGated>
    </template>
  </div>
</template>
