/**
 * Admin → «إدارة المحتوى»: the sections of the content page, grouped the way the admin sees them (website, posts,
 * inbox). One list feeds the content hub (pages/app/admin/content.vue), the sidebar's «محتوى الموقع» group
 * (layouts/portal.vue) and the «تعديل هذه الصفحة» button shown to admins on the public site (AdminEditButton.vue).
 * Each section is a `?tab=` of /app/admin/content, so every editor has its own link.
 */
import { PUBLIC_PAGE_SECTIONS } from '~/utils/pageSections'

export type ContentTab = 'sections' | 'home' | 'menus' | 'texts' | 'filters' | 'portfolio' | 'news' | 'events' | 'stories' | 'partners' | 'resources' | 'faqs' | 'pages' | 'messages'
export type ContentGroupKey = 'site' | 'posts' | 'inbox'

export const CONTENT_GROUPS: { key: ContentGroupKey; tabs: ContentTab[] }[] = [
  { key: 'site', tabs: ['sections', 'home', 'portfolio', 'menus', 'texts', 'filters'] },
  { key: 'posts', tabs: ['news', 'events', 'stories', 'partners', 'resources', 'faqs', 'pages'] },
  { key: 'inbox', tabs: ['messages'] },
]
export const CONTENT_TABS: ContentTab[] = CONTENT_GROUPS.flatMap((g) => g.tabs)
export const isContentTab = (v: unknown): v is ContentTab => typeof v === 'string' && (CONTENT_TABS as string[]).includes(v)
export const contentGroupOf = (tab: ContentTab) => CONTENT_GROUPS.find((g) => g.tabs.includes(tab)) ?? CONTENT_GROUPS[0]

/** i18n key of each section's name. */
export const CONTENT_LABEL_KEYS: Record<ContentTab, string> = {
  sections: 'admin.content.tabs.publicPages',
  home: 'admin.content.tabs.home',
  menus: 'admin.content.tabs.menus',
  texts: 'admin.content.tabs.texts',
  filters: 'admin.content.tabs.filters',
  portfolio: 'admin.content.tabs.portfolio',
  news: 'admin.content.tabs.news',
  events: 'admin.content.tabs.events',
  stories: 'admin.content.tabs.stories',
  partners: 'admin.content.tabs.partners',
  resources: 'admin.content.tabs.resources',
  faqs: 'admin.content.tabs.faqs',
  pages: 'admin.content.tabs.pages',
  messages: 'admin.content.contactMessages',
}

/** Icons (24×24 stroke paths) of the sections. */
export const CONTENT_ICONS: Record<ContentTab, string> = {
  sections: 'M6 3h9l5 5v13H6zM15 3v5h5M9 12h8M9 16h6',
  home: 'M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5M15.5 9.5h.01',
  menus: 'M4 6h16M4 12h16M4 18h10',
  texts: 'M5 7V5h14v2M12 5v14M9 19h6',
  filters: 'M4 6h16M7 12h10M10 18h4',
  portfolio: 'M4 8h16v11H4zM9 8V5h6v3M4 13h16M12 12v2',
  news: 'M5 4h12v16H7a2 2 0 01-2-2V4zM17 8h2v10a2 2 0 01-2 2M8 8h6M8 12h6M8 16h4',
  events: 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4M9 14h2v2H9z',
  stories: 'M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.3 6.8 19.1l1-5.8-4.3-4.1 5.9-.9z',
  partners: 'M9 12a4 4 0 100-8 4 4 0 000 8zM2 21a7 7 0 0114 0M17 3a4 4 0 010 8M22 21a7 7 0 00-5-6.7',
  resources: 'M4 5a2 2 0 012-2h13v16H6a2 2 0 00-2 2V5zM4 19a2 2 0 012-2h13',
  faqs: 'M9.1 9a3 3 0 015.8 1c0 2-3 3-3 3M12 17h.01M12 21a9 9 0 110-18 9 9 0 010 18z',
  pages: 'M7 3h7l5 5v13H7V3zM14 3v5h5M10 13h6M10 17h6',
  messages: 'M3 6h18v12H3zM3 7l9 6 9-6',
}

/** Pages kept by the editors themselves (menus, texts, page content and photos): not listed under «الصفحات والسياسات». */
export const EDITOR_PAGE_SLUGS = new Set<string>(['navigation', 'ui-texts', ...PUBLIC_PAGE_SECTIONS.map((p) => p.slug)])

/** Route of a content section (optionally on one public page: page content / page photos). */
export const contentLink = (tab?: ContentTab, page?: string) => ({ path: '/app/admin/content', query: { ...(tab ? { tab } : {}), ...(page && page !== 'home' ? { page } : {}) } })

/** Where the public page at `path` (any locale) is edited — used by the admin's «تعديل هذه الصفحة» button. */
export function contentEditLink(path: string) {
  const p = (path.replace(/^\/en(?=\/|$)/, '').replace(/\/+$/, '') || '/')
  if (p === '/portfolio') return contentLink('portfolio') // its projects first; the editor links to the page's title and lead
  const def = PUBLIC_PAGE_SECTIONS.find((d) => d.path === p)
  if (def) return contentLink('sections', def.slug)
  if (p.startsWith('/news/')) return contentLink('news')
  if (p.startsWith('/events/')) return contentLink('events')
  if (p.startsWith('/stories/')) return contentLink('stories')
  if (p.startsWith('/legal/')) return contentLink('pages')
  if (/^\/(opportunities|startups)(\/|$)/.test(p)) return contentLink('filters')
  if (p.startsWith('/tools/')) return contentLink('texts')
  return contentLink()
}
