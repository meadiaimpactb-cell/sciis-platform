<script setup lang="ts">
/**
 * CALL — the call desk: calling the organisations of a programme with a guide, matching them with an investor, and each
 * caller's shortlist. Data and rules come from the API; the open tab and organisation live in the address.
 */
import type { ListFilters } from '~/components/calls/List.vue'
import type { CallDeskData, CallLead, CallRow } from '~/utils/calls'
import { callToday } from '~/utils/calls'
import { confirmDanger, toastApiError, warmDialogs } from '~/utils/notify'

definePageMeta({ layout: 'portal', middleware: ['role'], roles: [] })
const { t } = useI18n()
useHead({ title: t('calls.title') })
const api = useApi()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { download } = useReportDownload()
const allowed = computed(() => auth.canAny('calls.manage'))
const desk = useAsyncResource(() => (allowed.value ? api.get<{ data: CallDeskData }>('/admin/calls').then((r) => r.data) : Promise.resolve(null)))
const rows = computed(() => desk.data.value?.leads ?? [])

const q = (k: string) => (typeof route.query[k] === 'string' ? route.query[k] : '')
const setQuery = (v: Record<string, string | undefined>, push = false) => router[push ? 'push' : 'replace']({ query: { ...route.query, ...v } })
type Tab = 'calls' | 'match' | 'shortlist'
const tab = computed<Tab>(() => (['match', 'shortlist'].includes(q('tab')) ? q('tab') as Tab : 'calls'))
const tabs = computed(() => [{ key: 'calls', label: t('calls.tabs.calls') }, { key: 'match', label: t('calls.tabs.match') }, { key: 'shortlist', label: t('calls.tabs.shortlist'), count: rows.value.filter((r) => r.mark > 0).length }])

// the caller's name goes into the opening words and the message; it starts as the account's name and stays in this browser
const caller = ref('')
const notes = ref(true)
const wide = ref(false)
onMounted(() => {
  warmDialogs()
  caller.value = localStorage.getItem('sciis_call_name') ?? auth.me?.name ?? ''
  notes.value = localStorage.getItem('sciis_call_notes') !== '0'
  const media = window.matchMedia('(min-width: 1024px)')
  const sync = () => { wide.value = media.matches }
  sync()
  media.addEventListener('change', sync)
  onBeforeUnmount(() => media.removeEventListener('change', sync))
  watch(caller, (v) => localStorage.setItem('sciis_call_name', v))
  watch(notes, (v) => localStorage.setItem('sciis_call_notes', v ? '1' : '0'))
})

// ---------------------------------------------------------------- the list and the open organisation
const noFilters = (): ListFilters => ({ q: '', region: '', status: '', priority: '', origin: '', mark: '', due: false })
const filters = ref<ListFilters>(noFilters())
const plain = (s: string) => s.toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[٠-٩]/g, (c) => String(c.charCodeAt(0) - 1632))
const visible = computed(() => {
  const f = filters.value
  const words = plain(f.q.trim()).split(/\s+/).filter(Boolean)
  const today = callToday()
  return rows.value.filter((r) => {
    const text = plain([r.name, r.city, r.phone, r.contact_name].join(' '))
    return words.every((w) => text.includes(w)) && (!f.region || r.region === f.region) && (!f.status || r.status === f.status) && (!f.priority || String(r.priority) === f.priority)
      && (!f.origin || r.origin === f.origin) && (!f.mark || String(r.mark) === f.mark) && (!f.due || (!!r.next_on && r.next_on <= today))
  })
})
const current = computed(() => rows.value.find((r) => r.id === q('org')))
// the open organisation stays put while the list is filtered; a wide screen starts on the first one, an unknown one is dropped
watch([wide, () => desk.data.value, () => q('org'), tab], () => {
  if (!rows.value.length || tab.value !== 'calls' || current.value) return
  const first = wide.value ? (visible.value[0] ?? rows.value[0])!.id : undefined
  if (first || q('org')) void setQuery({ org: first })
})
const nextRow = computed(() => { const i = visible.value.findIndex((r) => r.id === current.value?.id); return visible.value[i + 1] })
const openLead = ref<{ flush: () => Promise<boolean>, dirty: () => boolean, take: (l: CallLead) => void } | null>(null)
/** Leaves the open organisation only once its answers are saved (or the caller accepts losing them). */
const settled = async () => !openLead.value || await openLead.value.flush() || await confirmDanger(t('calls.save.lostTitle'), t('calls.save.lostText'), t('calls.save.lostYes'))
const top = () => window.scrollTo({ top: 0 })
const open = async (id: string) => { if (id === current.value?.id && tab.value === 'calls') return; if (await settled()) { await setQuery({ tab: undefined, org: id }, !wide.value || tab.value !== 'calls'); top() } }
const back = async () => { if (await settled()) await setQuery({ org: undefined }) }
const switchTab = async (k: string) => { if (await settled()) await setQuery({ tab: k === 'calls' ? undefined : k }) }
const start = (id: string) => { filters.value = { ...noFilters(), mark: '1' }; void open(id) }
onBeforeRouteLeave(async () => await settled())

const saved = (lead: CallLead) => {
  const list = desk.data.value?.leads
  const i = list?.findIndex((r) => r.id === lead.id) ?? -1
  if (list && i >= 0) list[i] = { ...lead, mark: list[i]!.mark } // the mark is this caller's own and changes on its own
}
const mark = async (row: CallRow, value: -1 | 0 | 1) => {
  const before = row.mark
  const set = (v: -1 | 0 | 1) => { const r = rows.value.find((x) => x.id === row.id); if (r) r.mark = v }
  set(value)
  try { await api.put(`/admin/calls/${row.id}/mark`, { value }) } catch (e) { set(before); void toastApiError(e) }
}

// ---------------------------------------------------------------- adding, correcting, importing
const importing = ref(false)
const form = ref<{ lead: CallLead | null } | null>(null)
const formSaved = async (lead: CallLead) => {
  const isNew = !form.value?.lead
  form.value = null
  if (isNew) { await desk.refresh(); await open(lead.id) } else { openLead.value?.take(lead); saved(lead) }
}
const imported = async () => { importing.value = false; if (await settled()) { await desk.refresh(); if (current.value) await router.replace({ query: { ...route.query, org: undefined } }) } }
const removed = async () => { await setQuery({ org: undefined }); await desk.refresh() }
</script>

<template>
  <div>
    <PageHeader class="print:hidden" :title="$t('calls.title')" :sub="$t('calls.sub')" icon="phone">
      <template v-if="allowed && desk.data.value" #actions>
        <AppButton variant="secondary" @click="importing = true"><UiIcon name="upload" />{{ $t('calls.actions.import') }}</AppButton>
        <AppButton v-if="rows.length" variant="secondary" @click="download('/admin/calls/export.xlsx')"><UiIcon name="file" />{{ $t('calls.actions.export') }}</AppButton>
        <AppButton v-if="desk.data.value.can_edit_guide" variant="secondary" to="/app/admin/calls/guide"><UiIcon name="pencil" />{{ $t('calls.actions.guide') }}</AppButton>
      </template>
    </PageHeader>
    <InlineAlert v-if="!allowed" tone="warning" :title="$t('portal.roleGate.title')">{{ $t('portal.roleGate.text') }}</InlineAlert>
    <EmptyState v-else-if="desk.error.value && !desk.data.value" icon="alert" :title="$t('directory.error.title')"><AppButton @click="desk.refresh()">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <div v-else-if="!desk.data.value || (desk.loading.value && !rows.length)" class="grid gap-5 lg:grid-cols-[300px_minmax(0,1fr)]" aria-busy="true"><span class="skeleton block h-[32rem] rounded-2xl" /><span class="skeleton hidden h-[32rem] rounded-2xl lg:block" /></div>
    <EmptyState v-else-if="!rows.length" icon="phone" :title="$t('calls.empty.title')" :text="$t('calls.empty.text')"><div class="flex flex-wrap justify-center gap-2"><AppButton @click="importing = true"><UiIcon name="upload" />{{ $t('calls.actions.import') }}</AppButton><AppButton variant="secondary" @click="form = { lead: null }"><UiIcon name="plus" />{{ $t('calls.form.add') }}</AppButton></div></EmptyState>

    <template v-else>
      <Tabs class="mb-5 print:hidden" :tabs="tabs" :model-value="tab" @update:model-value="switchTab" />
      <div v-if="tab === 'calls'" id="panel-calls" role="tabpanel" aria-labelledby="tab-calls">
        <div class="mb-4 flex flex-wrap items-end gap-x-5 gap-y-3 print:hidden" :class="q('org') && 'max-lg:hidden'">
          <div class="w-full sm:w-64"><label class="label" for="call-caller">{{ $t('calls.caller') }}</label><input id="call-caller" v-model="caller" class="input" maxlength="80" autocomplete="name"></div>
          <label class="inline-flex min-h-11 cursor-pointer items-center gap-2.5 text-sm text-ink"><input v-model="notes" type="checkbox" class="h-4 w-4 accent-navy">{{ $t('calls.showNotes') }}</label>
          <AppButton class="sm:ms-auto" variant="ghost" @click="form = { lead: null }"><UiIcon name="plus" />{{ $t('calls.form.add') }}</AppButton>
        </div>
        <div class="grid items-start gap-5 lg:grid-cols-[300px_minmax(0,1fr)] print:block">
          <CallsList v-model="filters" class="print:hidden lg:sticky lg:top-20 lg:max-h-[calc(100vh-6rem)]" :class="q('org') && 'max-lg:hidden'" :rows="visible" :all="rows" :guide="desk.data.value.guide" :current="current?.id ?? ''" @open="open" />
          <CallsLead v-if="current" :id="current.id" ref="openLead" :row="current" :guide="desk.data.value.guide" :fields="desk.data.value.fields" :caller="caller" :notes="notes" :has-next="!!nextRow" @saved="saved" @mark="(v) => mark(current!, v)" @back="back" @next="nextRow && open(nextRow.id)" @edit="(lead) => form = { lead }" @deleted="removed" />
        </div>
      </div>
      <CallsMatch v-else-if="tab === 'match'" id="panel-match" role="tabpanel" aria-labelledby="tab-match" :rows="rows" :guide="desk.data.value.guide" @open="open" />
      <CallsShortlist v-else id="panel-shortlist" role="tabpanel" aria-labelledby="tab-shortlist" :rows="rows" :guide="desk.data.value.guide" @open="open" @start="start" @mark="mark" />
    </template>

    <CallsImport :open="importing" @close="importing = false" @done="imported" />
    <CallsLeadForm v-if="desk.data.value" :open="!!form" :lead="form?.lead ?? null" :fields="desk.data.value.fields" @close="form = null" @saved="formSaved" />
  </div>
</template>
