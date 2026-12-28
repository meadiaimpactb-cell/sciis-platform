/**
 * Admin → «إدارة المحتوى»: the sections of the content page, grouped the way the admin sees them (website, posts,
 * inbox). One list feeds the content hub (pages/app/admin/content.vue), the sidebar's «محتوى الموقع» group
 * (layouts/portal.vue) and the «تعديل هذه الصفحة» button shown to admins on the public site (AdminEditButton.vue).
 * Each section is a `?tab=` of /app/admin/content, so every editor has its own link.
 */
import { PUBLIC_PAGE_SECTIONS, type PageExtra, type PublicPageDef } from '~/utils/pageSections'
import { PAGE_PHOTOS } from '~/utils/sitePhotos'

export type ContentTab = 'sections' | 'home' | 'menus' | 'buttons' | 'join' | 'profile' | 'frames' | 'texts' | 'filters' | 'portfolio' | 'news' | 'stories' | 'partners' | 'resources' | 'faqs' | 'pages' | 'messages'
export type ContentGroupKey = 'site' | 'posts' | 'inbox'

export const CONTENT_GROUPS: { key: ContentGroupKey; tabs: ContentTab[] }[] = [
  { key: 'site', tabs: ['sections', 'home', 'portfolio', 'menus', 'buttons', 'join', 'profile', 'frames', 'texts', 'filters'] },
  { key: 'posts', tabs: ['news', 'stories', 'partners', 'resources', 'faqs', 'pages'] },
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
  buttons: 'admin.content.tabs.buttons',
  join: 'admin.content.tabs.join',
  profile: 'admin.content.tabs.profile',
  frames: 'admin.content.tabs.frames',
  texts: 'admin.content.tabs.texts',
  filters: 'admin.content.tabs.filters',
  portfolio: 'admin.content.tabs.portfolio',
  news: 'admin.content.tabs.news',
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
  buttons: 'M7 8h10a4 4 0 010 8H7a4 4 0 010-8zM9 12h6',
  join: 'M4 5h16v14H4zM4 9h16M7.5 12.5h3v3h-3zM13.5 12.5h3v3h-3z',
  profile: 'M7 3h7l5 5v13H7V3zM14 3v5h5M13 11v6M10.5 14.5L13 17l2.5-2.5',
  frames: 'M4 10V4h6M20 14v6h-6M8 8h8v8H8z',
  texts: 'M5 7V5h14v2M12 5v14M9 19h6',
  filters: 'M4 6h16M7 12h10M10 18h4',
  portfolio: 'M4 8h16v11H4zM9 8V5h6v3M4 13h16M12 12v2',
  news: 'M5 4h12v16H7a2 2 0 01-2-2V4zM17 8h2v10a2 2 0 01-2 2M8 8h6M8 12h6M8 16h4',
  stories: 'M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.3 6.8 19.1l1-5.8-4.3-4.1 5.9-.9z',
  partners: 'M9 12a4 4 0 100-8 4 4 0 000 8zM2 21a7 7 0 0114 0M17 3a4 4 0 010 8M22 21a7 7 0 00-5-6.7',
  resources: 'M4 5a2 2 0 012-2h13v16H6a2 2 0 00-2 2V5zM4 19a2 2 0 012-2h13',
  faqs: 'M9.1 9a3 3 0 015.8 1c0 2-3 3-3 3M12 17h.01M12 21a9 9 0 110-18 9 9 0 010 18z',
  pages: 'M7 3h7l5 5v13H7V3zM14 3v5h5M10 13h6M10 17h6',
  messages: 'M3 6h18v12H3zM3 7l9 6 9-6',
}

/** Pages kept by the editors themselves (menus, texts, page content and photos): not listed under «الصفحات والسياسات». */
export const EDITOR_PAGE_SLUGS = new Set<string>(['navigation', 'site-buttons', 'join-window', 'profile-file', 'photo-frames', 'admin-menu', 'ui-texts', 'events', 'governance', ...PUBLIC_PAGE_SECTIONS.filter((p) => p.sections.length || p.slug in PAGE_PHOTOS).map((p) => p.slug)])

/** Route of a content section (optionally on one public page: page content / page photos). */
export const contentLink = (tab?: ContentTab, page?: string) => ({ path: '/app/admin/content', query: { ...(tab ? { tab } : {}), ...(page && page !== 'home' ? { page } : {}) } })

/** The document a legal page prints, by its page in the editor. */
export const LEGAL_DOCUMENTS: Record<string, string> = { 'legal-terms': 'terms', 'legal-privacy': 'privacy-policy', 'legal-disclaimer': 'disclaimer' }

/** The screen of what a page shows and does not keep itself (utils/pageSections.ts, `also`). */
export const pageExtraLink = (extra: PageExtra) => {
  switch (extra) {
    case 'menus': case 'join': case 'profile': case 'frames': case 'filters': case 'portfolio': case 'news': case 'stories': case 'partners': case 'resources': case 'faqs': return contentLink(extra)
    case 'documents': return contentLink('pages')
    case 'listings': return { path: '/app/admin/listings', query: {} }
    case 'fees': return { path: '/app/admin/settings', query: { sec: 'membership' } }
    case 'figures': return { path: '/app/admin/settings', query: { sec: 'sla' } }
    case 'contacts': return { path: '/app/admin/settings', query: { sec: 'platform' } }
    case 'fields': return { path: '/app/admin/settings', query: { tab: 'taxonomies' } }
    case 'questions': return { path: '/app/admin/calls/guide', query: {} }
  }
}
export const PAGE_EXTRA_ICONS: Record<PageExtra, string> = {
  menus: CONTENT_ICONS.menus, join: CONTENT_ICONS.join, profile: CONTENT_ICONS.profile, frames: CONTENT_ICONS.frames, filters: CONTENT_ICONS.filters, portfolio: CONTENT_ICONS.portfolio, news: CONTENT_ICONS.news, stories: CONTENT_ICONS.stories,
  partners: CONTENT_ICONS.partners, resources: CONTENT_ICONS.resources, faqs: CONTENT_ICONS.faqs, documents: CONTENT_ICONS.pages,
  listings: 'M4 6h6v6H4zM14 6h6v6h-6zM4 16h16', fees: 'M4 7h16v10H4zM12 14.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z', figures: 'M12 7v5l3 2M12 21a9 9 0 100-18 9 9 0 000 18z',
  fields: 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01', questions: CONTENT_ICONS.faqs,
  contacts: 'M6 3h4l2 5-2.5 1.5a11 11 0 005 5L16 12l5 2v4a2 2 0 01-2 2A16 16 0 013 5a2 2 0 012-2',
}
/** The page of «الأزرار» that holds the buttons of a page. */
export const buttonsPageOf = (def: Pick<PublicPageDef, 'slug'>): string => {
  if (def.slug.startsWith('opportunities-')) return 'opportunities'
  return ({ 'startup-profile': 'listing', 'opportunity-profile': 'listing', 'investor-readiness': 'tools', 'project-readiness': 'tools', 'site-frame': 'header' } as Record<string, string>)[def.slug] ?? def.slug
}

/**
 * Where the public page at `path` (any locale) is edited: «تعديل هذه الصفحة» opens the editor of that very page. An
 * article, an event and a company or opportunity open as the item itself (`listing`: the id of the profile on the page,
 * when the person may edit it).
 */
export function contentEditLink(path: string, listing?: string | null) {
  const p = (path.replace(/^\/en(?=\/|$)/, '').replace(/\/+$/, '') || '/')
  const def = PUBLIC_PAGE_SECTIONS.find((d) => d.path === p && !d.perItem && d.area !== 'shared')
  if (def) return contentLink('sections', def.slug)
  const post = /^\/(news|events)\/([^/]+)$/.exec(p)
  if (post) return { path: '/app/admin/content', query: { tab: 'news', item: `${post[1]}/${decodeURIComponent(post[2])}` } }
  const profile = /^\/(startups\/[^/]+|opportunities\/[^/]+\/[^/]+)$/.test(p)
  if (profile) return listing ? { path: `/app/admin/listings/${listing}`, query: { tab: 'edit' } } : contentLink('sections', p.startsWith('/startups') ? 'startup-profile' : 'opportunity-profile')
  return contentLink('sections', 'site-frame')
}
