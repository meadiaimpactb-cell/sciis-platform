<script setup lang="ts">
/** Company news waiting for the council: publish it (and send a draft to the media centre) or return it with a note. */
import type { AdminUpdate, WsUpdate } from '~/types/directory'
import { toastApiError, toastSuccess } from '~/utils/notify'

const props = withDefaults(defineProps<{ items: (WsUpdate | AdminUpdate)[], linked?: boolean }>(), { linked: false })
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()
const api = useApi()
const { date } = useFormat()
const TONE = { pending: 'wait', published: 'ok', rejected: 'bad' } as const
const centre = reactive<Record<string, boolean>>({})
watch(() => props.items, (list) => { for (const u of list) centre[u.id] ??= u.for_media_centre }, { immediate: true })
const busy = ref<string | null>(null)
const rejecting = ref<WsUpdate | null>(null)
const note = ref('')
const review = async (u: WsUpdate, status: 'published' | 'rejected') => {
  busy.value = `${status}-${u.id}`
  try {
    await api.post(`/admin/listing-updates/${u.id}/review`, status === 'published' ? { status, to_media_centre: !!centre[u.id] } : { status, review_note: note.value.trim() })
    toastSuccess(t(status === 'published' ? (centre[u.id] ? 'ladm.upd.doneCentre' : 'ladm.upd.done') : 'ladm.upd.returned'))
    rejecting.value = null
    emit('changed')
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const listingOf = (u: WsUpdate | AdminUpdate) => ('listing' in u ? u.listing : null)
</script>

<template>
  <EmptyState v-if="!items.length" icon="message" :title="$t('ladm.upd.empty')" :text="$t('ladm.upd.emptyText')" />
  <ul v-else class="space-y-4">
    <li v-for="u in items" :key="u.id" class="card p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0" style="flex: 1 1 280px">
          <p class="text-sm text-muted">
            <NuxtLink v-if="linked && listingOf(u)" :to="$localePath(`/app/admin/listings/${listingOf(u)!.id}`)" class="link font-semibold">{{ listingOf(u)!.name }}</NuxtLink>
            <template v-if="linked && listingOf(u)"><i class="sep" aria-hidden="true" /></template>{{ u.type_label }}<template v-if="u.published_on"><i class="sep" aria-hidden="true" /><span class="num">{{ date(u.published_on) }}</span></template>
          </p>
          <p class="mt-1 text-lg font-semibold text-ink">{{ u.title_ar }}</p>
          <p v-if="u.title_en" class="text-sm text-muted" dir="ltr">{{ u.title_en }}</p>
          <p v-if="u.body_ar" class="mt-2 whitespace-pre-line text-t2">{{ u.body_ar }}</p>
          <a v-if="u.url" :href="u.url" target="_blank" rel="noopener" class="link mt-2 inline-block text-sm">{{ u.outlet || $t('ws.upd.url') }}</a>
          <p v-if="u.review_note" class="mt-2 text-sm text-danger">{{ u.review_note }}</p>
        </div>
        <span class="flex flex-wrap gap-2"><StateChip :tone="TONE[u.status]">{{ u.status_label }}</StateChip><StateChip v-if="u.in_media_centre" tone="ok" icon="star">{{ $t('ws.upd.inCentre') }}</StateChip></span>
      </div>
      <div v-if="u.status === 'pending'" class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
        <label class="flex min-h-11 items-center gap-2 text-sm text-text"><input v-model="centre[u.id]" type="checkbox" class="h-4 w-4 accent-navy">{{ $t('ladm.upd.toCentre') }}</label>
        <span class="flex flex-wrap gap-2">
          <AppButton size="sm" variant="ghost" @click="note = ''; rejecting = u">{{ $t('ladm.upd.return') }}</AppButton>
          <AppButton size="sm" :loading="busy === `published-${u.id}`" @click="review(u, 'published')">{{ $t('ladm.upd.publish') }}</AppButton>
        </span>
      </div>
    </li>
  </ul>
  <Modal :open="!!rejecting" size="sm" :title="$t('ladm.upd.return')" @close="rejecting = null">
    <form @submit.prevent="rejecting && review(rejecting, 'rejected')">
      <FormField v-model="note" type="textarea" name="review_note" :rows="3" :maxlength="1000" required :label="$t('ladm.upd.note')" :help="$t('ladm.upd.noteHelp')" />
      <div class="mt-6 flex justify-end gap-2"><AppButton variant="ghost" @click="rejecting = null">{{ $t('common.cancel') }}</AppButton><AppButton type="submit" :disabled="note.trim().length < 3" :loading="!!busy">{{ $t('ladm.upd.send') }}</AppButton></div>
    </form>
  </Modal>
</template>
