/**
 * Every button of the public site that the council can switch off (admin → content → «الأزرار», SiteButtonsEditor.vue).
 * One entry a button: the page it stands on, its own text and, where it opens a page of the site, that page. What is
 * switched off is stored as a list of keys on the CMS page `site-buttons` (meta.buttons.hidden), so a new button shows
 * until someone hides it. A component asks `$btn('for-startups.browse')` (plugins/site-buttons.ts); the key is typed,
 * so a button that is not listed here does not pass the type check.
 *
 * Buttons a visitor needs to finish what they started (send a form, next question, clear the filters, close a window)
 * are not listed: hiding one would break the page. Hiding a button does not close the page it opens; whole areas are
 * closed in admin → settings (utils/siteModules.ts) and the menus have their own editor (utils/siteNavigation.ts).
 */
export type SiteButtonPlace = 'top' | 'inside' | 'bottom' | 'card' | 'profile'
export interface SiteButtonDef {
  key: string
  /** locale key of the button's text */
  label: string
  /** the page of the site it opens */
  to?: string
  place: SiteButtonPlace
  /** the text the council wrote for it on the page itself: [CMS page, section key] */
  cms?: readonly [string, string]
  /** locale key of a warning shown once it is hidden */
  warn?: string
}
export interface SiteButtonPageDef {
  key: string
  /** locale key of the page's name */
  title: string
  path?: string
  buttons: readonly SiteButtonDef[]
}

const REG = '/auth/register'
export const SITE_BUTTONS = [
  {
    key: 'header', title: 'admin.content.buttons.pages.header', buttons: [
      { key: 'header.search', label: 'nav.search.open', place: 'top' },
      { key: 'header.language', label: 'admin.content.buttons.names.language', place: 'top' },
      { key: 'header.theme', label: 'admin.content.buttons.names.theme', place: 'top' },
      { key: 'header.login', label: 'nav.login', to: '/auth/login', place: 'top', warn: 'admin.content.buttons.warn.login' },
      { key: 'header.profile', label: 'nav.profileFile', place: 'top' },
      { key: 'header.submit', label: 'nav.submitOpportunity', to: `${REG}?type=opportunity_owner`, place: 'top' },
      { key: 'header.join', label: 'nav.joinCouncil', to: '/membership', place: 'top' },
      { key: 'header.menu_owner', label: 'admin.content.buttons.names.menuOwner', to: `${REG}?type=opportunity_owner`, place: 'inside' },
      { key: 'header.menu_call', label: 'nav.requestCall', to: '/request-call', place: 'inside' },
    ],
  },
  {
    key: 'home', title: 'nav.home', path: '/', buttons: [
      { key: 'home.hero_opportunities', label: 'landing.hero.aCta', cms: ['home', 'investors_cta'], to: '/opportunities', place: 'top' },
      { key: 'home.hero_projects', label: 'landing.hero.bCta', cms: ['home', 'projects_cta'], to: '/for-entrepreneurs', place: 'top' },
      { key: 'home.investor_join', label: 'landing.paths.investor.cta', cms: ['home', 'path_investor_cta'], to: '/membership', place: 'inside' },
      { key: 'home.investor_tool', label: 'landing.paths.investor.tool', cms: ['home', 'path_investor_tool'], to: '/tools/investor-readiness', place: 'inside' },
      { key: 'home.project_start', label: 'landing.paths.project.cta', cms: ['home', 'path_project_cta'], to: '/for-entrepreneurs', place: 'inside' },
      { key: 'home.project_tool', label: 'landing.paths.project.tool', cms: ['home', 'path_project_tool'], to: '/tools/project-readiness', place: 'inside' },
      { key: 'home.glossary', label: 'landing.learn.cta', cms: ['home', 'learn_cta'], to: '/glossary', place: 'inside' },
      { key: 'home.all_opportunities', label: 'homeDir.allOpportunities', to: '/opportunities', place: 'inside' },
      { key: 'home.all_startups', label: 'homeDir.allStartups', to: '/startups', place: 'inside' },
      { key: 'home.all_projects', label: 'landing.showcase.all', cms: ['home', 'showcase_cta'], to: '/portfolio', place: 'inside' },
      { key: 'home.visit_project', label: 'portfolio.visit', place: 'card' },
      { key: 'home.all_news', label: 'landing.news.all', to: '/news', place: 'inside' },
      { key: 'home.join', label: 'landing.cta.join', place: 'bottom' },
      { key: 'home.login', label: 'landing.cta.login', to: '/auth/login', place: 'bottom' },
      { key: 'home.compare_seats', label: 'tiers.compare', to: '/membership', place: 'bottom' },
    ],
  },
  {
    key: 'about', title: 'nav.about', path: '/about', buttons: [
      { key: 'about.join', label: 'landing.cta.join', place: 'bottom' },
      { key: 'about.membership', label: 'nav.membership', to: '/membership', place: 'bottom' },
    ],
  },
  {
    key: 'impact-investing', title: 'nav.impactInvesting', path: '/impact-investing', buttons: [
      { key: 'impact-investing.glossary', label: 'glossary.kicker', to: '/glossary', place: 'top' },
      { key: 'impact-investing.join', label: 'landing.cta.join', place: 'bottom' },
      { key: 'impact-investing.opportunities', label: 'landing.hero.aCta', to: '/opportunities', place: 'bottom' },
    ],
  },
  {
    key: 'for-investors', title: 'nav.forInvestors', path: '/for-investors', buttons: [
      { key: 'for-investors.join', label: 'forInvestors.cta', to: '/membership', place: 'top' },
      { key: 'for-investors.compare_seats', label: 'tiers.compare', to: '/membership', place: 'inside' },
      { key: 'for-investors.tool', label: 'tools.start', to: '/tools/investor-readiness', place: 'inside' },
      { key: 'for-investors.join_bottom', label: 'forInvestors.cta', to: '/membership', place: 'bottom' },
    ],
  },
  {
    key: 'membership', title: 'nav.membership', path: '/membership', buttons: [
      { key: 'membership.partner', label: 'membership.partner.cta', to: `${REG}?type=investor_partner`, place: 'card' },
      { key: 'membership.affiliate', label: 'membership.affiliate.cta', to: `${REG}?type=investor_affiliate`, place: 'card' },
      { key: 'membership.refer', label: 'membership.referCta', to: '/contact', place: 'inside' },
      { key: 'membership.start', label: 'membership.start', to: `${REG}?type=investor_affiliate`, place: 'inside' },
      { key: 'membership.test', label: 'membership.test', to: '/tools/investor-readiness', place: 'inside' },
    ],
  },
  {
    key: 'opportunities', title: 'nav.opportunitiesHub', path: '/opportunities', buttons: [
      { key: 'opportunities.owner', label: 'directory.opportunities.cta', to: '/for-opportunity-owners', place: 'bottom' },
      { key: 'opportunities.call', label: 'nav.requestCall', to: '/request-call', place: 'bottom' },
    ],
  },
  {
    key: 'startups', title: 'nav.startupsDir', path: '/startups', buttons: [
      { key: 'startups.register', label: 'directory.startups.cta', to: '/for-startups', place: 'bottom' },
    ],
  },
  {
    key: 'listing', title: 'admin.content.buttons.pages.listing', buttons: [
      { key: 'listing.open', label: 'directory.openProfile', place: 'card' },
      { key: 'listing.save', label: 'directory.bookmark.save', place: 'card' },
      { key: 'listing.follow', label: 'directory.bookmark.follow', place: 'card' },
      { key: 'listing.share', label: 'directory.share', place: 'profile' },
      { key: 'listing.deck', label: 'admin.content.buttons.names.deck', place: 'profile' },
      { key: 'listing.pitch', label: 'admin.content.buttons.names.pitch', place: 'profile' },
      { key: 'listing.interest', label: 'request.dialog.title.interest', place: 'profile' },
      { key: 'listing.join', label: 'directory.locked.cta.members', to: '/membership', place: 'profile' },
      { key: 'listing.filters_join', label: 'directory.filter.moneyCta', to: '/membership', place: 'top' },
      { key: 'listing.subscribe', label: 'admin.content.buttons.names.subscribe', place: 'inside' },
    ],
  },
  {
    key: 'for-opportunity-owners', title: 'nav.forOwners', path: '/for-opportunity-owners', buttons: [
      { key: 'for-opportunity-owners.register', label: 'intro.owner.cta', to: `${REG}?type=opportunity_owner`, place: 'top' },
      { key: 'for-opportunity-owners.browse', label: 'intro.owner.browse', to: '/opportunities', place: 'top' },
      { key: 'for-opportunity-owners.call', label: 'nav.requestCall', to: '/request-call', place: 'inside' },
      { key: 'for-opportunity-owners.tool', label: 'tools.start', to: '/tools/project-readiness', place: 'inside' },
      { key: 'for-opportunity-owners.register_bottom', label: 'intro.owner.cta', to: `${REG}?type=opportunity_owner`, place: 'bottom' },
    ],
  },
  {
    key: 'for-startups', title: 'nav.forStartups', path: '/for-startups', buttons: [
      { key: 'for-startups.register', label: 'intro.startup.cta', to: `${REG}?type=startup`, place: 'top' },
      { key: 'for-startups.browse', label: 'intro.startup.browse', to: '/startups', place: 'top' },
      { key: 'for-startups.tool', label: 'tools.start', to: '/tools/project-readiness', place: 'inside' },
      { key: 'for-startups.register_bottom', label: 'intro.startup.cta', to: `${REG}?type=startup`, place: 'bottom' },
    ],
  },
  {
    key: 'for-entrepreneurs', title: 'nav.forEntrepreneurs', path: '/for-entrepreneurs', buttons: [
      { key: 'for-entrepreneurs.startup', label: 'intro.chooser.startup.cta', to: '/for-startups', place: 'card' },
      { key: 'for-entrepreneurs.owner', label: 'intro.chooser.owner.cta', to: '/for-opportunity-owners', place: 'card' },
      { key: 'for-entrepreneurs.tool', label: 'tools.start', to: '/tools/project-readiness', place: 'inside' },
      { key: 'for-entrepreneurs.join', label: 'landing.cta.join', place: 'bottom' },
    ],
  },
  {
    key: 'portfolio', title: 'nav.portfolio', path: '/portfolio', buttons: [
      { key: 'portfolio.visit', label: 'portfolio.visit', place: 'card' },
      { key: 'portfolio.meeting', label: 'portfolio.meet.button', place: 'card' },
      { key: 'portfolio.join', label: 'landing.cta.join', place: 'bottom' },
    ],
  },
  {
    key: 'news', title: 'nav.media', path: '/news', buttons: [
      { key: 'news.read', label: 'common.readMore', place: 'card' },
      { key: 'news.join', label: 'landing.cta.join', place: 'bottom' },
      { key: 'news.back', label: 'news.backToList', to: '/news', place: 'inside' },
      { key: 'news.register', label: 'events.register', place: 'inside' },
      { key: 'news.calendar', label: 'admin.content.buttons.names.calendar', place: 'inside' },
    ],
  },
  {
    key: 'stories', title: 'nav.stories', path: '/stories', buttons: [
      { key: 'stories.read', label: 'common.readMore', place: 'card' },
      { key: 'stories.tools', label: 'tools.start', place: 'inside' },
      { key: 'stories.join', label: 'landing.cta.join', place: 'bottom' },
    ],
  },
  {
    key: 'tools', title: 'nav.tools', path: '/tools', buttons: [
      { key: 'tools.investor', label: 'tools.investor.title', to: '/tools/investor-readiness', place: 'card' },
      { key: 'tools.project', label: 'tools.project.title', to: '/tools/project-readiness', place: 'card' },
      { key: 'tools.resources', label: 'common.viewAll', to: '/resources', place: 'inside' },
      { key: 'tools.join', label: 'landing.cta.join', place: 'bottom' },
      { key: 'tools.result_apply', label: 'admin.content.buttons.names.resultApply', place: 'inside' },
      { key: 'tools.result_learn', label: 'admin.content.buttons.names.resultLearn', place: 'inside' },
      { key: 'tools.share', label: 'tools.share.button', place: 'inside' },
      { key: 'tools.other', label: 'tools.otherTool', place: 'bottom' },
      { key: 'tools.all', label: 'tools.allTools', to: '/tools', place: 'bottom' },
    ],
  },
  {
    key: 'resources', title: 'nav.resources', path: '/resources', buttons: [
      { key: 'resources.open', label: 'resources.open', place: 'card' },
      { key: 'resources.tools', label: 'tools.title', to: '/tools', place: 'inside' },
      { key: 'resources.join', label: 'landing.cta.join', place: 'bottom' },
    ],
  },
  {
    key: 'faq', title: 'nav.faq', path: '/faq', buttons: [
      { key: 'faq.glossary', label: 'glossary.kicker', to: '/glossary', place: 'top' },
      { key: 'faq.contact', label: 'faq.contactUs', to: '/contact', place: 'bottom' },
    ],
  },
  {
    key: 'glossary', title: 'nav.glossary', path: '/glossary', buttons: [
      { key: 'glossary.contact', label: 'glossary.contact', to: '/contact', place: 'bottom' },
    ],
  },
  {
    key: 'request-call', title: 'nav.requestCall', path: '/request-call', buttons: [
      { key: 'request-call.register', label: 'requestCall.done.registerCta', to: `${REG}?type=opportunity_owner`, place: 'inside' },
      { key: 'request-call.prepare', label: 'requestCall.done.prepare', to: '/for-opportunity-owners', place: 'inside' },
    ],
  },
  {
    key: 'join', title: 'admin.content.buttons.pages.join', buttons: [
      { key: 'join.investor', label: 'join.investor.title', to: '/membership', place: 'card' },
      { key: 'join.investor_more', label: 'join.investor.alt', to: `${REG}?type=investor_affiliate`, place: 'card' },
      { key: 'join.startup', label: 'join.startup.title', to: `${REG}?type=startup`, place: 'card' },
      { key: 'join.startup_more', label: 'join.startup.alt', to: '/for-startups', place: 'card' },
      { key: 'join.owner', label: 'join.owner.title', to: `${REG}?type=opportunity_owner`, place: 'card' },
      { key: 'join.owner_more', label: 'join.owner.alt', to: '/for-opportunity-owners', place: 'card' },
      { key: 'join.tools', label: 'join.tryTools', to: '/tools', place: 'bottom' },
      { key: 'join.call', label: 'join.call', to: '/request-call', place: 'bottom' },
      { key: 'join.login', label: 'join.login', to: '/auth/login', place: 'bottom' },
    ],
  },
  {
    key: 'register', title: 'admin.content.buttons.pages.register', path: REG, buttons: [
      { key: 'register.investor_partner', label: 'auth.quick.cards.investor_partner.title', to: `${REG}?type=investor_partner`, place: 'card' },
      { key: 'register.investor_affiliate', label: 'auth.quick.cards.investor_affiliate.title', to: `${REG}?type=investor_affiliate`, place: 'card' },
      { key: 'register.startup', label: 'auth.quick.cards.startup.title', to: `${REG}?type=startup`, place: 'card' },
      { key: 'register.opportunity_owner', label: 'auth.quick.cards.opportunity_owner.title', to: `${REG}?type=opportunity_owner`, place: 'card' },
      { key: 'register.compare', label: 'auth.quick.compare', to: '/membership', place: 'bottom' },
      { key: 'register.from_login', label: 'admin.content.buttons.names.registerFromLogin', to: REG, place: 'bottom' },
    ],
  },
  {
    key: 'footer', title: 'admin.content.buttons.pages.footer', buttons: [
      { key: 'footer.contact', label: 'landing.footer.contact', to: '/contact', place: 'bottom' },
      { key: 'footer.calendar', label: 'admin.content.buttons.names.hijri', place: 'bottom' },
      { key: 'footer.language', label: 'admin.content.buttons.names.language', place: 'bottom' },
      { key: 'footer.theme', label: 'admin.content.buttons.names.theme', place: 'bottom' },
      { key: 'footer.top', label: 'landing.footer.top', place: 'bottom' },
    ],
  },
] as const satisfies readonly SiteButtonPageDef[]

export type SiteButtonKey = (typeof SITE_BUTTONS)[number]['buttons'][number]['key']
export const SITE_BUTTON_PAGES: readonly SiteButtonPageDef[] = SITE_BUTTONS
export const ALL_SITE_BUTTONS: SiteButtonDef[] = SITE_BUTTON_PAGES.flatMap((p) => [...p.buttons])

/** Names of the pages the buttons open (locale keys), in the order the editor offers them. */
export const SITE_BUTTON_TARGETS: Record<string, string> = {
  '/opportunities': 'nav.opportunitiesHub', '/startups': 'nav.startupsDir', '/membership': 'nav.membership', '/portfolio': 'nav.portfolio', '/news': 'nav.media',
  '/for-startups': 'nav.forStartups', '/for-opportunity-owners': 'nav.forOwners', '/for-entrepreneurs': 'nav.forEntrepreneurs',
  '/request-call': 'nav.requestCall', '/contact': 'nav.contact', '/glossary': 'nav.glossary', '/resources': 'nav.resources',
  '/tools': 'nav.tools', '/tools/investor-readiness': 'tools.investor.title', '/tools/project-readiness': 'tools.project.title',
  '/auth/login': 'nav.login', '/auth/register': 'admin.content.buttons.pages.register',
}
/** The page an address opens, without what follows it (`/auth/register?type=startup` → `/auth/register`). */
export const buttonTarget = (to: string | null | undefined) => (to ?? '').split(/[?#]/)[0]!.replace(/(.)\/+$/, '$1')
/** The listed buttons that open the same page as this address. */
export const buttonsTo = (to: string) => ALL_SITE_BUTTONS.filter((b) => !!b.to && buttonTarget(b.to) === buttonTarget(to) && (!to.includes('?') || b.to === to))
