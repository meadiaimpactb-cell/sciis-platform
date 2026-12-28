/**
 * CMS — the site menus: the header links (each may open a menu of child links) and the footer link groups. The admin
 * edits them in admin → content → «القوائم» (NavigationEditor.vue); they are stored on the `navigation` page as
 * meta.nav and read by useSiteNavigation(). Without saved menus, or for any label left empty, the defaults below and
 * their locale texts apply. Mirrors the API rules in CmsContentRequest (meta.nav).
 */
export interface NavLink {
  /** set on the built-in links: names the default label and the active-page rule */
  key?: string | null
  label_ar?: string | null
  label_en?: string | null
  to: string
  visible?: boolean
  /** header only: the links of its drop-down menu (the «opportunities» link opens the category panel instead) */
  children?: NavLink[] | null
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
/** A link and a group as «القوائم» holds them while they are edited: both names filled in, and a number of their own on the screen. */
export interface NavEditLink { uid: number; key: string | null; to: string; label_ar: string; label_en: string; visible: boolean; children: NavEditLink[] }
export interface NavEditGroup { uid: number; key: string | null; title_ar: string; title_en: string; visible: boolean; links: NavEditLink[] }

export const NAV_LIMITS = { header: 8, children: 10, groups: 6, links: 10, label: 80, title: 80, link: 300 } as const
/** An internal path (/about, /auth/register?type=…), an https:// address or a mailto: link — nothing else. */
export const NAV_LINK_RE = /^(\/(?!\/)[^\s<>"]*|https:\/\/[^\s<>"]+|mailto:[^\s<>"]+)$/
export const isExternalLink = (to: string) => /^(https:|mailto:)/.test(to)
/** The header link that opens the panel of opportunity categories with their open counts. */
export const NAV_MEGA_KEY = 'opportunities'

/** Built-in links: locale text of the label and, for header links, the sections they stay highlighted on. */
export const NAV_DEFAULT_LABELS: Record<string, string> = {
  about: 'nav.about',
  investors: 'nav.investors',
  forInvestors: 'nav.forInvestors',
  membership: 'nav.membership',
  opportunities: 'nav.opportunities',
  opportunitiesHub: 'nav.opportunitiesHub',
  forOwners: 'nav.forOwners',
  requestCall: 'nav.requestCall',
  startups: 'nav.startups',
  startupsDir: 'nav.startupsDir',
  portfolio: 'nav.portfolio',
  forStartups: 'nav.forStartups',
  entrepreneurs: 'nav.forEntrepreneurs',
  tools: 'nav.tools',
  media: 'nav.media',
  aboutUs: 'nav.aboutUs',
  impactInvesting: 'nav.impactInvesting',
  faq: 'nav.faq',
  glossary: 'nav.glossary',
  contact: 'nav.contact',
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
  cat_real_estate: 'directory.category.real_estate.title',
  cat_waqf: 'directory.category.waqf.title',
  cat_heritage_tourism: 'directory.category.heritage_tourism.title',
  cat_professional: 'directory.category.professional.title',
  g_about: 'footer.groups.about',
  g_investors: 'footer.groups.investors',
  g_opportunities: 'footer.groups.opportunities',
  g_startups: 'footer.groups.startups',
  g_entrepreneurs: 'footer.groups.entrepreneurs',
  g_media: 'footer.groups.media',
  g_legal: 'footer.legal',
}
export const NAV_ACTIVE: Record<string, RegExp> = {
  about: /\/(about|impact-investing|faq|glossary|contact)(\/|$)/,
  investors: /\/(for-investors|membership|tools\/investor-readiness)(\/|$)/,
  opportunities: /\/(opportunities|for-opportunity-owners|request-call)(\/|$)/,
  startups: /\/(startups|for-startups|for-entrepreneurs|tools\/project-readiness)(\/|$)/,
  tools: /\/(tools|resources|glossary)(\/|$)/,
  portfolio: /^(\/en)?\/portfolio(\/|$)/,
  media: /\/(news|events|stories)(\/|$)/,
}

/** Header highlight: the built-in sections of a default link, else the link's own page and the pages below it. */
export function isNavActive(link: { to: string; key?: string | null; external?: boolean }, path: string, localized: string) {
  if (link.external) return false
  const rule = link.key ? NAV_ACTIVE[link.key] : undefined
  if (rule) return rule.test(path)
  return path === localized || (localized !== '/' && path.startsWith(`${localized}/`))
}

export const OPPORTUNITY_CATEGORY_LINKS: NavLink[] = [
  { key: 'cat_real_estate', to: '/opportunities/real-estate' },
  { key: 'cat_waqf', to: '/opportunities/waqf' },
  { key: 'cat_heritage_tourism', to: '/opportunities/heritage-tourism' },
  { key: 'cat_professional', to: '/opportunities/professional' },
]

/** Seven places in the council's order: about, investors, impact opportunities, startups, our projects, media — then «join». */
export const DEFAULT_HEADER: NavLink[] = [
  { key: 'about', to: '/about' },
  { key: 'investors', to: '/for-investors', children: [{ key: 'forInvestors', to: '/for-investors' }, { key: 'membership', to: '/membership' }, { key: 'investorTool', to: '/tools/investor-readiness' }] },
  { key: 'opportunities', to: '/opportunities', children: [{ key: 'opportunitiesHub', to: '/opportunities' }, ...OPPORTUNITY_CATEGORY_LINKS] },
  { key: 'startups', to: '/startups', children: [{ key: 'startupsDir', to: '/startups' }, { key: 'forStartups', to: '/for-startups' }, { key: 'projectTool', to: '/tools/project-readiness' }] },
  { key: 'portfolio', to: '/portfolio' },
  { key: 'media', to: '/news' },
]

export const DEFAULT_FOOTER: NavGroup[] = [
  { key: 'g_about', links: [{ key: 'aboutUs', to: '/about' }, { key: 'impactInvesting', to: '/impact-investing' }, { key: 'tools', to: '/tools' }, { key: 'glossary', to: '/glossary' }, { key: 'faq', to: '/faq' }, { key: 'contact', to: '/contact' }, { key: 'portfolio', to: '/portfolio' }] },
  { key: 'g_investors', links: [{ key: 'forInvestors', to: '/for-investors' }, { key: 'membership', to: '/membership' }, { key: 'investorTool', to: '/tools/investor-readiness' }] },
  { key: 'g_opportunities', links: [{ key: 'opportunitiesHub', to: '/opportunities' }, ...OPPORTUNITY_CATEGORY_LINKS, { key: 'forOwners', to: '/for-opportunity-owners' }, { key: 'requestCall', to: '/request-call' }] },
  { key: 'g_startups', links: [{ key: 'startupsDir', to: '/startups' }, { key: 'forStartups', to: '/for-startups' }, { key: 'projectTool', to: '/tools/project-readiness' }] },
  // stories and resources show only once published content exists
  { key: 'g_media', links: [{ key: 'news', to: '/news' }, { key: 'stories', to: '/stories' }, { key: 'resources', to: '/resources' }] },
  { key: 'g_legal', links: [{ key: 'privacy', to: '/legal/privacy' }, { key: 'terms', to: '/legal/terms' }, { key: 'disclaimer', to: '/legal/disclaimer' }] },
]

/** Public pages offered as link suggestions in the editor. */
export const NAV_PAGE_SUGGESTIONS = [
  '/', '/about', '/impact-investing', '/for-investors', '/membership', '/opportunities', '/opportunities/real-estate',
  '/opportunities/waqf', '/opportunities/heritage-tourism', '/opportunities/professional', '/for-opportunity-owners', '/request-call',
  '/startups', '/for-startups', '/for-entrepreneurs', '/portfolio', '/tools', '/tools/investor-readiness', '/tools/project-readiness',
  '/glossary', '/faq', '/contact', '/news', '/stories', '/resources', '/auth/login',
  '/auth/register?type=investor_affiliate', '/auth/register?type=investor_partner', '/auth/register?type=startup',
  '/auth/register?type=opportunity_owner', '/legal/privacy', '/legal/terms', '/legal/disclaimer',
] as const
