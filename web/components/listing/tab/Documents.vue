<script setup lang="ts">
import type { DocumentRow, ListingProfile } from '~/types/directory'

const props = defineProps<{ items: DocumentRow[], item: ListingProfile }>()
const emit = defineEmits<{ view: [{ share?: string | null, document?: string | null }], request: [] }>()
const { date, fileSize } = useFormat()
const sent = computed(() => props.item.actions.items.find((a) => a.type === 'deck')?.state === 'open')
const open = (d: DocumentRow) => emit('view', d.share_id ? { share: d.share_id } : { document: d.id })
</script>

<template>
  <div>
    <EmptyState v-if="!items.length" icon="file" :title="$t('directory.documents.none')" />
    <ul v-else class="divide-y divide-border rounded-3xl border border-border bg-surface">
      <li v-for="d in items" :key="d.id" class="flex flex-wrap items-center justify-between gap-4 p-5">
        <div class="flex min-w-0 items-center gap-4">
          <span class="tile tile-teal" aria-hidden="true"><UiIcon name="file" class="!h-6 !w-6" /></span>
          <div class="min-w-0"><p class="font-semibold text-ink">{{ d.title }}</p><p class="text-sm text-muted num">{{ [d.type_label !== d.title ? d.type_label : null, date(d.uploaded_on), fileSize(d.size_bytes)].filter(Boolean).join(' | ') }}</p><p v-if="d.expires_at" class="text-sm text-muted">{{ $t('request.deck.until', { v: date(d.expires_at) }) }}</p></div>
        </div>
        <AppButton v-if="d.state === 'open'" size="sm" variant="secondary" @click="open(d)">{{ $t('directory.documents.open') }}</AppButton>
        <StateChip v-else-if="d.reason === 'request' && sent" tone="wait">{{ $t('directory.documents.sent') }}</StateChip>
        <AppButton v-else-if="d.reason === 'request'" size="sm" @click="emit('request')">{{ $t(item.type === 'opportunity' ? 'directory.documents.askOpp' : 'directory.documents.ask') }}</AppButton>
        <ListingLocked v-else inline :reason="d.reason" />
      </li>
    </ul>
    <p class="mt-4 text-sm text-muted">{{ $t('directory.documents.note') }}</p>
  </div>
</template>
