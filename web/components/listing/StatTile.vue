<script setup lang="ts">
/** A key figure with its label; `lock` shows the reason instead of the value. */
import type { LockReason } from '~/types/directory'

defineProps<{ label: string, hint?: string | null, lock?: LockReason | null }>()
</script>

<template>
  <div class="stat">
    <dt>{{ label }}</dt>
    <dd><ListingLocked v-if="lock" inline :reason="lock" /><slot v-else /></dd>
    <p v-if="hint && !lock">{{ hint }}</p>
  </div>
</template>

<style scoped>
.stat { min-width: 0; padding: 18px 20px; border-radius: 18px; background: rgb(var(--c-navy-50) / 0.75); }
.stat dt { font-size: 0.875rem; line-height: 1.4rem; color: rgb(var(--c-muted)); }
.stat dd { margin-top: 4px; font-size: 1.625rem; line-height: 1.4; font-weight: 600; color: rgb(var(--c-ink)); }
.stat p { font-size: 0.78125rem; line-height: 1.3rem; color: rgb(var(--c-muted)); }
</style>
