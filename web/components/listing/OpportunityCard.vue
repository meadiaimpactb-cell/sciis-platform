<script setup lang="ts">
/**
 * Impact opportunity card. Members get the full card; visitors and pending members the brief one the API sends them
 * (category, region, ticket band and the headline indicator — no entity, no amounts). `variant`: card · mini · row ·
 * ledger (one line of a register: small photo, identity, the three scores, the two figures that decide — home page).
 */
import type { ListingCard } from '~/types/directory'

const props = withDefaults(defineProps<{ item: ListingCard, variant?: 'card' | 'mini' | 'row' | 'ledger' }>(), { variant: 'card' })
const localePath = useLocalePath()
const { date, number } = useFormat()
const { rangePercent } = useMoney()
const { track } = useTrack()
const to = computed(() => (props.item.path ? localePath(props.item.path) : null))
const name = computed(() => openValue(props.item.name) ?? '')
const lock = computed(() => lockOf(props.item.min_ticket, props.item.amount_sought))
const closes = computed(() => openValue(props.item.closes_on))
const opens = computed(() => (props.item.status?.key === 'coming_soon' ? (props.item.opens_on ?? null) : null))
// an opportunity announced as «قريبًا» may not have its figures yet: no empty lines
const sought = computed(() => openValue(props.item.amount_sought))
const hasTicket = computed(() => (lock.value ? !!props.item.ticket_band : openValue(props.item.min_ticket) != null))
const entity = computed(() => openValue(props.item.entity_name))
const opened = () => track('card_opened', { type: 'opportunity', category: props.item.category?.key ?? '' })
</script>

<template>
  <!-- mini: one line of identity and the minimum ticket (strips, matches, similar) -->
  <article v-if="variant === 'mini'" class="lcard lcard--mini">
    <div class="flex items-center gap-3">
      <ListingCategoryIcon :category="item.category?.key" size="sm" />
      <div class="min-w-0 flex-1"><h3 class="lcard__name lcard__name--sm"><NuxtLink v-if="to" :to="to" class="lcard__link" @click="opened">{{ name }}</NuxtLink></h3><p class="lcard__sub"><FactLine :items="[item.category?.label, item.region?.label]" /></p></div>
    </div>
    <div class="mt-auto flex flex-wrap items-center justify-between gap-2 pt-3">
      <span v-if="hasTicket" class="lcard__ticket"><span>{{ $t('directory.minTicket') }}</span> <b v-if="!lock"><Money :value="openValue(item.min_ticket)" /></b><b v-else><MoneyBand :value="item.ticket_band" /></b></span>
      <ListingDealChip v-if="item.status" :status="item.status" />
    </div>
  </article>

  <!-- row: the list view of a category page -->
  <article v-else-if="variant === 'row'" class="lcard lcard--row">
    <ListingCategoryIcon :category="item.category?.key" class="hidden sm:inline-flex" />
    <div class="min-w-0 flex-1">
      <div class="flex flex-wrap items-center gap-2"><ListingDealChip v-if="item.status" :status="item.status" /><StateChip v-if="item.early_access" tone="ok" icon="star" :label="$t('directory.earlyAccess')" /></div>
      <h3 class="lcard__name mt-1.5"><NuxtLink v-if="to" :to="to" class="lcard__link" @click="opened">{{ name }}</NuxtLink></h3>
      <p class="lcard__sub"><FactLine :items="[item.entity_type?.label, entity, item.region?.label]" /></p>
    </div>
    <dl class="lcard__row-facts">
      <div v-if="opens"><dt>{{ $t('directory.opens') }}</dt><dd><span class="num">{{ date(opens) }}</span></dd></div>
      <div v-if="hasTicket"><dt>{{ $t('directory.minTicket') }}</dt><dd><Money v-if="!lock" :value="openValue(item.min_ticket)" /><template v-else><MoneyBand :value="item.ticket_band" /></template></dd></div>
      <div v-if="!lock && sought != null"><dt>{{ $t('directory.totalSize') }}</dt><dd><Money :value="openValue(item.amount_sought)" /></dd></div>
      <div v-if="!lock && openValue(item.expected_return)"><dt>{{ $t('directory.expectedReturn') }}</dt><dd><span class="num">{{ rangePercent(openValue(item.expected_return)) }}</span></dd></div>
    </dl>
    <ListingSaveButton :item="item" class="relative z-10" />
  </article>

  <!-- ledger: a line of the register -->
  <article v-else-if="variant === 'ledger'" class="ledger">
    <div class="ledger__photo"><ListingCover :item="item" sizes="160px" /></div>
    <div class="ledger__id">
      <p v-if="item.early_access || item.partners_only || (item.status && item.status.key !== 'open')" class="ledger__state"><StateChip v-if="item.early_access" tone="ok" icon="star" :label="$t('directory.earlyAccess')" /><StateChip v-else-if="item.partners_only" tone="off" icon="users" :label="$t('directory.partnersOnly')" /><ListingDealChip v-if="item.status && item.status.key !== 'open'" :status="item.status" /></p>
      <h3 class="ledger__name"><NuxtLink v-if="to" :to="to" class="lcard__link" @click="opened">{{ name }}</NuxtLink></h3>
      <p class="pcard__sub"><FactLine :items="[item.category?.label, entity, placeOf(item)]" /></p>
    </div>
    <ListingScores :value="item.evaluation" class="ledger__scores" />
    <dl class="ledger__facts">
      <div v-if="opens"><dt>{{ $t('directory.opens') }}</dt><dd><span class="num">{{ date(opens) }}</span></dd></div>
      <div v-if="hasTicket"><dt>{{ $t('directory.minTicket') }}</dt><dd><MoneyBand v-if="lock" :value="item.ticket_band" /><Money v-else :value="openValue(item.min_ticket)" /></dd></div>
      <div v-if="item.impact && !opens"><dt>{{ $t('directory.card.target') }}</dt><dd><span class="num">{{ number(item.impact.target) }}</span> {{ item.impact.unit }}</dd></div>
    </dl>
    <ListingSaveButton :item="item" class="ledger__save" />
  </article>

  <!-- card: the photograph leads, the text stands on the page without a frame -->
  <article v-else class="pcard">
    <div class="pcard__photo">
      <ListingCover :item="item" class="pframe-card" />
      <ListingSaveButton :item="item" class="pcard__save" />
      <span class="pcard__state"><StateChip v-if="item.early_access" tone="ok" icon="star" :label="$t('directory.earlyAccess')" /><StateChip v-else-if="item.partners_only" tone="off" icon="users" :label="$t('directory.partnersOnly')" /><ListingDealChip v-if="item.status && item.status.key !== 'open'" :status="item.status" /></span>
    </div>
    <h3 class="pcard__name"><NuxtLink v-if="to" :to="to" class="lcard__link" @click="opened">{{ name }}</NuxtLink></h3>
    <p class="pcard__sub"><FactLine :items="[item.category?.label, entity, placeOf(item)]" /></p>
    <ListingScores :value="item.evaluation" class="mt-2" />
    <dl class="pcard__facts">
      <div v-if="!lock && sought != null"><dt>{{ $t('directory.totalSize') }}</dt><dd><Money :value="openValue(item.amount_sought)" /></dd></div>
      <div v-if="opens"><dt>{{ $t('directory.opens') }}</dt><dd><span class="num">{{ date(opens) }}</span></dd></div>
      <div v-if="hasTicket"><dt>{{ $t('directory.minTicket') }}</dt><dd><MoneyBand v-if="lock" :value="item.ticket_band" /><Money v-else :value="openValue(item.min_ticket)" /></dd></div>
      <div v-if="!lock && openValue(item.expected_return)"><dt>{{ $t('directory.expectedReturn') }}</dt><dd><span class="num">{{ rangePercent(openValue(item.expected_return)) }}</span></dd></div>
      <div v-if="!lock && closes && dealTakes(item.status)"><dt>{{ $t('directory.closesOn') }}</dt><dd><span class="num">{{ date(closes) }}</span></dd></div>
      <div v-else-if="item.impact && !opens"><dt>{{ $t('directory.card.target') }}</dt><dd><span class="num">{{ number(item.impact.target) }}</span> {{ item.impact.unit }}</dd></div>
    </dl>
    <p v-if="item.match_reasons?.length" class="lcard__reason"><UiIcon name="check" /><span>{{ item.match_reasons.map((r) => r.label).join($t('common.listSep')) }}</span></p>
    <slot />
  </article>
</template>
