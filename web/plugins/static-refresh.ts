/**
 * Static hosting build only (runtimeConfig.public.staticMode === 'true'): prerendered pages carry the data that existed
 * at build time. The build also records the API's public content version (GET /public/content-version) in the payload;
 * the browser asks for the current version at once and, ONLY when it changed, re-runs the page's useAsyncData calls and
 * reads the buttons and texts again as soon as the page is interactive. So content edited in the admin panel shows up
 * without a second full render (and the API calls behind it) on every visit. What must be right from the first paint
 * (switched-off buttons, page photos) comes earlier still, from /site-state.js (build/siteState.ts).
 * A page already open follows later saves by itself (below).
 * Client-side navigations already fetch fresh data because payload extraction is disabled in that build.
 */
export default defineNuxtPlugin(async (nuxtApp) => {
  if (useRuntimeConfig().public.staticMode !== 'true') return
  const api = useApi()
  const fetchVersion = () => api.get<{ data: { version: string } }>('/public/content-version').then((r) => r.data.version).catch(() => null)
  const built = useState<string | null>('content-version', () => null)

  if (import.meta.server) {
    built.value = await fetchVersion()
    return
  }

  const route = useRouter().currentRoute
  // the panel and the sign-in screens hold forms being filled in: never fetched again under someone's hands
  const isPublic = () => !/^\/(en\/)?(app|auth)(\/|$)/.test(route.value.path)
  // the photo frame comes whole in /site-state.js: while that file gives it, the API is not asked for it as well
  let frameInFile = !!(window as Window & { __SITE_STATE?: { frame?: unknown } }).__SITE_STATE?.frame
  const readAgain = async () => {
    if (!isPublic()) return
    // looked up when needed, never kept: the texts plugin (ui-texts.ts) is set up after this one
    const again = [nuxtApp.$siteButtons, nuxtApp.$uiTexts, frameInFile ? undefined : nuxtApp.$photoFrames] as ({ refresh?: () => Promise<void> } | undefined)[]
    await Promise.allSettled([...again.map((r) => r?.refresh?.()), refreshNuxtData()])
  }
  const apply = (current: string | null) => {
    // unreachable API → keep what is on the page
    if (!current || current === built.value || !isPublic()) return
    built.value = current
    void readAgain()
  }

  const first = fetchVersion()
  // the shell (200.html) carries no built data: everything on it was just fetched
  if (!nuxtApp.payload.serverRendered) void first.then((v) => { built.value ??= v })
  else nuxtApp.hooks.hookOnce('app:suspense:resolve', () => { void first.then(apply) })

  // An open page follows what is saved. A tab being looked at asks every few seconds for /site-state.js, a small plain
  // file that the API writes again after each save (slower on a page left open for long, and at once when the visitor
  // comes back to it).
  // The switched-off buttons and the photo frame are in the file itself, so they change without another request.
  let known: string | null = null
  let since = Date.now()
  let timer: ReturnType<typeof setTimeout> | undefined
  const look = async () => {
    clearTimeout(timer)
    if (document.visibilityState !== 'visible') return
    const open = Date.now() - since
    let pause = open < 3 * 60_000 ? 2500 : open < 10 * 60_000 ? 5000 : 20_000
    if (isPublic()) {
      const now = await fetch('/site-state.js', { cache: 'no-cache' }).then((r) => (r.ok ? r.text() : null)).catch(() => null)
      if (now?.startsWith('window.__SITE_STATE=')) {
        if (now !== known) {
          const state = JSON.parse(now.slice('window.__SITE_STATE='.length).trim().replace(/;$/, '')) as { v?: string; hidden?: string[]; frame?: unknown }
          // the frame is taken from every new reading of the file, the first one and the one after the panel's own
          // message too (`known` emptied below), since nothing else reads it
          frameInFile = !!state.frame
          if (state.frame) (nuxtApp.$photoFrames as { set: (frame: unknown) => void }).set(state.frame)
          if (known !== null) {
            if (state.hidden) (nuxtApp.$siteButtons as { set: (list: string[]) => void }).set(state.hidden)
            built.value = state.v ?? built.value
            void readAgain()
          }
        }
        known = now
      } else { pause = 20_000; frameInFile = false }
    }
    clearTimeout(timer)
    timer = setTimeout(look, pause)
  }
  nuxtApp.hook('app:mounted', () => { void look() })
  // In the browser of whoever saved it: at once, the panel says so (the file then says the same, which is no news).
  if (typeof BroadcastChannel !== 'undefined') new BroadcastChannel(SITE_CHANGED).onmessage = () => { known = null; void readAgain() }
  document.addEventListener('visibilitychange', () => {
    since = Date.now()
    void look()
  })
})
