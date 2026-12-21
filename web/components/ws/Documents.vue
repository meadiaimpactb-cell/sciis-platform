<script setup lang="ts">
/**
 * Files of the profile: the deck and its versions (one current version per type), who may open each file and for how
 * long, and every investor who holds a copy, with revoke and renew.
 */
import type { DirectoryOptions, WsDocument, WsListing, WsShare } from '~/types/directory'
import { confirmDialog, toastApiError, toastSuccess } from '~/utils/notify'
import { parseApiError } from '~/utils/apiError'

const props = defineProps<{ listing: WsListing }>()
const { t } = useI18n()
const api = useApi()
const { path } = useCompany()
const { date, dateTime, fileSize, number } = useFormat()
const { data: options } = useDirectoryOptions()
const { data, loading, error, refresh } = useAsyncResource(() => api.get<{ data: { documents: WsDocument[], shares: WsShare[], defaults: { access_days: number } } }>(path('/documents')).then((r) => r.data))
watch(() => props.listing.id, () => refresh())
const types = computed<DirectoryOptions['document_types']>(() => options.value?.document_types ?? [])
const groups = computed(() => {
  const docs = data.value?.documents ?? []
  return types.value.map((ty) => ({ ...ty, items: docs.filter((d) => d.type === ty.key).sort((a, b) => Number(b.is_current) - Number(a.is_current) || (b.version ?? 0) - (a.version ?? 0)) })).filter((g) => g.items.length)
})
const hasDeck = computed(() => (data.value?.documents ?? []).some((d) => d.type === 'deck' && d.is_current))

// upload
const open = ref(false)
const form = reactive({ type: 'deck', title: '', access: 'request' as 'members' | 'request', allow_download: false, access_days: null as number | null })
const file = ref<File | null>(null)
const errors = ref<Record<string, string>>({})
const busy = ref<string | null>(null)
const startUpload = (type = 'deck') => {
  Object.assign(form, { type, title: '', access: type === 'summary' ? 'members' : 'request', allow_download: false, access_days: data.value?.defaults.access_days ?? 14 })
  file.value = null
  errors.value = {}
  open.value = true
}
const upload = async () => {
  if (!file.value) { errors.value = { file: t('ws.docs.fileRequired') }; return }
  const fd = new FormData()
  fd.append('file', file.value)
  fd.append('type', form.type)
  if (form.title) fd.append('title', form.title)
  fd.append('access', form.access)
  fd.append('allow_download', form.allow_download ? '1' : '0')
  if (form.access_days) fd.append('access_days', String(form.access_days))
  busy.value = 'upload'
  try {
    await api.post(path('/documents'), fd)
    open.value = false
    toastSuccess(t('ws.docs.uploaded'))
    await refresh()
  } catch (e) {
    const p = parseApiError(e)
    if (Object.keys(p.errors).length) errors.value = p.errors
    else void toastApiError(e)
  } finally { busy.value = null }
}
const change = async (d: WsDocument, body: Record<string, unknown>, done = 'ws.docs.changed') => {
  busy.value = d.id
  try {
    await api.patch(path(`/documents/${d.id}`), body)
    toastSuccess(t(done))
    await refresh()
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const remove = async (d: WsDocument) => {
  if (!(await confirmDialog(t('ws.docs.removeTitle'), t('ws.docs.removeText', { v: d.title ?? d.type_label }), t('ws.docs.removeYes'), 'danger'))) return
  busy.value = d.id
  try {
    await api.del(path(`/documents/${d.id}`))
    toastSuccess(t('ws.docs.removed'))
    await refresh()
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const share = async (s: WsShare, action: 'revoke' | 'renew') => {
  if (action === 'revoke' && !(await confirmDialog(t('ws.docs.revokeTitle'), t('ws.docs.revokeText', { v: s.investor ?? '' }), t('ws.docs.revokeYes'), 'danger'))) return
  busy.value = s.id
  try {
    await api.post(`/me/document-shares/${s.id}/${action}`)
    toastSuccess(t(`ws.docs.${action}d`))
    await refresh()
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const shareState = (s: WsShare) => (s.revoked ? { tone: 'bad' as const, label: t('ws.docs.state.revoked') } : s.active ? { tone: 'ok' as const, label: t('ws.docs.state.active') } : { tone: 'off' as const, label: t('ws.docs.state.expired') })
</script>

<template>
  <div class="space-y-6">
    <InlineAlert v-if="data && !hasDeck" tone="warning" :title="$t('ws.docs.noDeckTitle')">{{ $t(`ws.docs.noDeck.${listing.type}`) }}</InlineAlert>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <p class="max-w-2xl text-t2">{{ $t('ws.docs.lead') }}</p>
      <AppButton @click="startUpload()"><UiIcon name="upload" />{{ $t('ws.docs.upload') }}</AppButton>
    </div>
    <div v-if="loading && !data" class="space-y-3" aria-busy="true"><span v-for="i in 2" :key="i" class="skeleton block h-32 rounded-3xl" /></div>
    <EmptyState v-else-if="error && !data" icon="alert" :title="$t('directory.error.title')"><AppButton @click="refresh()">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <EmptyState v-else-if="!groups.length" icon="folder" :title="$t('ws.docs.empty')" :text="$t('ws.docs.emptyText')" />
    <SectionCard v-for="g in groups" :key="g.key" :title="g.label" flush>
      <template #actions><AppButton size="sm" variant="secondary" @click="startUpload(g.key)">{{ g.key === 'other' ? $t('ws.docs.addFile') : $t('ws.docs.newVersion') }}</AppButton></template>
      <ul class="divide-y divide-border">
        <li v-for="d in g.items" :key="d.id" class="flex flex-wrap items-center gap-4 p-4 sm:px-6" :class="!d.is_current && 'opacity-80'">
          <span class="tile" :class="d.is_current ? 'tile-teal' : ''" aria-hidden="true"><UiIcon name="file" /></span>
          <div class="min-w-0" style="flex: 1 1 220px">
            <p class="font-semibold text-ink">{{ d.title ?? d.type_label }} <span class="num text-sm font-normal text-muted">v{{ d.version ?? 1 }}</span></p>
            <p class="text-sm text-muted"><span class="num">{{ date(d.uploaded_at) }}</span><template v-if="d.size_bytes"><i class="sep" aria-hidden="true" /><span class="num">{{ fileSize(d.size_bytes) }}</span></template><i class="sep" aria-hidden="true" />{{ $t(`ws.docs.access.${d.access}`) }}<template v-if="d.access_days"><i class="sep" aria-hidden="true" />{{ $t('ws.docs.days', { n: d.access_days }, d.access_days) }}</template><template v-if="d.allow_download"><i class="sep" aria-hidden="true" />{{ $t('ws.docs.download') }}</template></p>
            <p v-if="d.scan && !d.ready" class="mt-1"><StateChip tone="wait" icon="clock">{{ $t('ws.docs.scanning') }}</StateChip></p>
          </div>
          <StateChip v-if="d.is_current" tone="ok" icon="check">{{ $t('ws.docs.current') }}</StateChip>
          <span class="flex flex-wrap gap-2">
            <AppButton v-if="!d.is_current && g.key !== 'other'" size="sm" variant="ghost" :loading="busy === d.id" @click="change(d, { is_current: true }, 'ws.docs.restored')">{{ $t('ws.docs.restore') }}</AppButton>
            <AppButton size="sm" variant="ghost" :disabled="busy === d.id" @click="change(d, { access: d.access === 'members' ? 'request' : 'members' })">{{ d.access === 'members' ? $t('ws.docs.toRequest') : $t('ws.docs.toMembers') }}</AppButton>
            <AppButton size="sm" variant="ghost" :disabled="busy === d.id" @click="change(d, { allow_download: !d.allow_download })">{{ d.allow_download ? $t('ws.docs.noDownload') : $t('ws.docs.allowDownload') }}</AppButton>
            <button type="button" class="icon-btn" :aria-label="$t('ws.docs.removeTitle')" :disabled="busy === d.id" @click="remove(d)"><UiIcon name="trash" /></button>
          </span>
        </li>
      </ul>
    </SectionCard>

    <SectionCard :title="$t('ws.docs.sharesTitle')" :sub="$t('ws.docs.sharesLead')" flush>
      <p v-if="!(data?.shares.length)" class="p-6 text-t2">{{ $t('ws.docs.noShares') }}</p>
      <div v-else class="overflow-x-auto">
        <table class="table-base">
          <thead><tr><th>{{ $t('ws.req.investor') }}</th><th>{{ $t('ws.docs.file') }}</th><th>{{ $t('ws.docs.until') }}</th><th>{{ $t('ws.docs.reading') }}</th><th>{{ $t('common.status') }}</th><th><span class="sr-only">{{ $t('common.actions') }}</span></th></tr></thead>
          <tbody>
            <tr v-for="s in data!.shares" :key="s.id">
              <td class="font-medium text-ink">{{ s.investor ?? '—' }}</td>
              <td class="text-sm">{{ s.title ?? '—' }}</td>
              <td class="num whitespace-nowrap text-sm">{{ date(s.expires_at) }}</td>
              <td class="text-sm"><template v-if="s.first_opened_at"><span class="num">{{ number(s.open_count ?? 0) }}</span> {{ $t('ws.docs.opens') }}<i class="sep" aria-hidden="true" /><span class="num">{{ number(s.pages_viewed ?? 0) }}</span> {{ $t('ws.docs.pages') }}<span class="block text-xs text-muted">{{ $t('ws.docs.lastOpened', { v: dateTime(s.last_opened_at ?? s.first_opened_at) }) }}</span></template><span v-else class="text-muted">{{ $t('ws.docs.notOpened') }}</span></td>
              <td><StateChip :tone="shareState(s).tone">{{ shareState(s).label }}</StateChip></td>
              <td class="whitespace-nowrap text-end">
                <AppButton v-if="!s.revoked" size="sm" variant="ghost" :loading="busy === s.id" @click="share(s, 'renew')">{{ $t('ws.docs.renew') }}</AppButton>
                <AppButton v-if="s.active" size="sm" variant="ghost" :disabled="busy === s.id" @click="share(s, 'revoke')">{{ $t('ws.docs.revoke') }}</AppButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </SectionCard>

    <Modal :open="open" :title="$t('ws.docs.upload')" @close="open = false">
      <div class="space-y-4">
        <FormField v-model="form.type" type="select" name="type" :label="$t('ws.docs.type')" required :options="types.map((x) => ({ value: x.key, label: x.label }))" :error="errors.type" />
        <div>
          <label class="label" for="ws-file">{{ $t('ws.docs.pdf') }}</label>
          <input id="ws-file" type="file" accept="application/pdf" class="input !h-auto py-2" :aria-invalid="!!errors.file" @change="file = ($event.target as HTMLInputElement).files?.[0] ?? null">
          <p v-if="errors.file" class="mt-1 text-sm text-danger">{{ errors.file }}</p>
          <p v-else class="mt-1 text-sm text-muted">{{ $t('ws.docs.pdfHelp') }}</p>
        </div>
        <FormField v-model="form.title" name="title" :label="$t('ws.docs.title')" :maxlength="190" :error="errors.title" />
        <FormField v-model="form.access" type="radio-cards" name="access" :label="$t('ws.docs.who')" :options="[{ value: 'members', label: $t('ws.docs.access.members'), hint: $t('ws.docs.accessHint.members') }, { value: 'request', label: $t('ws.docs.access.request'), hint: $t('ws.docs.accessHint.request') }]" />
        <div class="grid gap-4 sm:grid-cols-2">
          <FormField :model-value="form.access_days ?? ''" type="number" name="access_days" :min="1" :max="90" :label="$t('ws.docs.accessDays')" :help="$t('ws.docs.accessDaysHelp')" :error="errors.access_days" @update:model-value="(v) => (form.access_days = v === '' ? null : Number(v))" />
          <FormField v-model="form.allow_download" type="checkbox" name="allow_download" :label="$t('ws.docs.allowDownload')" class="self-end" />
        </div>
      </div>
      <div class="mt-6 flex justify-end gap-2"><AppButton variant="ghost" @click="open = false">{{ $t('common.cancel') }}</AppButton><AppButton :loading="busy === 'upload'" @click="upload">{{ $t('ws.docs.send') }}</AppButton></div>
    </Modal>
  </div>
</template>
