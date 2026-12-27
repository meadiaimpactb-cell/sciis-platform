/**
 * The media centre's list: search, company, topic, order and page number live in the address, so what a visitor found
 * can be shared, reloaded and returned to. By default the articles go company by company in the order the council chose
 * (admin → content → news → «ترتيب الجهات»).
 */
import type { ContentImage, ContentItem } from '~/types/api'

export interface MediaChoice { key: string; name: string | null; count: number; logo?: ContentImage | null }
export interface MediaListMeta { current_page: number; last_page: number; per_page: number; total: number; sort: 'grouped' | 'newest'; publishers: MediaChoice[]; topics: MediaChoice[] }
const PARAMS = ['q', 'publisher', 'topic', 'sort', 'page'] as const
export type MediaAsk = Partial<Record<(typeof PARAMS)[number], string>>

export async function useMediaList(perPage = 18) {
  const api = useApi()
  const { locale } = useI18n()
  const route = useRoute()
  const router = useRouter()
  const nuxtApp = useNuxtApp()

  const fromRoute = (): MediaAsk => {
    const out: MediaAsk = {}
    for (const p of PARAMS) {
      const v = route.query[p]
      if (typeof v === 'string' && v.trim() !== '') out[p] = v
    }
    return out
  }
  // A prerendered page was rendered without a query string: start from the same state, then read the address.
  const ask = ref<MediaAsk>(useRuntimeConfig().public.staticMode === 'true' && nuxtApp.isHydrating ? {} : fromRoute())
  const syncRoute = () => {
    // until the prerendered page is fully alive, Nuxt answers any request with the data built into the page
    if (nuxtApp.isHydrating) return
    const now = fromRoute()
    if (PARAMS.some((p) => (now[p] ?? '') !== (ask.value[p] ?? ''))) ask.value = now
  }
  onMounted(() => onNuxtReady(syncRoute))
  watch(() => route.query, syncRoute)

  const params = computed(() => ({ ...ask.value, sort: ask.value.sort === 'newest' ? undefined : 'grouped', per_page: perPage }))
  const { data, pending, error, refresh } = await useAsyncData(
    `news-list-${locale.value}`,
    () => api.get<{ data: ContentItem[]; meta: MediaListMeta }>('/public/media', params.value),
    { watch: [params], dedupe: 'cancel' },
  )

  /** Changes what is asked for and goes back to the first page, unless the page number itself changes. */
  const set = (patch: MediaAsk, opts: { replace?: boolean } = {}) => {
    const next = Object.fromEntries(Object.entries({ ...ask.value, page: '', ...patch }).filter(([, v]) => v)) as MediaAsk
    ask.value = next
    const others = Object.fromEntries(Object.entries(route.query).filter(([k]) => !(PARAMS as readonly string[]).includes(k)))
    return router[opts.replace ? 'replace' : 'push']({ path: route.path, query: { ...others, ...next } })
  }
  const clear = () => set({ q: '', publisher: '', topic: '' })

  return {
    ask,
    items: computed(() => data.value?.data ?? []),
    meta: computed(() => data.value?.meta ?? null),
    /** Something is searched or chosen, so an empty list means «nothing matches», not «nothing is published». */
    narrowed: computed(() => !!(ask.value.q || ask.value.publisher || ask.value.topic)),
    pending,
    error,
    refresh,
    set,
    clear,
  }
}
export type MediaList = Awaited<ReturnType<typeof useMediaList>>
