<script setup lang="ts">
/** Beside every group of numbers: verified by the council or declared by the entity, and the date they refer to. */
import type { SourceMeta } from '~/types/directory'

defineProps<{ meta: Partial<SourceMeta> | null | undefined, verified?: boolean, asOf?: string | null }>()
const { date } = useFormat()
</script>

<template>
  <span class="src">
    <StateChip v-if="verified ?? meta?.verified" tone="ok" icon="shield" :label="$t('directory.source.verified')" />
    <StateChip v-else tone="off" icon="file" :label="$t('directory.source.declared')" />
    <span v-if="asOf ?? meta?.as_of" class="src__date">{{ $t('directory.source.updated') }} <span class="num">{{ date(asOf ?? meta?.as_of) }}</span></span>
  </span>
</template>

<style scoped>
.src { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
.src__date { font-size: 0.78125rem; line-height: 1.25rem; color: rgb(var(--c-muted)); }
</style>
