<script setup lang="ts">
/** The right card for a listing (startup or opportunity). */
import type { ListingCard } from '~/types/directory'

withDefaults(defineProps<{ item: ListingCard, variant?: 'card' | 'mini' }>(), { variant: 'card' })
</script>

<template>
  <ListingStartupCard v-if="item.type === 'startup'" :item="item" :variant="variant"><slot /></ListingStartupCard>
  <ListingOpportunityCard v-else :item="item" :variant="variant"><slot /></ListingOpportunityCard>
</template>
