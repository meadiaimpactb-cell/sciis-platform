<script setup lang="ts">
/** Status of an opportunity (utils/deal.ts). */
import type { DealStatus } from '~/types/directory'

defineProps<{ status: { key: DealStatus, label: string } }>()
</script>

<template>
  <StateChip :tone="dealTone(status.key)" :icon="dealIcon(status.key)" :label="status.label" />
</template>
