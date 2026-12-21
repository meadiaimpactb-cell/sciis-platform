<script setup lang="ts">
/** ADM — the directory desk: profiles waiting for review first, everything published, and company news to approve. */
import type { AdminListing, AdminListingCounts, AdminUpdate } from '~/types/directory'
import { shownState } from '~/utils/wsFields'

definePageMeta({ layout: 'portal', middleware: ['role'], roles: [] })
const { t } = useI18n()
useHead({ title: t('ladm.list.title') })
const api = useApi()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { date, number } = useFormat()
const allowed = computed(() => auth.canAny('teasers.approve'))
interface Page<T> { data: T[], meta: { current_page: number, last_page: number, total: number, counts?: AdminListingCounts } }

const q = (k: string) => (typeof route.query[k] === 'string' ? route.query[k] : '')
const setQuery = (v: Record<string, string | number | undefined>) => router.replace({ query: { ...route.query, page: undefined, ...v } })
const tab = computed(() => (q('tab') === 'updates' ? 'updates' : 'profiles'))
const page = computed(() => Number(q('page')) || 1)
const search = ref(q('q'))
let timer: ReturnType<typeof setTimeout>
watch(search, (v) => { clearTimeout(timer); timer = setTimeout(() => void setQuery({ q: v.trim() || undefined }), 350) })

const list = useAsyncResource(() => (allowed.value ? api.get<Page<AdminListing>>('/admin/listings', { state: q('state') || undefined, type: q('type') || undefined, q: q('q') || undefined, page: tab.value === 'profiles' ? page.value : 1 }) : Promise.resolve(null)))
const updateStatus = computed(() => q('status') || 'pending')
const updates = useAsyncResource(() => (allowed.value ? api.get<Page<AdminUpdate>>('/admin/listing-updates', { status: updateStatus.value, page: tab.value === 'updates' ? page.value : 1 }) : Promise.resolve(null)))
watch(() => [q('state'), q('type'), q('q'), q('page'), q('tab')], () => { if (tab.value === 'profiles') void list.refresh() })
watch(() => [updateStatus.value, q('page'), q('tab')], () => { if (tab.value === 'updates') void updates.refresh() })
const reviewed = () => { void updates.refresh(); void list.refresh() }

const rows = computed(() => list.data.value?.data ?? [])
const counts = computed(() => list.data.value?.meta.counts)
const tabs = computed(() => [{ key: 'profiles', label: t('ladm.list.profiles') }, { key: 'updates', label: t('ladm.list.updates'), count: counts.value?.updates || undefined }])
const STATES = ['', 'in_review', 'published', 'draft', 'unlisted', 'stale']
const TONE = { none: 'off', draft: 'off', in_review: 'wait', changes_requested: 'bad', published: 'ok' } as const
const creating = ref(false)
</script>

<template>
  <div>
    <PageHeader :title="$t('ladm.list.title')" :sub="$t('ladm.list.sub')" icon="folder">
      <template v-if="allowed" #actions><AppButton size="sm" @click="creating = true">+ {{ $t('ladm.create.button') }}</AppButton></template>
    </PageHeader>
    <InlineAlert v-if="!allowed" tone="warning" :title="$t('portal.roleGate.title')">{{ $t('portal.roleGate.text') }}</InlineAlert>
    <div v-else class="space-y-6">
      <div v-if="counts" class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <button type="button" class="kpi" @click="setQuery({ tab: undefined, state: 'in_review' })"><span class="kpi__n num">{{ number(counts.in_review) }}</span><span class="kpi__l">{{ $t('ladm.list.kpi.review') }}</span></button>
        <button type="button" class="kpi" @click="setQuery({ tab: 'updates', status: undefined })"><span class="kpi__n num">{{ number(counts.updates) }}</span><span class="kpi__l">{{ $t('ladm.list.kpi.updates') }}</span></button>
        <button type="button" class="kpi" @click="setQuery({ tab: undefined, state: 'published' })"><span class="kpi__n num">{{ number(counts.published) }}</span><span class="kpi__l">{{ $t('ladm.list.kpi.published') }}</span></button>
        <button type="button" class="kpi" @click="setQuery({ tab: undefined, state: 'stale' })"><span class="kpi__n num">{{ number(counts.stale) }}</span><span class="kpi__l">{{ $t('ladm.list.kpi.stale') }}</span></button>
      </div>
      <Tabs :tabs="tabs" :model-value="tab" @update:model-value="(k) => setQuery({ tab: k === 'updates' ? k : undefined })" />

      <template v-if="tab === 'profiles'">
        <div class="flex flex-wrap items-center gap-3">
          <div class="flex flex-wrap gap-2" role="group" :aria-label="$t('common.status')">
            <button v-for="s in STATES" :key="s" type="button" class="chip" :class="q('state') === s && 'chip-active'" :aria-pressed="q('state') === s" @click="setQuery({ state: s || undefined })">{{ $t(`ladm.list.states.${s || 'all'}`) }}</button>
          </div>
          <select class="input !w-auto" :value="q('type')" :aria-label="$t('ladm.type')" @change="setQuery({ type: ($event.target as HTMLSelectElement).value || undefined })">
            <option value="">{{ $t('ladm.allTypes') }}</option><option value="startup">{{ $t('ladm.types.startup') }}</option><option value="opportunity">{{ $t('ladm.types.opportunity') }}</option>
          </select>
          <input v-model="search" type="search" class="input min-w-0 sm:max-w-xs" :placeholder="$t('ladm.list.search')" :aria-label="$t('common.search')">
        </div>
        <div v-if="list.loading.value && !list.data.value" class="space-y-3" aria-busy="true"><span v-for="i in 4" :key="i" class="skeleton block h-16 rounded-2xl" /></div>
        <EmptyState v-else-if="list.error.value && !list.data.value" icon="alert" :title="$t('directory.error.title')"><AppButton @click="list.refresh()">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
        <EmptyState v-else-if="!rows.length" icon="folder" :title="$t('ladm.list.empty')" :text="$t('ladm.list.emptyText')" />
        <div v-else class="card overflow-hidden"><div class="relative overflow-x-auto">
          <table class="table-base">
            <thead><tr><th>{{ $t('common.name') }}</th><th>{{ $t('ladm.type') }}</th><th>{{ $t('common.status') }}</th><th>{{ $t('ladm.complete') }}</th><th>{{ $t('ladm.lastStep') }}</th><th><span class="sr-only">{{ $t('common.actions') }}</span></th></tr></thead>
            <tbody>
              <tr v-for="r in rows" :key="r.id" :class="r.review_state === 'in_review' && 'bg-amber-50/40'">
                <td><span class="flex min-w-[200px] items-center gap-3"><ListingLogo :src="r.logo_url" :name="r.name" :size="40" /><NuxtLink :to="$localePath(`/app/admin/listings/${r.id}`)" class="font-semibold text-ink hover:text-accent-text">{{ r.name }}<span v-if="r.owner" class="block text-sm font-normal text-muted">{{ r.owner }}</span></NuxtLink></span></td>
                <td class="min-w-[130px] text-sm">{{ r.category?.label ?? $t(`ladm.types.${r.type}`) }}<span v-if="r.sector" class="block text-muted">{{ r.sector }}</span></td>
                <td><span class="flex flex-wrap gap-1.5"><StateChip :tone="TONE[shownState(r)]">{{ $t(`ws.state.${shownState(r)}`) }}</StateChip><StateChip v-if="r.path && r.review_state !== 'none'" tone="ok">{{ $t('ladm.list.live') }}</StateChip><StateChip v-if="r.status === 'unlisted'" tone="bad" icon="eye">{{ r.status_label }}</StateChip><StateChip v-if="r.is_stale" tone="wait" icon="alert">{{ $t('ladm.list.states.stale') }}</StateChip><StateChip v-if="r.audience === 'partners_only'" tone="off" icon="lock">{{ $t('ladm.audience.partners_only') }}</StateChip></span></td>
                <td class="num">{{ r.completeness.percent }}%</td>
                <td class="whitespace-nowrap text-sm text-muted"><span class="num">{{ date(r.submitted_at ?? r.data_updated_at ?? r.published_at) }}</span></td>
                <td class="text-end"><AppButton size="sm" :variant="r.review_state === 'in_review' ? 'primary' : 'secondary'" :to="`/app/admin/listings/${r.id}`">{{ r.review_state === 'in_review' ? $t('ladm.list.review') : $t('ladm.list.open') }}</AppButton></td>
              </tr>
            </tbody>
          </table>
        </div></div>
        <Pagination v-if="list.data.value" :page="page" :last-page="list.data.value.meta.last_page" :total="list.data.value.meta.total" @update:page="(p: number) => setQuery({ page: p > 1 ? p : undefined })" />
      </template>

      <template v-else>
        <div class="flex flex-wrap gap-2" role="group" :aria-label="$t('common.status')">
          <button v-for="s in ['pending', 'published', 'rejected']" :key="s" type="button" class="chip" :class="updateStatus === s && 'chip-active'" :aria-pressed="updateStatus === s" @click="setQuery({ status: s === 'pending' ? undefined : s })">{{ $t(`ladm.upd.status.${s}`) }}</button>
        </div>
        <div v-if="updates.loading.value && !updates.data.value" class="space-y-3" aria-busy="true"><span v-for="i in 3" :key="i" class="skeleton block h-28 rounded-3xl" /></div>
        <LadmUpdates v-else :items="updates.data.value?.data ?? []" linked @changed="reviewed" />
        <Pagination v-if="updates.data.value" :page="page" :last-page="updates.data.value.meta.last_page" :total="updates.data.value.meta.total" @update:page="(p: number) => setQuery({ page: p > 1 ? p : undefined })" />
      </template>
    </div>
    <LadmCreate v-if="creating" @close="creating = false" />
  </div>
</template>
