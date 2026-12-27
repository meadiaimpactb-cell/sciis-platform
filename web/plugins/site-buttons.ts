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
    const set = (list: string[] | null) => {
      if (JSON.stringify(list) !== JSON.stringify(hidden.value)) hidden.value = list
      // the style a static page put in its <head> before drawing (build/siteState.ts) follows the same list: parts of the
      // page that have not come alive yet are still the HTML of the last build
      const off = import.meta.client ? document.getElementById('site-buttons-off') : null
      if (off) off.textContent = (list ?? []).map((k) => `[data-btn="${k}"]{display:none!important}`).join('')
    }
    if (hidden.value === null) set(await read())
    if (import.meta.client) {
      // known before the page drew; taken up right after hydration, which has to match the HTML as it was built
      const state = (window as Window & { __SITE_STATE?: { hidden?: string[] } }).__SITE_STATE
      if (state?.hidden) useNuxtApp().hooks.hookOnce('app:suspense:resolve', () => set(state.hidden!))
    }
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
