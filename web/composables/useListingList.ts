/**
 * A directory list whose whole state lives in the address: filters, sort, view and page number — so a filtered list can
 * be shared, reloaded and returned to. `fixed` holds parameters the page imposes (the category of a category page),
 * `defaults` what applies until the visitor chooses otherwise (open opportunities on the hub).
 */
import type { Facets, ListingCard, ListingKind, ListMeta } from '~/types/directory'

export const LIST_PARAMS = [
  'q', 'sector', 'region', 'stage', 'category', 'entity_type', 'impact_area', 'status', 'raising', 'founded_from', 'founded_to', 'score_gte',
  'matches', 'instrument', 'round_type', 'min_ticket_gte', 'min_ticket_lte', 'amount_gte', 'amount_lte', 'return_gte', 'sort', 'dir', 'page', 'view',
] as const
export type ListParam = (typeof LIST_PARAMS)[number]
export type ListQuery = Partial<Record<ListParam, string>>
const NOT_FILTERS: ListParam[] = ['sort', 'dir', 'page', 'view']

export async function useListingList(kind: ListingKind, fixed: ListQuery = {}, perPage = 12, defaults: ListQuery = {}) {
  const api = useApi()
  const { locale } = useI18n()
  const route = useRoute()
  const router = useRouter()
  const { track } = useTrack()
  const staticBuild = useRuntimeConfig().public.staticMode === 'true'
  const nuxtApp = useNuxtApp()

  const fromRoute = (): ListQuery => {
    const out: ListQuery = {}
    for (const p of LIST_PARAMS) {
      const v = route.query[p]
      if (typeof v === 'string' && v !== '' && !(p in fixed)) out[p] = v
    }
    return out
  }
  const same = (a: ListQuery, b: ListQuery) => LIST_PARAMS.every((p) => (a[p] ?? '') === (b[p] ?? ''))
  // A prerendered page was rendered without a query string: start from the same state, then read the address.
  const query = ref<ListQuery>(staticBuild && nuxtApp.isHydrating ? {} : fromRoute())
  const params = computed(() => {
    const { view: _view, ...rest } = query.value
    return { ...defaults, ...rest, ...fixed, per_page: perPage }
  })
  // Everything that needs the component instance is registered before the first await.
  const syncRoute = () => {
    // until the prerendered page is fully alive, Nuxt answers any request with the data built into the page
    if (nuxtApp.isHydrating) return
    const now = fromRoute()
    if (!same(now, query.value)) query.value = now
  }
  onMounted(() => onNuxtReady(syncRoute))
  watch(() => route.query, syncRoute)

  const scope = `${kind}-${fixed.category ?? 'all'}-${locale.value}`
  const list = useAsyncData(`list-${scope}`, () => api.get<{ data: ListingCard[], meta: ListMeta }>(`/directory/${kind}`, params.value), { watch: [params], dedupe: 'cancel' })
  const facetData = useAsyncData(`facets-${scope}`, () => api.get<{ data: Facets }>(`/directory/${kind}/facets`, fixed.category ? { category: fixed.category } : undefined).then((r) => r.data).catch(() => null))
  useMemberRefresh(() => Promise.all([list.refresh(), facetData.refresh()]))
  await Promise.all([list, facetData])

  /** Changes filters and goes back to the first page (unless the page number itself changes). */
  const set = (patch: Partial<Record<ListParam, string | null | undefined>>, opts: { replace?: boolean } = {}) => {
    const next: Record<string, string> = {}
    for (const [k, v] of Object.entries({ ...query.value, ...('page' in patch ? {} : { page: null }), ...patch })) if (v != null && v !== '') next[k] = String(v)
    const changed = Object.keys(patch).find((k) => !NOT_FILTERS.includes(k as ListParam) && patch[k as ListParam])
    if (changed) track('filter_applied', { filter: changed, list: kind })
    query.value = next as ListQuery
    const keep = Object.fromEntries(Object.entries(route.query).filter(([k]) => !(LIST_PARAMS as readonly string[]).includes(k)))
    return router[opts.replace ? 'replace' : 'push']({ path: route.path, query: { ...keep, ...next }, hash: route.hash })
  }
  const values = (key: ListParam) => (query.value[key] ?? '').split(',').filter(Boolean)
  const toggle = (key: ListParam, value: string) => {
    const now = values(key)
    return set({ [key]: (now.includes(value) ? now.filter((v) => v !== value) : [...now, value]).join(',') })
  }
  const clear = () => set(Object.fromEntries(LIST_PARAMS.filter((p) => !NOT_FILTERS.includes(p)).map((p) => [p, null])))
  const activeCount = computed(() => Object.keys(query.value).filter((k) => !NOT_FILTERS.includes(k as ListParam)).length)
  /** Nothing is listed yet (no filter hides anything): the page shows what is coming instead of filters and zeros. */
  const bare = computed(() => !activeCount.value && list.data.value?.meta.total === 0)

  return {
    kind,
    fixed,
    query,
    cards: computed(() => list.data.value?.data ?? []),
    meta: computed(() => list.data.value?.meta ?? null),
    facets: facetData.data,
    loading: list.pending,
    error: list.error,
    refresh: list.refresh,
    set,
    toggle,
    values,
    clear,
    activeCount,
    bare,
  }
}
export type ListingList = Awaited<ReturnType<typeof useListingList>>
