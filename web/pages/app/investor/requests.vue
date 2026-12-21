<script setup lang="ts">
/**
 * Every request in one table — deck, 10-minute pitch, memo, meeting, interest — filtered by status; a row opens the side
 * panel with the timeline (`?id=` keeps it in the address). The monthly allowance is shown above the table.
 */
import type { RequestItem } from '~/types/directory'

definePageMeta({ layout: 'portal', middleware: ['investor'] })
const { t } = useI18n()
useHead({ title: t('iw.requests.title') })
const api = useApi()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { date } = useFormat()
type Quota = { limit: number | null, used: number, remaining: number | null }
type Page = { data: RequestItem[], meta: { current_page: number, last_page: number, total: number, open_count: number, quotas: { deck: Quota, pitch: Quota } } }
const FILTERS = { all: '', open: 'open', accepted: 'accepted,scheduled', done: 'completed', closed: 'rejected,declined,expired,cancelled,no_show' } as const
type Filter = keyof typeof FILTERS
const filter = ref<Filter>((Object.keys(FILTERS) as Filter[]).includes(route.query.status as Filter) ? route.query.status as Filter : 'all')
const page = ref(Number(route.query.page) || 1)
const { data, loading, refresh } = useAsyncResource(() => (auth.isApprovedMember
  ? api.get<Page>('/investor/directory/requests', { status: FILTERS[filter.value] || undefined, page: page.value, per_page: 20 })
  : Promise.resolve(null)))
watch([filter, page], () => { router.replace({ query: { ...route.query, status: filter.value === 'all' ? undefined : filter.value, page: page.value > 1 ? page.value : undefined } }); refresh() })
const open = ref<RequestItem | null>(null)
const openId = async (id: string | undefined) => {
  if (!id) { open.value = null; return }
  open.value = data.value?.data.find((r) => r.id === id) ?? (await api.get<{ data: RequestItem }>(`/investor/directory/requests/${id}`).then((r) => r.data).catch(() => null))
}
watch(() => route.query.id, (id) => openId(id as string | undefined), { immediate: true })
const show = (r: RequestItem) => router.replace({ query: { ...route.query, id: r.id } })
const close = () => router.replace({ query: { ...route.query, id: undefined } })
const updated = (r: RequestItem) => { open.value = r; const i = data.value?.data.findIndex((x) => x.id === r.id) ?? -1; if (data.value && i >= 0) data.value.data[i] = r }
</script>

<template>
  <div>
    <PageHeader :title="$t('iw.requests.title')" :sub="$t('iw.requests.sub')" />
    <MemberGate>
      <div v-if="data?.meta.quotas" class="mb-6 flex flex-wrap gap-3">
        <template v-for="k in (['deck', 'pitch'] as const)" :key="k">
          <span v-if="data.meta.quotas[k].limit !== null" class="rounded-full border border-border bg-surface px-4 py-2 text-sm text-t2 num">{{ $t(`iw.requests.quota.${k}`, { n: data.meta.quotas[k].remaining ?? 0, m: data.meta.quotas[k].limit ?? 0 }) }}</span>
          <span v-else class="rounded-full border border-border bg-surface px-4 py-2 text-sm text-t2">{{ $t(`iw.requests.unlimited.${k}`) }}</span>
        </template>
      </div>
      <div class="flex flex-wrap gap-2" role="group" :aria-label="$t('iw.requests.filter')">
        <button v-for="f in (Object.keys(FILTERS) as Filter[])" :key="f" type="button" class="chip" :class="filter === f && 'chip-active'" :aria-pressed="filter === f" @click="filter = f; page = 1">{{ $t(`iw.requests.filters.${f}`) }}</button>
      </div>
      <div v-if="loading && !data" class="mt-6 h-64 animate-pulse rounded-3xl bg-field" />
      <div v-else-if="data?.data.length" class="mt-6 overflow-x-auto rounded-3xl border border-border bg-surface">
        <table class="w-full text-start md:min-w-[44rem]">
          <thead><tr class="border-b border-border text-sm text-muted"><th class="px-5 py-3 text-start font-semibold">{{ $t('iw.requests.cols.listing') }}</th><th class="hidden px-5 py-3 text-start font-semibold md:table-cell">{{ $t('iw.requests.cols.type') }}</th><th class="px-5 py-3 text-start font-semibold">{{ $t('iw.requests.cols.status') }}</th><th class="hidden px-5 py-3 text-start font-semibold md:table-cell">{{ $t('iw.requests.cols.next') }}</th><th class="hidden px-5 py-3 text-start font-semibold md:table-cell">{{ $t('iw.requests.cols.updated') }}</th></tr></thead>
          <tbody>
            <tr v-for="r in data.data" :key="r.id" class="cursor-pointer border-b border-border last:border-0 hover:bg-ink/5" @click="show(r)">
              <td class="px-5 py-3"><button type="button" class="flex items-center gap-3 text-start kbd-focus" @click.stop="show(r)"><ListingLogo :src="r.listing.logo_url" :name="r.listing.name" :size="36" /><span class="font-medium text-ink">{{ r.listing.name }}<span class="block text-sm font-normal text-muted md:hidden">{{ r.type_label }}</span></span></button></td>
              <td class="hidden px-5 py-3 text-t2 md:table-cell">{{ r.type_label }}</td>
              <td class="px-5 py-3"><StateChip :tone="chipTone(r.tone)">{{ r.status_label }}</StateChip><span class="mt-1 block text-sm text-muted md:hidden">{{ r.next.label }}</span></td>
              <td class="hidden px-5 py-3 text-sm text-t2 md:table-cell">{{ r.next.label }}</td>
              <td class="hidden px-5 py-3 text-sm text-muted md:table-cell">{{ date(r.updated_at) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <EmptyState v-else class="mt-6" :title="$t('iw.requests.empty')" :text="$t('iw.requests.emptyText')" />
      <Pagination v-if="data && data.meta.last_page > 1" v-model:page="page" class="mt-6" :last-page="data.meta.last_page" :total="data.meta.total" />
      <RequestPanel :item="open" side="investor" @close="close" @update="updated" />
    </MemberGate>
  </div>
</template>
