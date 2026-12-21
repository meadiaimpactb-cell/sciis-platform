<script setup lang="ts">
import type { Ask, ListingProfile } from '~/types/directory'

const props = defineProps<{ data: Ask, item: ListingProfile }>()
const emit = defineEmits<{ request: [] }>()
const { number, date } = useFormat()
const { rangePercent } = useMoney()
const terms = computed(() => openValue(props.data.terms))
const valuation = computed(() => openValue(props.data.valuation))
const last = computed(() => openValue(props.data.last_round))
const committed = computed(() => openValue(props.data.committed_investors) ?? [])
</script>

<template>
  <div class="space-y-10">
    <EmptyState v-if="!data.is_raising" icon="info" :title="$t('directory.panel.notRaising')" :text="last ? $t('directory.ask.lastWas', { v: [last.type?.label, date(last.date, { year: 'numeric', month: 'long' })].filter(Boolean).join(' | ') }) : $t('directory.panel.followHint')"><ListingSaveButton :item="item" text /></EmptyState>
    <template v-else>
      <ListingSection :title="$t('directory.ask.title')" :meta="data.meta" note>
        <ListingLocked v-if="isLocked(data.terms)" :reason="data.terms.reason" shape="rows" @request="emit('request')" />
        <dl v-else-if="terms" class="grid gap-x-8 gap-y-5 rounded-3xl border border-border bg-surface p-6 sm:grid-cols-2 xl:grid-cols-3 [&_dd]:text-lg [&_dd]:font-semibold [&_dd]:text-ink [&_dt]:text-sm [&_dt]:text-muted">
          <div v-if="terms.round_type"><dt>{{ $t('directory.funding.round') }}</dt><dd>{{ terms.round_type.label }}</dd></div>
          <div v-if="terms.instrument"><dt>{{ $t('directory.funding.instrument') }}</dt><dd>{{ terms.instrument.label }}</dd></div>
          <div><dt>{{ $t('directory.amountSought') }}</dt><dd><Money :value="terms.amount_sought" /></dd></div>
          <div><dt>{{ $t('directory.panel.committed') }}</dt><dd><Money :value="terms.amount_committed ?? 0" /> <span class="num text-base font-normal text-muted">({{ number(terms.committed_percent, { maximumFractionDigits: 0 }) }}%)</span></dd></div>
          <div><dt>{{ $t('directory.minTicket') }}</dt><dd><Money :value="terms.min_ticket" /></dd></div>
          <div v-if="terms.max_ticket"><dt>{{ $t('directory.panel.maxTicket') }}</dt><dd><Money :value="terms.max_ticket" /></dd></div>
          <div v-if="valuation"><dt>{{ valuation.kind_label }}</dt><dd><Money :value="valuation.amount" /></dd></div>
          <div v-if="terms.expected_return"><dt>{{ $t('directory.expectedReturn') }}</dt><dd><span class="num">{{ rangePercent(terms.expected_return) }}</span></dd></div>
          <div v-if="terms.closes_on"><dt>{{ $t('directory.panel.closes') }}</dt><dd>{{ date(terms.closes_on) }}</dd></div>
          <div v-if="terms.investor_gets" class="sm:col-span-2 xl:col-span-3"><dt>{{ $t('directory.ask.gets') }}</dt><dd class="!text-base !font-normal">{{ terms.investor_gets }}</dd></div>
        </dl>
      </ListingSection>
      <ListingGated :value="data.use_of_funds" shape="bars" @request="emit('request')"><template #default="{ value }"><ListingSection :title="$t('directory.panel.funds')"><ul class="space-y-4 rounded-3xl border border-border bg-surface p-6"><li v-for="f in value" :key="f.item ?? ''"><span class="flex justify-between gap-3"><span class="text-text">{{ f.item }}</span><span class="num font-semibold text-ink">{{ f.percent }}%</span></span><span class="mt-1.5 block h-2 rounded-full bg-ink/10" aria-hidden="true"><span class="block h-full rounded-full bg-[var(--series-1)]" :style="{ width: `${f.percent}%` }" /></span></li></ul></ListingSection></template></ListingGated>
      <ListingSection v-if="terms?.timeline.length" :title="$t('directory.ask.timeline')"><ListingDatedTimeline :items="terms.timeline.map((x) => ({ date: x.date, title: x.title ?? '', done: !!x.date && new Date(x.date) < new Date() }))" /></ListingSection>
      <ListingSection v-if="committed.length" :title="$t('directory.ask.committed')"><ul class="flex flex-wrap gap-3"><li v-for="c in committed" :key="c.name" class="flex items-center gap-3 rounded-2xl border border-border bg-surface py-2 pe-5 ps-2 font-medium text-ink"><ListingLogo :name="c.name" :size="40" />{{ c.name }}</li></ul><p class="help">{{ $t('directory.ask.committedNote') }}</p></ListingSection>
    </template>
  </div>
</template>
