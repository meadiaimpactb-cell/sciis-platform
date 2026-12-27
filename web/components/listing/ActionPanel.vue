<script setup lang="ts">
/**
 * Sticky panel beside a profile: the current ask in figures, then the one main action. Members see the terms, everyone
 * else the locked form of the same panel. Nothing here pays or transfers money.
 */
import type { AskTerms, ListingProfile, RequestType } from '~/types/directory'

const props = defineProps<{ item: ListingProfile }>()
const emit = defineEmits<{ request: [RequestType], open: [string], funding: [] }>()
const { number, date } = useFormat()
const { rangePercent, moneyText } = useMoney()
const startup = computed(() => props.item.type === 'startup')
const ask = computed(() => props.item.ask)
const terms = computed<AskTerms | null>(() => openValue(ask.value.terms))
const reason = computed(() => lockOf(ask.value.terms))
const funds = computed(() => openValue(ask.value.use_of_funds) ?? [])
const valuation = computed(() => openValue(ask.value.valuation))
const last = computed(() => openValue(ask.value.last_round))
const active = computed(() => ask.value.is_raising)
// an opportunity that is not open keeps its place in the directory: the panel says why it takes no requests
const takes = computed(() => dealTakes(props.item.status))
const asked = computed(() => props.item.actions.items.some((a) => a.state === 'open'))
// buttons switched off in admin → content → «الأزرار» take their line of explanation with them
const { $btn } = useNuxtApp()
const acts = computed(() => shownActions(props.item.actions, $btn).length > 0)
const saves = computed(() => $btn(startup.value ? 'listing.follow' : 'listing.save'))
const done = computed(() => Math.min(100, Math.max(0, terms.value?.committed_percent ?? 0)))
</script>

<template>
  <aside class="panel" :aria-label="$t(startup ? 'directory.panel.startup' : 'directory.panel.opportunity')">
    <template v-if="active">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="panel__head">{{ $t(startup ? 'directory.panel.startup' : 'directory.panel.opportunity') }}</p>
        <ListingDealChip v-if="item.status" :status="item.status" /><StateChip v-else tone="ok" icon="trend">{{ $t('directory.raisingNow') }}</StateChip>
      </div>
      <div v-if="!takes" class="panel__note">
        <p v-if="item.opens_on" class="font-semibold text-ink">{{ $t('directory.opensOn', { d: date(item.opens_on) }) }}</p>
        <p>{{ $t(`directory.panel.state.${item.status!.key}`) }}</p>
      </div>
      <template v-if="terms && (takes || terms.amount_sought != null)">
        <p v-if="terms.round_type || terms.instrument" class="mt-1 text-sm text-muted">{{ [terms.round_type?.label, terms.instrument?.label].filter(Boolean).join(' | ') }}</p>
        <p class="panel__big"><Money :value="terms.amount_sought" /></p>
        <p class="text-sm text-muted">{{ $t(startup ? 'directory.amountSought' : 'directory.totalSize') }}</p>
        <div class="mt-4">
          <div class="h-2.5 overflow-hidden rounded-full bg-ink/10" role="progressbar" :aria-valuenow="done" aria-valuemin="0" aria-valuemax="100" :aria-label="$t('directory.panel.committed')"><span class="block h-full rounded-full bg-[rgb(var(--c-teal-700))]" :style="{ width: `${done}%` }" /></div>
          <p class="mt-1.5 flex justify-between gap-2 text-sm"><span class="text-muted">{{ $t('directory.panel.committed') }}</span><span class="font-medium text-ink"><Money :value="terms.amount_committed ?? 0" /> <span class="num text-muted">({{ number(done, { maximumFractionDigits: 0 }) }}%)</span></span></p>
        </div>
        <dl class="panel__rows">
          <div class="panel__second"><dt>{{ $t('directory.minTicket') }}</dt><dd><Money :value="terms.min_ticket" /></dd></div>
          <div v-if="terms.max_ticket"><dt>{{ $t('directory.panel.maxTicket') }}</dt><dd><Money :value="terms.max_ticket" /></dd></div>
          <div v-if="valuation"><dt>{{ valuation.kind_label }}</dt><dd><Money :value="valuation.amount" /></dd></div>
          <div v-if="terms.expected_return"><dt>{{ $t('directory.expectedReturn') }}</dt><dd><span class="num">{{ rangePercent(terms.expected_return) }}</span></dd></div>
          <div v-if="terms.tenor_months"><dt>{{ $t('directory.panel.tenor') }}</dt><dd><span class="num">{{ $t('directory.panel.months', { n: terms.tenor_months }, terms.tenor_months) }}</span></dd></div>
          <div v-if="terms.closes_on && takes"><dt>{{ $t('directory.panel.closes') }}</dt><dd>{{ date(terms.closes_on) }}<span v-if="terms.days_left != null && terms.days_left >= 0" class="block text-sm font-normal text-muted num">{{ $t('directory.panel.daysLeft', { n: terms.days_left }, terms.days_left) }}</span></dd></div>
        </dl>
        <div v-if="funds.length && startup" class="mt-4 border-t border-border pt-4">
          <p class="text-sm font-semibold text-ink">{{ $t('directory.panel.funds') }}</p>
          <ul class="mt-2 space-y-2"><li v-for="f in funds" :key="f.item ?? ''" class="text-sm"><span class="flex justify-between gap-3"><span class="text-text">{{ f.item }}</span><span class="num font-medium text-ink">{{ f.percent }}%</span></span><span class="mt-1 block h-1.5 rounded-full bg-ink/10" aria-hidden="true"><span class="block h-full rounded-full bg-indigo" :style="{ width: `${f.percent}%` }" /></span></li></ul>
        </div>
        <ListingSourceTag class="mt-4" :meta="ask.meta" />
      </template>
      <template v-else-if="!terms && (takes || item.ticket_band)">
        <p v-if="item.ticket_band" class="mt-3"><span class="block text-sm text-muted">{{ $t('directory.panel.ticketBand') }}</span><span class="text-xl font-semibold text-ink"><MoneyBand :value="item.ticket_band" /></span></p>
        <ListingLocked class="mt-4" :reason="reason" shape="rows" :title="$t('directory.panel.lockedTerms')" bare />
      </template>
    </template>
    <template v-else>
      <p class="panel__head">{{ $t('directory.panel.notRaising') }}</p>
      <p v-if="last" class="mt-2 text-text">{{ $t('directory.lastRound') }}: <strong class="text-ink">{{ [last.type?.label, last.amount ? moneyText(last.amount) : null].filter(Boolean).join(' | ') }}</strong> <span class="text-muted">({{ date(last.date, { year: 'numeric', month: 'long' }) }})</span></p>
      <p v-if="saves" class="mt-2 text-sm text-muted">{{ $t(startup ? 'directory.panel.followHint' : 'directory.panel.saveHint') }}</p>
      <ListingSaveButton class="mt-4 w-full" :item="item" text />
    </template>
    <div v-if="!takes && saves" class="mt-5 border-t border-border pt-5">
      <p class="text-sm text-muted">{{ $t(item.status!.key === 'coming_soon' ? 'directory.panel.soonHint' : 'directory.panel.saveHint') }}</p>
      <ListingSaveButton class="mt-3 w-full" :item="item" text />
    </div>
    <div v-if="acts && (takes || asked)" class="mt-5 border-t border-border pt-5"><ListingActions :item="item" @request="(x) => emit('request', x)" @open="(x) => emit('open', x)" /></div>
    <p class="fin-note mt-4">{{ $t('home.disclaimer') }}</p>
  </aside>
</template>

<style scoped>
.panel { border-radius: 22px; border: 1px solid rgb(var(--c-border)); background: rgb(var(--c-surface)); padding: 24px; box-shadow: var(--shadow-panel, 0 18px 40px -28px rgba(16, 26, 69, 0.45)); }
.panel__head { font-weight: 700; color: rgb(var(--c-ink)); }
.panel__big { margin-top: 10px; font-size: 1.6875rem; line-height: 1.35; font-weight: 600; color: rgb(var(--c-ink)); }
.panel__note { margin-top: 14px; padding: 12px 14px; border-radius: 14px; background: rgb(var(--c-ink) / 0.045); font-size: 0.9375rem; line-height: 1.8; color: rgb(var(--c-text)); }
.panel__rows { margin-top: 18px; display: grid; gap: 12px; }
.panel__rows > div { display: flex; justify-content: space-between; align-items: baseline; gap: 14px; }
.panel__rows dt { font-size: 0.9375rem; color: rgb(var(--c-muted)); }
.panel__rows dd { font-weight: 600; color: rgb(var(--c-ink)); text-align: end; }
.panel__second dd { font-size: 1.5rem; line-height: 1.3; }
</style>
