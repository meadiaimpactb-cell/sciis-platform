<script setup lang="ts">
/** The investor's requests to this company, newest first; each opens its side panel. */
import type { RequestItem } from '~/types/directory'

defineProps<{ items: RequestItem[] }>()
const emit = defineEmits<{ open: [string] }>()
const { date } = useFormat()
</script>

<template>
  <section class="rounded-3xl border border-border bg-surface p-6">
    <h2 class="card-title">{{ $t('directory.myRequests.title') }}</h2>
    <p v-if="!items.length" class="mt-2 text-sm text-muted">{{ $t('directory.myRequests.none') }}</p>
    <ul v-else class="mt-3 divide-y divide-border">
      <li v-for="r in items" :key="r.id"><button type="button" class="flex w-full flex-wrap items-center justify-between gap-2 rounded-lg py-3 text-start hover:bg-ink/5 kbd-focus" @click="emit('open', r.id)"><span><b class="font-medium text-ink">{{ r.type_label }}</b><span class="block text-sm text-muted num">{{ date(r.created_at) }}</span></span><StateChip :tone="chipTone(r.tone)">{{ r.status_label }}</StateChip></button></li>
    </ul>
  </section>
</template>
