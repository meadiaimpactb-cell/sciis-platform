<script setup lang="ts">
/**
 * The listing that opens a directory: a large photograph resting on a tinted panel, its name beside it, and the
 * council's three scores as rings under it. One per page.
 */
import type { ListingCard } from '~/types/directory'

const props = defineProps<{ item: ListingCard }>()
const localePath = useLocalePath()
const { number } = useFormat()
const { track } = useTrack()
const { t } = useI18n()
const to = computed(() => (props.item.path ? localePath(props.item.path) : undefined))
const name = computed(() => openValue(props.item.name) ?? t('directory.hiddenName'))
const ticket = computed(() => openValue(props.item.min_ticket))
const opened = () => track('card_opened', { type: props.item.type, category: props.item.category?.key ?? props.item.sector?.key ?? '' })
</script>

<template>
  <article class="spot">
    <NuxtLink :to="to" tabindex="-1" aria-hidden="true" class="spot__photo" @click="opened"><ListingCover :item="item" sizes="(min-width: 1024px) 800px, 100vw" /></NuxtLink>
    <span class="spot__panel" aria-hidden="true" />
    <header class="spot__head">
      <p class="spot__kind">{{ item.category?.label ?? item.sector?.label }}</p>
      <h3><NuxtLink :to="to" class="hover:text-accent-text kbd-focus" @click="opened">{{ name }}</NuxtLink></h3>
      <p class="spot__place"><FactLine :items="[item.entity_type?.label, placeOf(item), item.stage?.label]" /></p>
    </header>
    <div class="spot__text">
      <p v-if="item.tagline">{{ item.tagline }}</p>
      <p v-if="item.impact" class="spot__impact"><span>{{ item.impact.title }}</span> <b><span class="num">{{ number(item.impact.target) }}</span> {{ item.impact.unit }}</b></p>
    </div>
    <footer class="spot__foot">
      <ListingScores :value="item.evaluation" variant="rings" />
      <dl v-if="ticket != null || item.ticket_band"><dt>{{ $t('directory.minTicket') }}</dt><dd><Money v-if="ticket != null" :value="ticket" /><MoneyBand v-else :value="item.ticket_band" /></dd></dl>
      <NuxtLink v-if="to" :to="to" class="site-btn site-btn--primary site-btn--lg kbd-focus" @click="opened">{{ $t('directory.openProfile') }}</NuxtLink>
    </footer>
  </article>
</template>

<style scoped>
.spot { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); grid-template-rows: auto 1fr auto; }
.spot__photo { grid-area: 1 / 1 / 3 / 9; z-index: 1; overflow: hidden; border-radius: 18px; }
.spot__photo :deep(.cover) { aspect-ratio: auto; height: 100%; min-height: 400px; }
/* the corner towards the panel follows the emblem's quarter circle */
[dir='rtl'] .spot__photo { border-bottom-left-radius: 150px; }
[dir='ltr'] .spot__photo { border-bottom-right-radius: 150px; }
.spot__panel { grid-area: 2 / 4 / 4 / 13; border-radius: 18px; background: rgb(var(--c-teal-50)); }
.spot__head { grid-area: 1 / 9 / 2 / 13; padding: 6px 32px 26px; }
.spot__kind { font-size: 0.875rem; color: rgb(var(--c-teal-700)); }
.spot__head h3 { margin-top: 4px; font: 700 1.5rem/1.55 var(--fd); color: rgb(var(--c-ink)); }
.spot__place { margin-top: 6px; font-size: 0.875rem; color: rgb(var(--c-muted)); }
.spot__text { grid-area: 2 / 9 / 3 / 13; padding: 28px 32px; font-size: 0.9375rem; line-height: 1.75rem; color: rgb(var(--c-text)); }
.spot__impact { margin-top: 18px; padding-top: 18px; border-top: 1px solid rgb(var(--c-ink) / 0.14); }
.spot__impact span { font-size: 0.875rem; }
.spot__impact b { display: block; font-size: 1.25rem; font-weight: 600; color: rgb(var(--c-ink)); }
.spot__impact b .num { font-size: inherit; }
.spot__foot { grid-area: 3 / 4 / 4 / 13; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 24px 32px; padding: 28px 32px 30px; }
.spot__foot dt { font-size: 0.8125rem; color: rgb(var(--c-muted)); }
.spot__foot dd { margin-top: 2px; font-size: 1.1875rem; font-weight: 600; color: rgb(var(--c-ink)); }
@media (max-width: 1023px) {
  .spot { display: flex; flex-direction: column; }
  .spot__panel { display: none; }
  .spot__photo :deep(.cover) { min-height: 0; aspect-ratio: 16 / 10; }
  [dir='rtl'] .spot__photo { border-bottom-left-radius: 90px; }
  [dir='ltr'] .spot__photo { border-bottom-right-radius: 90px; }
  .spot__head { padding: 20px 0 14px; }
  .spot__text { padding: 0 0 20px; }
  .spot__foot { padding: 22px 20px; border-radius: 18px; background: rgb(var(--c-teal-50)); }
}
@media (max-width: 480px) { .spot__foot .site-btn { flex: 1 1 100%; } }
</style>
