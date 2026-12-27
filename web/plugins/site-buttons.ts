// CMS — the buttons the council switched off (admin → content → «الأزرار», utils/siteButtons.ts). The server (and the
// static prerender) reads the list once and hands it to the browser in the payload, so the first render and hydration
// agree. Templates ask `$btn('page.button')`; `$siteButtons.refresh()` reads the list again — the static site calls it
// when the public content changed. An answer that says the same changes nothing on the page.
import type { PublicPage } from '~/types/api'
import type { SiteButtonKey } from '~/utils/siteButtons'

export default defineNuxtPlugin({
  name: 'site-buttons',
  async setup() {
    const api = useApi()
    const hidden = useState<string[] | null>('site-buttons', () => null)
    const read = () => api.get<{ data: PublicPage }>('/public/pages/site-buttons')
      .then((r) => { const list = r.data?.meta?.buttons?.hidden; return Array.isArray(list) ? list.filter((k): k is string => typeof k === 'string') : [] })
      // nothing saved yet: every button shows; the API out of reach: keep what is known (null on the server makes the
      // browser ask again, so a hidden button does not come back because one read failed)
      .catch((e: { status?: number, statusCode?: number }) => ((e?.status ?? e?.statusCode) === 404 ? [] : hidden.value))
    const set = (list: string[] | null) => { if (JSON.stringify(list) !== JSON.stringify(hidden.value)) hidden.value = list }
    if (hidden.value === null) set(await read())
    const off = computed(() => new Set(hidden.value ?? []))

    return {
      provide: {
        /** Whether this button shows. */
        btn: (key: SiteButtonKey) => !off.value.has(key),
        siteButtons: { refresh: async () => set(await read()), set },
      },
    }
  },
})
