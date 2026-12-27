<script setup lang="ts">
/** The panel on a phone: the amount sought, the closing date and the main action, fixed to the bottom of the screen. */
import type { ListingProfile, RequestType } from '~/types/directory'

const props = defineProps<{ item: ListingProfile }>()
const emit = defineEmits<{ request: [RequestType], open: [string] }>()
const terms = computed(() => openValue(props.item.ask.terms))
const { $btn } = useNuxtApp()
const has = computed(() => shownActions(props.item.actions, $btn).some((a) => (dealTakes(props.item.status) ? a.state !== 'locked' || $btn('listing.join') : a.state === 'open')))
</script>

<template>
  <div v-if="has" class="abar lg:hidden">
    <div v-if="item.ask.is_raising" class="min-w-0 shrink-0">
      <p class="text-xs text-muted">{{ $t(terms ? 'directory.minTicket' : 'directory.panel.ticketBand') }}</p>
      <p class="font-semibold text-ink"><Money v-if="terms" :value="terms.min_ticket" /><template v-else-if="item.ticket_band"><MoneyBand :value="item.ticket_band" /></template><ListingLocked v-else inline :reason="lockOf(item.ask.terms)" /></p>
    </div>
    <div class="min-w-0 flex-1"><ListingActions :item="item" bar @request="(x) => emit('request', x)" @open="(x) => emit('open', x)" /></div>
  </div>
</template>

<style scoped>
.abar { position: fixed; inset-inline: 0; bottom: 0; z-index: 35; display: flex; align-items: center; gap: 16px; padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); background: rgb(var(--c-surface)); border-top: 1px solid rgb(var(--c-border)); box-shadow: 0 -12px 30px -24px rgba(16, 26, 69, 0.5); }
@media (min-width: 1024px) { .abar { display: none; } }
</style>
