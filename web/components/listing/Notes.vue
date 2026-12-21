<script setup lang="ts">
/** The investor's own note on a listing; nobody else reads it. Saved while typing. */
import { toastApiError } from '~/utils/notify'

const props = defineProps<{ listing: string }>()
const api = useApi()
const body = ref('')
const state = ref<'idle' | 'saving' | 'saved'>('idle')
let loaded = false
onMounted(async () => {
  body.value = await api.get<{ data: { body: string | null } }>(`/directory/listings/${props.listing}/note`).then((r) => r.data.body ?? '').catch(() => '')
  await nextTick()
  loaded = true
})
const save = useDebounceFn(async () => {
  state.value = 'saving'
  try { await api.put(`/directory/listings/${props.listing}/note`, { body: body.value || null }); state.value = 'saved' } catch (e) { state.value = 'idle'; void toastApiError(e) }
}, 900)
watch(body, () => { if (loaded) void save() })
</script>

<template>
  <section class="rounded-3xl border border-border bg-surface p-6">
    <div class="flex items-center justify-between gap-3"><h2 class="card-title">{{ $t('directory.notes.title') }}</h2><span class="text-sm text-muted" role="status">{{ state === 'saving' ? $t('common.saving') : state === 'saved' ? $t('common.saved') : '' }}</span></div>
    <p class="text-sm text-muted">{{ $t('directory.notes.hint') }}</p>
    <textarea v-model="body" class="input mt-3 resize-y" rows="4" maxlength="4000" :aria-label="$t('directory.notes.title')" :placeholder="$t('directory.notes.placeholder')" />
  </section>
</template>
