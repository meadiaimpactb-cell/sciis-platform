<script setup lang="ts">
/** Status of an opportunity: open, closing soon, fully subscribed, closed. */
import type { DealStatus } from '~/types/directory'

defineProps<{ status: { key: DealStatus, label: string } }>()
const TONES = { open: 'ok', closing_soon: 'wait', funded: 'ok', closed: 'off' } as const
const ICONS = { open: 'checkCircle', closing_soon: 'clock', funded: 'flag', closed: 'xCircle' } as const
</script>

<template>
  <StateChip :tone="TONES[status.key]" :icon="ICONS[status.key]" :label="status.label" />
</template>
