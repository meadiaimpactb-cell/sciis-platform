<script setup lang="ts">
/** News of the company: an update, a press article with its outlet and link, an award — reviewed before it shows. */
import type { WsListing, WsUpdate } from '~/types/directory'
import { parseApiError } from '~/utils/apiError'
import { confirmDialog, toastApiError, toastSuccess } from '~/utils/notify'

const props = defineProps<{ listing: WsListing }>()
const { t } = useI18n()
const api = useApi()
const { path } = useCompany()
const { date } = useFormat()
const { data: options } = useDirectoryOptions()
const { data, loading, refresh } = useAsyncResource(() => api.get<{ data: WsUpdate[] }>(path('/updates')).then((r) => r.data))
watch(() => props.listing.id, () => refresh())
const today = () => new Date().toISOString().slice(0, 10)
const blank = () => ({ type: 'update', title_ar: '', title_en: '', body_ar: '', body_en: '', outlet: '', url: '', published_on: today(), for_media_centre: false })
const form = reactive(blank())
const editing = ref<WsUpdate | null>(null)
const open = ref(false)
const errors = ref<Record<string, string>>({})
const busy = ref<string | null>(null)
const start = (u: WsUpdate | null = null) => {
  editing.value = u
  Object.assign(form, blank(), u ? { type: u.type, title_ar: u.title_ar, title_en: u.title_en ?? '', body_ar: u.body_ar ?? '', body_en: u.body_en ?? '', outlet: u.outlet ?? '', url: u.url ?? '', published_on: u.published_on ?? today(), for_media_centre: u.for_media_centre } : {})
  errors.value = {}
  open.value = true
}
const save = async () => {
  busy.value = 'save'
  errors.value = {}
  const body = { ...form, title_en: form.title_en || null, body_ar: form.body_ar || null, body_en: form.body_en || null, outlet: form.outlet || null, url: form.url || null }
  try {
    if (editing.value) await api.put(path(`/updates/${editing.value.id}`), body)
    else await api.post(path('/updates'), body)
    open.value = false
    toastSuccess(t('ws.upd.saved'))
    await refresh()
  } catch (e) {
    const p = parseApiError(e)
    if (Object.keys(p.errors).length) errors.value = p.errors
    else void toastApiError(e)
  } finally { busy.value = null }
}
const remove = async (u: WsUpdate) => {
  if (!(await confirmDialog(t('ws.upd.removeTitle'), t('ws.upd.removeText', { v: u.title_ar }), t('ws.upd.removeYes'), 'danger'))) return
  busy.value = String(u.id)
  try { await api.del(path(`/updates/${u.id}`)); toastSuccess(t('ws.upd.removed')); await refresh() } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const TONE = { pending: 'wait', published: 'ok', rejected: 'bad' } as const
const press = computed(() => form.type === 'press')
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3"><p class="max-w-2xl text-t2">{{ $t('ws.upd.lead') }}</p><AppButton @click="start()">+ {{ $t('ws.upd.new') }}</AppButton></div>
    <div v-if="loading && !data" class="space-y-3" aria-busy="true"><span v-for="i in 3" :key="i" class="skeleton block h-24 rounded-3xl" /></div>
    <EmptyState v-else-if="!data?.length" icon="message" :title="$t('ws.upd.empty')" :text="$t('ws.upd.emptyText')" />
    <ul v-else class="space-y-4">
      <li v-for="u in data" :key="u.id" class="card p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0" style="flex: 1 1 260px">
            <p class="text-sm text-muted">{{ u.type_label }}<i class="sep" aria-hidden="true" /><span class="num">{{ date(u.published_on) }}</span><template v-if="u.outlet"><i class="sep" aria-hidden="true" />{{ u.outlet }}</template></p>
            <p class="mt-1 text-lg font-semibold text-ink">{{ u.title_ar }}</p>
            <p v-if="u.body_ar" class="mt-1 line-clamp-2 text-t2">{{ u.body_ar }}</p>
            <p v-if="u.review_note" class="mt-2 text-sm text-danger">{{ u.review_note }}</p>
          </div>
          <span class="flex flex-wrap items-center gap-2">
            <StateChip :tone="TONE[u.status]">{{ u.status_label }}</StateChip>
            <StateChip v-if="u.in_media_centre" tone="ok" icon="star">{{ $t('ws.upd.inCentre') }}</StateChip>
            <button type="button" class="icon-btn" :aria-label="$t('ws.upd.edit')" @click="start(u)"><UiIcon name="pencil" /></button>
            <button type="button" class="icon-btn" :aria-label="$t('ws.upd.removeTitle')" :disabled="busy === String(u.id)" @click="remove(u)"><UiIcon name="trash" /></button>
          </span>
        </div>
      </li>
    </ul>
    <Modal :open="open" :title="editing ? $t('ws.upd.edit') : $t('ws.upd.new')" @close="open = false">
      <div class="grid gap-4 sm:grid-cols-2">
        <FormField v-model="form.type" type="select" name="type" :label="$t('ws.upd.type')" required :options="(options?.update_types ?? []).map((x) => ({ value: x.key, label: x.label }))" :error="errors.type" />
        <FormField v-model="form.published_on" type="date" name="published_on" :label="$t('ws.upd.date')" required :error="errors.published_on" />
        <FormField v-model="form.title_ar" class="sm:col-span-2" name="title_ar" :label="$t('ws.upd.title')" required :maxlength="190" :error="errors.title_ar" />
        <FormField v-model="form.title_en" class="sm:col-span-2" name="title_en" :label="`${$t('ws.upd.title')} (${$t('ws.english')})`" ltr :maxlength="190" :error="errors.title_en" />
        <template v-if="press">
          <FormField v-model="form.outlet" name="outlet" :label="$t('ws.upd.outlet')" required :maxlength="150" :error="errors.outlet" />
          <FormField v-model="form.url" name="url" type="url" ltr :label="$t('ws.upd.url')" required :error="errors.url" />
        </template>
        <FormField v-model="form.body_ar" class="sm:col-span-2" type="textarea" :rows="5" name="body_ar" :label="$t('ws.upd.body')" :maxlength="5000" :error="errors.body_ar" />
        <FormField v-model="form.for_media_centre" class="sm:col-span-2" type="checkbox" name="for_media_centre" :label="$t('ws.upd.toCentre')" :help="$t('ws.upd.toCentreHelp')" />
      </div>
      <InlineAlert tone="info" class="mt-4">{{ $t('ws.upd.review') }}</InlineAlert>
      <div class="mt-6 flex justify-end gap-2"><AppButton variant="ghost" @click="open = false">{{ $t('common.cancel') }}</AppButton><AppButton :loading="busy === 'save'" @click="save">{{ $t('ws.upd.send') }}</AppButton></div>
    </Modal>
  </div>
</template>
