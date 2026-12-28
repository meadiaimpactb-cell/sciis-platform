<script setup lang="ts">
/** Startup card: who it is for everyone; what it raises and its minimum ticket for members. `variant`: card · mini. */
import type { ListingCard } from '~/types/directory'

const props = withDefaults(defineProps<{ item: ListingCard, variant?: 'card' | 'mini' }>(), { variant: 'card' })
const localePath = useLocalePath()
const { date, number } = useFormat()
const { track } = useTrack()
const to = computed(() => (props.item.path ? localePath(props.item.path) : null))
const { t } = useI18n()
const name = computed(() => openValue(props.item.name) ?? t('directory.hiddenName'))
const lock = computed(() => lockOf(props.item.min_ticket, props.item.amount_sought, props.item.total_raised))
const last = computed(() => openValue(props.item.last_round))
const opened = () => track('card_opened', { type: 'startup', sector: props.item.sector?.key ?? '' })
</script>

<template>
  <article v-if="variant === 'mini'" class="lcard lcard--mini">
    <div class="flex items-start gap-3">
      <ListingLogo :src="item.logo_url" :name="name" :size="44" />
      <div class="min-w-0 flex-1">
        <h3 class="lcard__name lcard__name--sm"><NuxtLink v-if="to" :to="to" class="lcard__link" @click="opened">{{ name }}</NuxtLink><template v-else>{{ name }}</template></h3>
        <p class="lcard__sub"><FactLine :items="[item.sector?.label, placeOf(item)]" /></p>
      </div>
    </div>
    <p v-if="item.tagline" class="lcard__added line-clamp-2">{{ item.tagline }}</p>
    <div v-if="item.is_raising || item.stage" class="mt-3 flex flex-wrap items-center gap-2">
      <StateChip v-if="item.is_raising" tone="ok" icon="trend" :label="$t('directory.raisingNow')" />
      <StateChip v-if="item.stage" tone="off" icon="layers" :label="item.stage.label" />
    </div>
    <p v-if="last" class="lcard__sub mt-2">{{ last.type?.label }}<i class="sep" aria-hidden="true" /><Money :value="last.amount" /><i class="sep" aria-hidden="true" /><span class="num">{{ date(last.date) }}</span></p>
    <p v-if="item.match_reasons?.length" class="lcard__reason"><UiIcon name="check" /><span>{{ item.match_reasons.map((r) => r.label).join($t('common.listSep')) }}</span></p>
    <slot />
  </article>

  <!-- card: the photograph leads, the company's logo stands on its lower edge -->
  <article v-else class="pcard">
    <div class="pcard__photo">
      <ListingCover :item="item" class="pframe-card" />
      <ListingSaveButton v-if="to" :item="item" class="pcard__save" />
      <span class="pcard__state"><StateChip v-if="item.is_raising" tone="ok" icon="trend" :label="$t('directory.raisingNow')" /><StateChip v-if="item.early_access" tone="ok" icon="star" :label="$t('directory.earlyAccess')" /></span>
    </div>
    <div class="pcard__id">
      <ListingLogo :src="item.logo_url" :name="name" :size="56" class="pcard__logo" />
      <div class="min-w-0">
        <h3 class="pcard__name"><NuxtLink v-if="to" :to="to" class="lcard__link" @click="opened">{{ name }}</NuxtLink><template v-else>{{ name }}</template></h3>
        <p class="pcard__sub"><FactLine :items="[item.sector?.label, placeOf(item)]" /></p>
      </div>
    </div>
    <p v-if="item.tagline" class="pcard__text">{{ item.tagline }}</p>
    <ListingScores :value="item.evaluation" class="mt-2" />
    <dl class="pcard__facts">
      <template v-if="!lock">
        <div><dt>{{ $t(item.is_raising ? 'directory.amountSought' : 'directory.totalRaised') }}</dt><dd><Money :value="openValue(item.is_raising ? item.amount_sought : item.total_raised)" /></dd></div>
        <div v-if="item.is_raising"><dt>{{ $t('directory.minTicket') }}</dt><dd><Money :value="openValue(item.min_ticket)" /></dd></div>
        <div v-else-if="last"><dt>{{ $t('directory.lastRound') }}</dt><dd>{{ last.type?.label }}</dd></div>
      </template>
      <div v-if="item.stage"><dt>{{ $t('directory.card.stage') }}</dt><dd>{{ item.stage.label }}</dd></div>
      <div v-if="item.impact"><dt>{{ $t('directory.card.target') }}</dt><dd><span class="num">{{ number(item.impact.target) }}</span> {{ item.impact.unit }}</dd></div>
    </dl>
    <p v-if="item.match_reasons?.length" class="lcard__reason"><UiIcon name="check" /><span>{{ item.match_reasons.map((r) => r.label).join($t('common.listSep')) }}</span></p>
    <slot />
  </article>
</template>
