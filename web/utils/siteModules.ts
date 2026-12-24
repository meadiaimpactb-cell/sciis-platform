/**
 * The areas of the public site the council switches on and off in admin → settings → «أقسام الموقع»
 * (`modules.opportunities`, `modules.startups`, `modules.membership`, `modules.portfolio`). A closed area leaves the menus, its pages
 * answer «الصفحة غير موجودة», and links to it are not shown. Sign-up and the workspaces of the accounts stay open:
 * the switch hides what visitors browse, it does not stop anyone from applying.
 */
export type SiteModule = 'opportunities' | 'startups' | 'membership' | 'portfolio'
export const SITE_MODULES: SiteModule[] = ['opportunities', 'startups', 'membership', 'portfolio']

/** Where each area lives: the directory with its categories and profiles, the membership page, or «مشاريعنا». */
export const SITE_MODULE_PREFIXES: Record<SiteModule, string> = {
  opportunities: '/opportunities',
  startups: '/startups',
  membership: '/membership',
  portfolio: '/portfolio',
}

/** The area a site address belongs to, if any. Query, hash and the `/en` prefix do not matter. */
export function siteModuleOf(to: string | null | undefined): SiteModule | null {
  if (!to || !to.startsWith('/')) return null
  const path = (to.split(/[?#]/)[0] ?? '').replace(/^\/en(?=\/|$)/, '') || '/'
  return SITE_MODULES.find((m) => path === SITE_MODULE_PREFIXES[m] || path.startsWith(`${SITE_MODULE_PREFIXES[m]}/`)) ?? null
}

/**
 * The style rule that takes links into closed areas off the page. The menus and the main buttons already leave them
 * out (useSiteNavigation, usePlatformContact); this covers a link written inside an article or a text of the CMS.
 */
export function closedAreasRule(closed: SiteModule[]): string {
  const selectors = closed.flatMap((m) => ['', '/en'].flatMap((l) => {
    const p = `${l}${SITE_MODULE_PREFIXES[m]}`
    return [`a[href="${p}"]`, `a[href^="${p}/"]`, `a[href^="${p}?"]`, `a[href^="${p}#"]`]
  }))
  return selectors.length ? `${selectors.join(',')}{display:none!important}` : ''
}
