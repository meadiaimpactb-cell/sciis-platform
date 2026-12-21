<script setup lang="ts">
/** Side panel with the full story of one request; hosts the deck viewer and the follow-up / pitch form it leads to. */
import type { RequestItem } from '~/types/directory'

const props = withDefaults(defineProps<{ item: RequestItem | null, side: 'investor' | 'company', declineReasons?: { id: number, label: string }[] }>(), { declineReasons: () => [] })
const emit = defineEmits<{ close: [], update: [RequestItem] }>()
const deck = ref<RequestItem | null>(null)
const ask = ref<{ item: RequestItem, followUp: boolean } | null>(null)
const who = computed(() => (props.side === 'investor' ? props.item?.listing.name : props.item?.investor?.identity?.name) ?? null)
</script>

<template>
  <Modal :open="!!item" drawer :title="item?.type_label" @close="emit('close')">
    <div v-if="item" class="pb-6">
      <div class="mb-6 flex items-center gap-3">
        <ListingLogo :src="side === 'investor' ? item.listing.logo_url : null" :name="who ?? $t('request.investor')" :size="48" />
        <div class="min-w-0 flex-1">
          <NuxtLink v-if="side === 'investor' && item.listing.path" :to="$localePath(item.listing.path)" class="font-semibold text-ink hover:text-accent-text">{{ who }}</NuxtLink>
          <p v-else class="font-semibold text-ink">{{ who ?? $t('request.contact.anonymousName') }}</p>
          <p class="text-sm text-muted">{{ side === 'investor' ? item.listing.sector : item.listing.name }}</p>
        </div>
        <StateChip :tone="chipTone(item.tone)">{{ item.status_label }}</StateChip>
      </div>
      <RequestDetail :item="item" :side="side" :decline-reasons="declineReasons" @update="(r) => emit('update', r)" @open-deck="(r) => (deck = r)" @follow-up="(r) => (ask = { item: r, followUp: true })" @pitch="(r) => (ask = { item: r, followUp: false })" />
    </div>
  </Modal>
  <LazyRequestDeckViewer v-if="deck" :share="deck.deck!.id" @close="deck = null" @pitch="ask = { item: deck, followUp: false }; deck = null" />
  <RequestDialog
    v-if="ask" open type="pitch" :listing="{ id: ask.item.listing.id, path: ask.item.listing.path, name: ask.item.listing.name, type: ask.item.listing.type }"
    :follow-up-of="ask.followUp ? ask.item.id : null" :consents="{ confidentiality: false, identity: false }" @close="ask = null" @sent="(r) => emit('update', r)"
  />
</template>
