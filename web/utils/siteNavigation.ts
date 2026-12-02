/**
 * CMS — the site menus: the header links and the footer link groups. The admin edits them in admin → content →
 * «القوائم» (NavigationEditor.vue); they are stored on the `navigation` page as meta.nav and read by
 * useSiteNavigation(). Without saved menus, or for any label left empty, the defaults below and their locale texts
 * apply. Mirrors the API rules in CmsContentRequest (meta.nav).
 */
export interface NavLink {
  /** set on the built-in links: names the default label and the active-page rule */
  key?: string | null
  label_ar?: string | null
  label_en?: string | null
  to: string
  visible?: boolean
}
export interface NavGroup {
  key?: string | null
  title_ar?: string | null
  title_en?: string | null
  visible?: boolean
  links: NavLink[]
}
export interface SiteNav {
  header?: NavLink[]
  footer?: NavGroup[]
}

export const NAV_LIMITS = { header: 8, groups: 6, links: 10, label: 80, title: 80, link: 300 } as const
/** An internal path (/about, /auth/register?type=…), an https:// address or a mailto: link — nothing else. */
export const NAV_LINK_RE = /^(\/(?!\/)[^\s<>"]*|https:\/\/[^\s<>"]+|mailto:[^\s<>"]+)$/
export const isExternalLink = (to: string) => /^(https:|mailto:)/.test(to)

/** Built-in links: locale text of the label and, for header links, the sections they stay highlighted on. */
export const NAV_DEFAULT_LABELS: Record<string, string> = {
  about: 'nav.about',
  investors: 'nav.forInvestors',
  entrepreneurs: 'nav.forEntrepreneurs',
  tools: 'nav.tools',
  media: 'nav.media',
  aboutUs: 'nav.aboutUs',
  impactInvesting: 'nav.impactInvesting',
  faq: 'nav.faq',
  glossary: 'nav.glossary',
  investorTool: 'tools.investor.title',
  joinInvestor: 'nav.joinInvestor',
  projectTool: 'tools.project.title',
  submitProject: 'nav.submitProject',
  news: 'nav.news',
  events: 'nav.events',
  stories: 'nav.stories',
  resources: 'nav.resources',
  privacy: 'footer.privacy',
  terms: 'footer.terms',
  disclaimer: 'footer.disclaimer',
  g_about: 'footer.groups.about',
  g_investors: 'footer.groups.investors',
  g_entrepreneurs: 'footer.groups.entrepreneurs',
  g_media: 'footer.groups.media',
  g_legal: 'footer.legal',
}
export const NAV_ACTIVE: Record<string, RegExp> = {
  about: /\/(about|impact-investing|faq)(\/|$)/,
  tools: /\/(tools|resources|glossary)(\/|$)/,
  media: /\/(news|events|stories)(\/|$)/,
}

/** Header highlight: the built-in sections of a default link, else the link's own page and the pages below it. */
export function isNavActive(link: { to: string; key?: string | null; external?: boolean }, path: string, localized: string) {
  if (link.external) return false
  const rule = link.key ? NAV_ACTIVE[link.key] : undefined
  if (rule) return rule.test(path)
  return path === localized || (localized !== '/' && path.startsWith(`${localized}/`))
}

export const DEFAULT_HEADER: NavLink[] = [
  { key: 'about', to: '/about' },
  { key: 'investors', to: '/for-investors' },
  { key: 'entrepreneurs', to: '/for-entrepreneurs' },
  { key: 'tools', to: '/tools' },
  { key: 'media', to: '/news' },
]

export const DEFAULT_FOOTER: NavGroup[] = [
  { key: 'g_about', links: [{ key: 'aboutUs', to: '/about' }, { key: 'impactInvesting', to: '/impact-investing' }, { key: 'faq', to: '/faq' }, { key: 'glossary', to: '/glossary' }] },
  { key: 'g_investors', links: [{ key: 'investors', to: '/for-investors' }, { key: 'investorTool', to: '/tools/investor-readiness' }, { key: 'joinInvestor', to: '/auth/register?type=investor_individual' }] },
  { key: 'g_entrepreneurs', links: [{ key: 'entrepreneurs', to: '/for-entrepreneurs' }, { key: 'projectTool', to: '/tools/project-readiness' }, { key: 'submitProject', to: '/auth/register?type=entrepreneur_entity' }] },
  // stories and resources show only once published content exists
  { key: 'g_media', links: [{ key: 'news', to: '/news' }, { key: 'events', to: '/events' }, { key: 'stories', to: '/stories' }, { key: 'resources', to: '/resources' }] },
  { key: 'g_legal', links: [{ key: 'privacy', to: '/legal/privacy' }, { key: 'terms', to: '/legal/terms' }, { key: 'disclaimer', to: '/legal/disclaimer' }] },
]

/** Public pages offered as link suggestions in the editor. */
export const NAV_PAGE_SUGGESTIONS = [
  '/', '/about', '/impact-investing', '/for-investors', '/for-entrepreneurs', '/tools', '/tools/investor-readiness',
  '/tools/project-readiness', '/glossary', '/faq', '/contact', '/news', '/events', '/stories', '/resources',
  '/auth/login', '/auth/register?type=investor_individual', '/auth/register?type=entrepreneur_entity',
  '/legal/privacy', '/legal/terms', '/legal/disclaimer',
] as const
