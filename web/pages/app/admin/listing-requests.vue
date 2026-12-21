<script setup lang="ts">
/**
 * ADM — the coordinator's desk: investor requests that wait for the council, the whole pipeline of requests with both
 * sides' outcome, and the introductions members asked for.
 */
import type { Introduction, RequestItem } from '~/types/directory'
import { chipTone } from '~/utils/requests'
import { confirmDialog, toastApiError, toastSuccess } from '~/utils/notify'

definePageMeta({ layout: 'portal', middleware: ['role'], roles: [] })
const { t } = useI18n()
useHead({ title: t('ladm.req.title') })
const api = useApi()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { date, dateTime, number } = useFormat()
const allowed = computed(() => auth.canAny('nominations.manage'))
interface Meta { current_page: number, last_page: number, total: number, counts?: { in_review: number, open: number, connected: number, introductions: number } }

const q = (k: string) => (typeof route.query[k] === 'string' ? route.query[k] : '')
const setQuery = (v: Record<string, string | number | undefined>) => router.replace({ query: { ...route.query, page: undefined, ...v } })
const tab = computed(() => (q('tab') === 'introductions' ? 'introductions' : 'requests'))
const page = computed(() => Number(q('page')) || 1)
const status = computed(() => q('status') || 'in_review')
const search = ref(q('q'))
let timer: ReturnType<typeof setTimeout>
watch(search, (v) => { clearTimeout(timer); timer = setTimeout(() => void setQuery({ q: v.trim() || undefined }), 350) })

const list = useAsyncResource(() => (allowed.value
  ? api.get<{ data: RequestItem[], meta: Meta }>('/admin/listing-requests', { status: ['all', 'connected'].includes(status.value) ? undefined : status.value, connected: status.value === 'connected' ? 1 : undefined, type: q('type') || undefined, q: q('q') || undefined, page: tab.value === 'requests' ? page.value : 1 })
  : Promise.resolve(null)))
const intros = useAsyncResource(() => (allowed.value ? api.get<{ data: Introduction[], meta: Meta }>('/admin/introductions', { status: q('intro') || undefined, page: tab.value === 'introductions' ? page.value : 1 }) : Promise.resolve(null)))
watch(() => [status.value, q('type'), q('q'), q('page'), q('tab')], () => { if (tab.value === 'requests') void list.refresh() })
watch(() => [q('intro'), q('page'), q('tab')], () => { if (tab.value === 'introductions') void intros.refresh() })
const rows = computed(() => list.data.value?.data ?? [])
const counts = computed(() => list.data.value?.meta.counts)
const tabs = computed(() => [{ key: 'requests', label: t('ladm.req.tabs.requests'), count: counts.value?.in_review || undefined }, { key: 'introductions', label: t('ladm.req.tabs.introductions'), count: counts.value?.introductions || undefined }])

// ---------------------------------------------------------------- one request (also opened by notifications: ?request=)
const open = ref<RequestItem | null>(null)
watch(() => q('request'), async (id) => {
  if (!id || !allowed.value) { open.value = null; return }
  open.value = rows.value.find((r) => r.id === id) ?? await api.get<{ data: RequestItem }>(`/admin/listing-requests/${id}`).then((r) => r.data).catch(() => null)
}, { immediate: true })
const show = (r: RequestItem) => router.replace({ query: { ...route.query, request: r.id } })
const close = () => router.replace({ query: { ...route.query, request: undefined } })
const busy = ref<string | null>(null)
const rejecting = ref<RequestItem | null>(null)
const reason = ref('')
const after = async (r: RequestItem, key: string) => {
  toastSuccess(t(key))
  if (open.value) open.value = r
  await list.refresh()
}
const approve = async (r: RequestItem) => {
  if (!(await confirmDialog(t('ladm.req.approveTitle'), t('ladm.req.approveText', { v: r.listing.name }), t('ladm.req.approveYes')))) return
  busy.value = r.id
  try { await after((await api.post<{ data: RequestItem }>(`/admin/listing-requests/${r.id}/approve`)).data, 'ladm.req.approved') } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const reject = async () => {
  const r = rejecting.value
  if (!r) return
  busy.value = r.id
  try {
    const next = (await api.post<{ data: RequestItem }>(`/admin/listing-requests/${r.id}/reject`, { reason: reason.value.trim() })).data
    rejecting.value = null
    await after(next, 'ladm.req.rejected')
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}

// ---------------------------------------------------------------- introductions
const handling = ref<{ item: Introduction, status: 'arranged' | 'declined' } | null>(null)
const note = ref('')
const handle = async () => {
  const h = handling.value
  if (!h) return
  busy.value = h.item.id
  try {
    await api.patch(`/admin/introductions/${h.item.id}`, { status: h.status, council_note: note.value.trim() || null })
    toastSuccess(t(`ladm.intro.done.${h.status}`))
    handling.value = null
    await Promise.all([intros.refresh(), list.refresh()])
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const INTRO_TONE: Record<string, 'ok' | 'wait' | 'bad'> = { requested: 'wait', arranged: 'ok', declined: 'bad' }
</script>

<template>
  <div>
    <PageHeader :title="$t('ladm.req.title')" :sub="$t('ladm.req.sub')" icon="inbox" />
    <InlineAlert v-if="!allowed" tone="warning" :title="$t('portal.roleGate.title')">{{ $t('portal.roleGate.text') }}</InlineAlert>
    <div v-else class="space-y-6">
      <div v-if="counts" class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <button type="button" class="kpi" @click="setQuery({ tab: undefined, status: undefined })"><span class="kpi__n num">{{ number(counts.in_review) }}</span><span class="kpi__l">{{ $t('ladm.req.kpi.review') }}</span></button>
        <button type="button" class="kpi" @click="setQuery({ tab: undefined, status: 'open' })"><span class="kpi__n num">{{ number(counts.open) }}</span><span class="kpi__l">{{ $t('ladm.req.kpi.open') }}</span></button>
        <button type="button" class="kpi" @click="setQuery({ tab: undefined, status: 'connected' })"><span class="kpi__n num">{{ number(counts.connected) }}</span><span class="kpi__l">{{ $t('ladm.req.kpi.connected') }}</span></button>
        <button type="button" class="kpi" @click="setQuery({ tab: 'introductions' })"><span class="kpi__n num">{{ number(counts.introductions) }}</span><span class="kpi__l">{{ $t('ladm.req.kpi.introductions') }}</span></button>
      </div>
      <Tabs :tabs="tabs" :model-value="tab" @update:model-value="(k) => setQuery({ tab: k === 'requests' ? undefined : k })" />

      <template v-if="tab === 'requests'">
        <div class="flex flex-wrap items-center gap-3">
          <div class="flex flex-wrap gap-2" role="group" :aria-label="$t('common.status')">
            <button v-for="s in ['in_review', 'open', 'connected', 'all']" :key="s" type="button" class="chip" :class="status === s && 'chip-active'" :aria-pressed="status === s" @click="setQuery({ status: s === 'in_review' ? undefined : s })">{{ $t(`ladm.req.states.${s}`) }}</button>
          </div>
          <select class="input !w-auto" :value="q('type')" :aria-label="$t('ladm.type')" @change="setQuery({ type: ($event.target as HTMLSelectElement).value || undefined })"><option value="">{{ $t('ladm.req.allTypes') }}</option><option v-for="k in ['deck', 'pitch', 'interest']" :key="k" :value="k">{{ $t(`ws.req.types.${k}`) }}</option></select>
          <input v-model="search" type="search" class="input min-w-0 sm:max-w-xs" :placeholder="$t('ladm.req.search')" :aria-label="$t('common.search')">
        </div>
        <div v-if="list.loading.value && !list.data.value" class="space-y-3" aria-busy="true"><span v-for="i in 4" :key="i" class="skeleton block h-16 rounded-2xl" /></div>
        <EmptyState v-else-if="list.error.value && !list.data.value" icon="alert" :title="$t('directory.error.title')"><AppButton @click="list.refresh()">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
        <EmptyState v-else-if="!rows.length" icon="inbox" :title="$t(status === 'in_review' ? 'ladm.req.emptyReview' : 'ladm.req.empty')" :text="$t('ladm.req.emptyText')" />
        <div v-else class="card overflow-hidden"><div class="overflow-x-auto">
          <table class="table-base">
            <thead><tr><th>{{ $t('ladm.req.investor') }}</th><th>{{ $t('ladm.req.target') }}</th><th>{{ $t('ladm.req.type') }}</th><th>{{ $t('ws.req.received') }}</th><th>{{ $t('common.status') }}</th><th><span class="sr-only">{{ $t('common.actions') }}</span></th></tr></thead>
            <tbody>
              <tr v-for="r in rows" :key="r.id" :class="r.can.review && 'bg-amber-50/40'">
                <td class="min-w-[180px]"><p class="font-semibold text-ink">{{ r.investor?.identity?.name ?? '—' }}</p><p class="text-sm text-muted">{{ [r.investor?.summary.tier?.label, r.investor?.identity?.organization].filter(Boolean).join(' | ') }}</p></td>
                <td class="min-w-[160px]"><NuxtLink :to="$localePath(`/app/admin/listings/${r.listing.id}`)" class="font-medium text-ink hover:text-accent-text">{{ r.listing.name }}</NuxtLink></td>
                <td class="text-sm">{{ r.type_label }}<StateChip v-if="r.is_priority" class="ms-2" tone="ok" icon="star">{{ $t('ws.req.priority') }}</StateChip></td>
                <td class="num whitespace-nowrap text-sm">{{ date(r.created_at) }}</td>
                <td><StateChip :tone="chipTone(r.tone)">{{ r.status_label }}</StateChip></td>
                <td><span class="flex justify-end gap-2"><AppButton v-if="r.can.review" size="sm" :loading="busy === r.id" @click="approve(r)">{{ $t('ladm.req.approve') }}</AppButton><AppButton size="sm" variant="secondary" @click="show(r)">{{ $t('ws.req.open') }}</AppButton></span></td>
              </tr>
            </tbody>
          </table>
        </div></div>
        <Pagination v-if="list.data.value" :page="page" :last-page="list.data.value.meta.last_page" :total="list.data.value.meta.total" @update:page="(p: number) => setQuery({ page: p > 1 ? p : undefined })" />
      </template>

      <template v-else>
        <div class="flex flex-wrap gap-2" role="group" :aria-label="$t('common.status')"><button v-for="s in ['', 'requested', 'arranged', 'declined']" :key="s" type="button" class="chip" :class="q('intro') === s && 'chip-active'" :aria-pressed="q('intro') === s" @click="setQuery({ intro: s || undefined })">{{ $t(`ladm.intro.states.${s || 'all'}`) }}</button></div>
        <div v-if="intros.loading.value && !intros.data.value" class="space-y-3" aria-busy="true"><span v-for="i in 3" :key="i" class="skeleton block h-28 rounded-3xl" /></div>
        <EmptyState v-else-if="!intros.data.value?.data.length" icon="users" :title="$t('ladm.intro.empty')" :text="$t('ladm.intro.emptyText')" />
        <ul v-else class="space-y-4">
          <li v-for="i in intros.data.value.data" :key="i.id" class="card p-5">
            <div class="flex flex-wrap items-center justify-between gap-2"><span class="num text-sm text-muted">{{ dateTime(i.created_at) }}</span><StateChip :tone="INTRO_TONE[i.status] ?? 'off'">{{ i.status_label }}</StateChip></div>
            <dl class="mt-3 grid gap-4 sm:grid-cols-2">
              <div v-for="p in [{ key: 'requester', v: i.requester }, { key: 'target', v: i.target }]" :key="p.key" class="min-w-0"><dt class="text-xs text-muted">{{ $t(`ladm.intro.${p.key}`) }}</dt><dd class="font-semibold text-ink">{{ p.v?.name ?? '—' }}<span v-if="p.v" class="mt-0.5 block text-sm font-normal"><a class="link break-all" dir="ltr" :href="`mailto:${p.v.email}`">{{ p.v.email }}</a><a v-if="p.v.phone" class="link num ms-3" dir="ltr" :href="`tel:${p.v.phone}`">{{ p.v.phone }}</a></span></dd></div>
            </dl>
            <p v-if="i.note" class="mt-3 whitespace-pre-line text-t2">{{ i.note }}</p>
            <p v-if="i.council_note" class="mt-3 rounded-2xl bg-ink/[0.04] px-4 py-3 text-sm text-text">{{ i.council_note }}</p>
            <div v-if="i.status === 'requested'" class="mt-4 flex flex-wrap justify-end gap-2 border-t border-border pt-4"><AppButton size="sm" variant="ghost" @click="note = ''; handling = { item: i, status: 'declined' }">{{ $t('ladm.intro.decline') }}</AppButton><AppButton size="sm" @click="note = ''; handling = { item: i, status: 'arranged' }">{{ $t('ladm.intro.arrange') }}</AppButton></div>
          </li>
        </ul>
        <Pagination v-if="intros.data.value" :page="page" :last-page="intros.data.value.meta.last_page" :total="intros.data.value.meta.total" @update:page="(p: number) => setQuery({ page: p > 1 ? p : undefined })" />
      </template>
    </div>

    <Modal :open="!!open" drawer :title="open?.type_label" @close="close">
      <div v-if="open" class="pb-6">
        <div class="mb-6 flex items-center gap-3"><ListingLogo :src="open.listing.logo_url" :name="open.listing.name" :size="48" /><div class="min-w-0 flex-1"><NuxtLink :to="$localePath(`/app/admin/listings/${open.listing.id}`)" class="font-semibold text-ink hover:text-accent-text">{{ open.listing.name }}</NuxtLink><p class="text-sm text-muted">{{ open.listing.sector }}</p></div><StateChip :tone="chipTone(open.tone)">{{ open.status_label }}</StateChip></div>
        <div v-if="open.can.review" class="mb-6 rounded-3xl border border-border p-5"><p class="text-t2">{{ $t('ladm.req.reviewLead') }}</p><div class="mt-4 flex flex-wrap gap-2"><AppButton :loading="busy === open.id" @click="approve(open)">{{ $t('ladm.req.approveYes') }}</AppButton><AppButton variant="ghost" @click="reason = ''; rejecting = open">{{ $t('ladm.req.reject') }}</AppButton></div></div>
        <RequestDetail :item="open" side="council" />
      </div>
    </Modal>
    <Modal :open="!!rejecting" size="sm" :title="$t('ladm.req.reject')" @close="rejecting = null">
      <form @submit.prevent="reject">
        <FormField v-model="reason" type="textarea" name="reason" :rows="3" :maxlength="500" required :label="$t('ladm.req.reason')" :help="$t('ladm.req.reasonHelp')" />
        <div class="mt-6 flex justify-end gap-2"><AppButton variant="ghost" @click="rejecting = null">{{ $t('common.cancel') }}</AppButton><AppButton type="submit" variant="danger" :disabled="reason.trim().length < 3" :loading="!!busy">{{ $t('ladm.req.rejectYes') }}</AppButton></div>
      </form>
    </Modal>
    <Modal :open="!!handling" size="sm" :title="handling ? $t(`ladm.intro.title.${handling.status}`) : ''" @close="handling = null">
      <form @submit.prevent="handle">
        <FormField v-model="note" type="textarea" name="council_note" :rows="3" :maxlength="1000" :label="$t('ladm.intro.note')" :help="$t('ladm.intro.noteHelp')" />
        <div class="mt-6 flex justify-end gap-2"><AppButton variant="ghost" @click="handling = null">{{ $t('common.cancel') }}</AppButton><AppButton type="submit" :loading="!!busy">{{ $t('ladm.intro.send') }}</AppButton></div>
      </form>
    </Modal>
  </div>
</template>
