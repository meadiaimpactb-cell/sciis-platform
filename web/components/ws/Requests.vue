<script setup lang="ts">
/**
 * Inbox of the company: deck, pitch and interest requests in tabs, each investor anonymous (tier, kind, sectors, ticket)
 * until accepted; accept, propose a time or decline one by one or several at once; how fast the company answers.
 */
import type { RequestItem, ResponseSpeed, WsListing } from '~/types/directory'
import { chipTone } from '~/utils/requests'
import { confirmDialog, toastApiError, toastSuccess, toastError } from '~/utils/notify'

const props = defineProps<{ listing: WsListing }>()
const { t } = useI18n()
const api = useApi()
const route = useRoute()
const router = useRouter()
const { path } = useCompany()
const { date, number } = useFormat()
interface Meta { current_page: number, last_page: number, total: number, waiting: Record<string, number>, response: ResponseSpeed, decline_reasons: { id: number, label: string }[] }
const TYPES = computed(() => (props.listing.type === 'startup' ? ['deck', 'pitch'] : ['deck', 'pitch', 'interest']))
const type = computed(() => (typeof route.query.type === 'string' && TYPES.value.includes(route.query.type) ? route.query.type : TYPES.value[0]!))
const status = computed(() => (typeof route.query.status === 'string' ? route.query.status : 'open'))
const page = computed(() => Number(route.query.page) || 1)
const setQuery = (q: Record<string, string | number | undefined>) => router.replace({ query: { ...route.query, page: undefined, ...q } })
const { data, loading, refresh } = useAsyncResource(() => api.get<{ data: RequestItem[], meta: Meta }>(path('/requests'), {
  type: type.value, status: status.value === 'all' ? undefined : status.value === 'done' ? 'completed,declined,expired,cancelled,no_show,rejected' : status.value, page: page.value, per_page: 20,
}))
watch(() => [type.value, status.value, page.value, props.listing.id], () => { selected.value = []; void refresh() })
const rows = computed(() => data.value?.data ?? [])
const meta = computed(() => data.value?.meta)
const labelOf = (k: string) => t(`ws.req.types.${props.listing.type === 'opportunity' && k !== 'interest' ? `${k}Opp` : k}`)
const tabs = computed(() => TYPES.value.map((k) => ({ key: k, label: labelOf(k), count: meta.value?.waiting[k] || undefined })))

// panel
const open = ref<RequestItem | null>(null)
const { load: loadOne } = useRequestApi('company')
watch(() => route.query.id, async (id) => {
  if (typeof id !== 'string') { open.value = null; return }
  open.value = rows.value.find((r) => r.id === id) ?? await loadOne(id).catch(() => null)
}, { immediate: true })
const show = (r: RequestItem) => router.replace({ query: { ...route.query, id: r.id } })
const close = () => router.replace({ query: { ...route.query, id: undefined } })
const replace = (r: RequestItem) => {
  open.value = r
  const i = data.value?.data.findIndex((x) => x.id === r.id) ?? -1
  if (data.value && i >= 0) data.value.data[i] = r
}

// bulk
const selected = ref<string[]>([])
const selectable = computed(() => rows.value.filter((r) => r.can.accept || r.can.decline))
const allOn = computed(() => selectable.value.length > 0 && selectable.value.every((r) => selected.value.includes(r.id)))
const toggleAll = () => { selected.value = allOn.value ? [] : selectable.value.map((r) => r.id) }
const reason = ref<number | null>(null)
const declineOpen = ref(false)
const busy = ref<string | null>(null)
const bulk = async (action: 'accept' | 'decline') => {
  if (action === 'accept' && !(await confirmDialog(t('ws.req.bulkAcceptTitle'), t('ws.req.bulkAcceptText', { n: selected.value.length }, selected.value.length), t('ws.req.bulkAcceptYes')))) return
  busy.value = action
  try {
    const r = await api.post<{ data: { done: number, failed: { id: string, message: string }[] } }>(path('/requests/bulk'), { ids: selected.value, action, reason_id: action === 'decline' ? reason.value : undefined })
    if (r.data.done) toastSuccess(t(`ws.req.bulkDone.${action}`, { n: r.data.done }, r.data.done))
    if (r.data.failed.length) toastError(r.data.failed[0]!.message)
    selected.value = []
    declineOpen.value = false
    await refresh()
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const speed = computed(() => meta.value?.response)
</script>

<template>
  <div class="space-y-5">
    <div v-if="speed" class="grid grid-cols-3 gap-3">
      <div class="kpi"><span class="kpi__n num">{{ number(speed.waiting) }}</span><span class="kpi__l">{{ $t('ws.dash.kpi.waiting') }}</span></div>
      <div class="kpi"><span class="kpi__n num">{{ speed.median_hours == null ? '—' : number(Math.round(speed.median_hours)) }}</span><span class="kpi__l">{{ $t('ws.dash.kpi.speedHours') }}</span></div>
      <div class="kpi"><span class="kpi__n num">{{ speed.answered_rate == null ? '—' : `${speed.answered_rate}%` }}</span><span class="kpi__l">{{ $t('ws.dash.kpi.answered') }}</span></div>
    </div>
    <InlineAlert tone="info">{{ $t('ws.req.anonymous') }}</InlineAlert>
    <Tabs :tabs="tabs" :model-value="type" @update:model-value="(k) => setQuery({ type: k })" />
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap gap-2" role="group" :aria-label="$t('ws.req.filter')">
        <button v-for="s in ['open', 'all', 'done']" :key="s" type="button" class="chip" :class="status === s && 'chip-active'" :aria-pressed="status === s" @click="setQuery({ status: s === 'open' ? undefined : s })">{{ $t(`ws.req.status.${s}`) }}</button>
      </div>
      <div v-if="selected.length" class="flex flex-wrap items-center gap-2">
        <span class="text-sm text-muted">{{ $t('ws.req.selected', { n: selected.length }, selected.length) }}</span>
        <AppButton size="sm" :loading="busy === 'accept'" @click="bulk('accept')">{{ $t('ws.req.acceptAll') }}</AppButton>
        <AppButton size="sm" variant="outline" @click="reason = null; declineOpen = true">{{ $t('ws.req.declineAll') }}</AppButton>
      </div>
    </div>

    <div v-if="loading && !data" class="space-y-3" aria-busy="true"><span v-for="i in 3" :key="i" class="skeleton block h-24 rounded-3xl" /></div>
    <EmptyState v-else-if="!rows.length" icon="inbox" :title="$t('ws.req.empty')" :text="$t('ws.req.emptyText')" />
    <div v-else class="card overflow-hidden">
      <div class="overflow-x-auto">
        <table class="table-base">
          <thead><tr>
            <th class="w-10"><input type="checkbox" class="h-4 w-4 accent-navy" :checked="allOn" :disabled="!selectable.length" :aria-label="$t('ws.req.selectAll')" @change="toggleAll"></th>
            <th>{{ $t('ws.req.investor') }}</th><th>{{ $t('ws.req.received') }}</th><th>{{ $t('common.status') }}</th><th><span class="sr-only">{{ $t('common.actions') }}</span></th>
          </tr></thead>
          <tbody>
            <tr v-for="r in rows" :key="r.id" :class="r.status === 'awaiting_startup' && 'bg-amber-50/40'">
              <td><input v-if="r.can.accept || r.can.decline" v-model="selected" type="checkbox" class="h-4 w-4 accent-navy" :value="r.id" :aria-label="$t('ws.req.selectOne', { d: date(r.created_at) })"></td>
              <td class="min-w-[260px]">
                <p v-if="r.investor?.identity" class="font-semibold text-ink">{{ r.investor.identity.name }}<span v-if="r.investor.identity.organization" class="font-normal text-muted"><i class="sep" aria-hidden="true" />{{ r.investor.identity.organization }}</span></p>
                <p v-else class="font-semibold text-ink">{{ r.investor?.summary.tier?.label ?? $t('request.investor') }}<span v-if="r.investor?.summary.kind" class="font-normal text-muted"><i class="sep" aria-hidden="true" />{{ r.investor.summary.kind }}</span></p>
                <p class="mt-0.5 text-sm text-muted">{{ [...new Set([...(r.investor?.summary.focus ?? []), ...(r.investor?.summary.sectors ?? [])])].slice(0, 3).join('، ') }}</p>
                <p v-if="r.is_priority" class="mt-1"><StateChip tone="ok" icon="star">{{ $t('ws.req.priority') }}</StateChip></p>
              </td>
              <td class="whitespace-nowrap text-sm"><span class="num">{{ date(r.created_at) }}</span><WsExpiry v-if="r.status === 'awaiting_startup'" class="mt-1" :at="r.expires_at" /></td>
              <td><StateChip :tone="chipTone(r.tone)">{{ r.status_label }}</StateChip></td>
              <td class="text-end"><AppButton size="sm" :variant="r.status === 'awaiting_startup' ? 'primary' : 'secondary'" @click="show(r)">{{ r.status === 'awaiting_startup' ? $t('ws.req.answer') : $t('ws.req.open') }}</AppButton></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
    <Pagination v-if="meta && meta.last_page > 1" :page="page" :last-page="meta.last_page" :total="meta.total" @update:page="(p: number) => setQuery({ page: p > 1 ? p : undefined })" />

    <RequestPanel :item="open" side="company" :decline-reasons="meta?.decline_reasons ?? []" @close="close" @update="replace" />
    <Modal :open="declineOpen" :title="$t('ws.req.declineAll')" size="sm" @close="declineOpen = false">
      <p class="text-t2">{{ $t('ws.req.declineLead', { n: selected.length }, selected.length) }}</p>
      <FormField v-model="reason" class="mt-4" type="select" name="reason" :label="$t('ws.req.reason')" :options="(meta?.decline_reasons ?? []).map((x) => ({ value: x.id, label: x.label }))" />
      <div class="mt-6 flex justify-end gap-2"><AppButton variant="ghost" @click="declineOpen = false">{{ $t('common.cancel') }}</AppButton><AppButton :loading="busy === 'decline'" @click="bulk('decline')">{{ $t('ws.req.declineSend') }}</AppButton></div>
    </Modal>
  </div>
</template>
