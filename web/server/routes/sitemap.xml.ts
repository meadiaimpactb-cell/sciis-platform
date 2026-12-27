import { siteModuleOf } from '~/utils/siteModules'

/**
 * Dynamic sitemap: static public pages in both locales + published news/events, startups and opportunities from the API, and the
 * stories / resources list pages only once they have published items (they are noindex while empty).
 * Areas the council closed in admin → settings → «أقسام الموقع» are left out (utils/siteModules.ts).
 * Cached for 10 minutes. Portal/auth routes are intentionally excluded (see public/robots.txt).
 */
const STATIC = ['/', '/about', '/impact-investing', '/membership', '/portfolio', '/opportunities', '/startups', '/for-investors', '/for-startups', '/for-opportunity-owners', '/request-call', '/for-entrepreneurs', '/tools', '/tools/investor-readiness', '/tools/project-readiness', '/faq', '/glossary', '/contact', '/news', '/legal/privacy', '/legal/terms', '/legal/disclaimer']
/** List pages that are listed only when the API returns at least one published item. */
const LISTS = [{ path: '/stories', api: 'stories' }, { path: '/resources', api: 'resources' }] as const

interface Item { slug: string; body?: string | null; published_at?: string | null; updated_at?: string | null }

export default defineCachedEventHandler(
  async (event) => {
    const config = useRuntimeConfig(event)
    const site = ((config.public.siteUrl as string) || 'http://localhost:3000').replace(/\/$/, '')
    const apiBase = (config.public.apiBase as string).replace(/\/$/, '')
    const today = new Date().toISOString().slice(0, 10)
    const modules = await $fetch<{ data: { modules?: Record<string, boolean> } }>(`${apiBase}/settings/public`, { headers: { Accept: 'application/json' } }).then((r) => r.data?.modules ?? {}).catch(() => ({} as Record<string, boolean>))
    const open = (path: string) => { const area = siteModuleOf(path); return !area || modules[area] !== false }

    // the API answers 100 items at a time at most
    const everyPage = async (kind: 'news' | 'events', headers: Record<string, string>) => {
      const all: Item[] = []
      for (let page = 1, last = 1; page <= last; page++) {
        const res = await $fetch<{ data: Item[], meta?: { last_page?: number } }>(`${apiBase}/public/${kind}?per_page=100&page=${page}`, { headers: { Accept: 'application/json', ...headers } })
        all.push(...(res.data ?? []))
        last = res.meta?.last_page ?? 1
      }
      return all
    }

    const dynamic: { path: string; lastmod?: string; en?: boolean }[] = []
    for (const kind of ['news', 'events'] as const) {
      try {
        const items = await everyPage(kind, {})
        // The English URL of an item without an English body shows the Arabic text (and is noindex): list it only
        // when the English body exists.
        const english = await everyPage(kind, { 'Accept-Language': 'en' }).catch(() => [] as Item[])
        const translated = new Set(english.filter((it) => !/[؀-ۿ]/.test((it.body ?? '').slice(0, 400))).map((it) => it.slug))
        for (const it of items) dynamic.push({ path: `/${kind}/${it.slug}`, lastmod: (it.updated_at ?? it.published_at ?? '').slice(0, 10) || undefined, en: translated.has(it.slug) })
      } catch {
        /* API unavailable → static pages only */
      }
    }

    // The directory: every profile a visitor may open (the API leaves out what is for members only), and the categories
    // that hold at least one opportunity.
    const categories = new Set<string>()
    for (const kind of ['startups', 'opportunities'] as const) {
      if (modules[kind] === false) continue
      try {
        for (let page = 1, last = 1; page <= last; page++) {
          const res = await $fetch<{ data: { path: string, updated_at?: string | null }[], meta: { last_page: number } }>(`${apiBase}/directory/${kind}?per_page=48&page=${page}`, { headers: { Accept: 'application/json' } })
          last = res.meta.last_page
          for (const it of res.data) {
            dynamic.push({ path: it.path, lastmod: it.updated_at?.slice(0, 10) })
            if (kind === 'opportunities') categories.add(it.path.split('/').slice(0, 3).join('/'))
          }
        }
      } catch {
        /* API unavailable or the directory is closed to visitors → skip */
      }
    }
    for (const path of categories) dynamic.push({ path, lastmod: today })

    for (const list of LISTS) {
      try {
        const res = await $fetch<{ data: Item[] }>(`${apiBase}/public/${list.api}`, { headers: { Accept: 'application/json' } })
        const items = res.data ?? []
        if (items.length) dynamic.push({ path: list.path, lastmod: items.map((it) => (it.updated_at ?? it.published_at ?? '').slice(0, 10)).sort().pop() || today })
      } catch {
        /* API unavailable → skip */
      }
    }

    const urls: { path: string; lastmod?: string; en?: boolean }[] = [...STATIC.filter(open).map((p) => ({ path: p, lastmod: today })), ...dynamic]
    const entry = (path: string, lastmod?: string, withEnglish = true) => {
      const ar = `${site}${path === '/' ? '' : path}` || site
      const en = `${site}/en${path === '/' ? '' : path}`
      if (!withEnglish) return `<url><loc>${ar}</loc>${lastmod ? `<lastmod>${lastmod}</lastmod>` : ''}</url>`
      return `<url><loc>${ar}</loc>${lastmod ? `<lastmod>${lastmod}</lastmod>` : ''}<xhtml:link rel="alternate" hreflang="ar-SA" href="${ar}"/><xhtml:link rel="alternate" hreflang="en" href="${en}"/><xhtml:link rel="alternate" hreflang="x-default" href="${ar}"/></url>\n<url><loc>${en}</loc>${lastmod ? `<lastmod>${lastmod}</lastmod>` : ''}<xhtml:link rel="alternate" hreflang="ar-SA" href="${ar}"/><xhtml:link rel="alternate" hreflang="en" href="${en}"/></url>`
    }
    const xml = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">\n${urls.map((u) => entry(u.path, u.lastmod, u.en ?? true)).join('\n')}\n</urlset>`
    setHeader(event, 'Content-Type', 'application/xml; charset=utf-8')
    return xml
  },
  // The static build prerenders this once: never reuse a stored copy there (its stale-while-revalidate cache would
  // otherwise publish the previous build's sitemap and miss newly published items).
  { maxAge: 600, name: 'sitemap', shouldBypassCache: () => !!import.meta.prerender },
)
