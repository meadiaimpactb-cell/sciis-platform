/**
 * Side menu of the admin panel: its sections and items as the platform ships them, and the way the council arranged
 * them (admin → «ترتيب القائمة», pages/app/admin/menu.vue): the order of sections and items, the section an item sits
 * in, names, what is hidden, and sections of the council's own. Kept on the CMS page `admin-menu` (meta.menu), which
 * is not a public page; staff get it with their own account (`auth.me.admin_menu`). The dashboard always stays first
 * and is not part of it. Who sees an item is still decided by permissions (layouts/portal.vue).
 */
import { CONTENT_LABEL_KEYS, type ContentTab } from '~/utils/adminContent'

export interface AdminMenuItemDef { key: string; group: string; to: string; tab?: ContentTab | 'all'; label: string; icon: string; perms?: string[] }
export interface AdminMenuSaved {
  groups?: { key: string; title_ar?: string | null; title_en?: string | null }[] | null
  items?: { key: string; group: string; hidden?: boolean | null; label_ar?: string | null; label_en?: string | null }[] | null
}
/** An item where the council put it; an empty name is the platform's own (`label`, a text key). */
export interface AdminMenuItem extends AdminMenuItemDef { hidden: boolean; label_ar: string; label_en: string }
/** A section; `label` (a text key) only on the platform's own sections, the council's sections live by their title. */
export interface AdminMenuGroup { key: string; label?: string; title_ar: string; title_en: string; items: AdminMenuItem[] }

export const ADMIN_MENU_GROUPS: { key: string; label: string }[] = [
  { key: 'content', label: 'portal.navGroups.content' },
  { key: 'operations', label: 'portal.navGroups.operations' },
  { key: 'platform', label: 'portal.navGroups.platform' },
]

/** The content editors that have an item of their own; the others are reached from «كل أقسام المحتوى». */
const CONTENT_TABS: ContentTab[] = ['news', 'sections', 'home', 'portfolio', 'menus', 'buttons', 'join', 'profile', 'frames', 'texts', 'filters']
const manage = ['settings.manage']

export const ADMIN_MENU_ITEMS: AdminMenuItemDef[] = [
  ...CONTENT_TABS.map((k) => ({ key: `content-${k}`, group: 'content', to: '/app/admin/content', tab: k, label: CONTENT_LABEL_KEYS[k], icon: `content-${k}`, perms: manage })),
  { key: 'content-all', group: 'content', to: '/app/admin/content', tab: 'all', label: 'portal.nav.contentAll', icon: 'content', perms: manage },
  { key: 'opportunities', group: 'operations', to: '/app/admin/opportunities', label: 'portal.nav.opportunities', icon: 'opportunities', perms: ['opportunities.view'] },
  { key: 'listings', group: 'operations', to: '/app/admin/listings', label: 'ladm.nav.listings', icon: 'projects', perms: ['teasers.approve'] },
  { key: 'listing-requests', group: 'operations', to: '/app/admin/listing-requests', label: 'ladm.nav.requests', icon: 'access', perms: ['nominations.manage'] },
  { key: 'calls', group: 'operations', to: '/app/admin/calls', label: 'calls.title', icon: 'calls', perms: ['calls.manage'] },
  { key: 'project-meetings', group: 'operations', to: '/app/admin/project-meetings', label: 'projectMeetings.title', icon: 'project-meetings', perms: ['settings.manage', 'calls.manage'] },
  { key: 'memberships', group: 'operations', to: '/app/admin/memberships', label: 'portal.nav.memberships', icon: 'memberships', perms: ['memberships.review'] },
  { key: 'interests', group: 'operations', to: '/app/admin/interests', label: 'portal.nav.interests', icon: 'interests', perms: ['nominations.manage'] },
  { key: 'info-requests', group: 'operations', to: '/app/admin/info-requests', label: 'portal.nav.infoRequests', icon: 'info', perms: ['nominations.manage'] },
  { key: 'meetings', group: 'operations', to: '/app/admin/meetings', label: 'portal.nav.meetings', icon: 'meetings', perms: ['meetings.manage'] },
  { key: 'agreements', group: 'operations', to: '/app/admin/agreements', label: 'agreements.nav', icon: 'agreements', perms: ['agreements.manage', 'agreements.approve'] },
  { key: 'follow-up', group: 'operations', to: '/app/admin/follow-up', label: 'portal.nav.followUp', icon: 'impact', perms: ['impact.verify'] },
  { key: 'messages', group: 'operations', to: '/app/admin/messages', label: 'portal.nav.messages', icon: 'messages', perms: ['opportunities.transition', 'nominations.manage'] },
  { key: 'events', group: 'operations', to: '/app/admin/events', label: 'portal.nav.events', icon: 'events', perms: ['settings.manage', 'meetings.manage'] },
  { key: 'users', group: 'platform', to: '/app/admin/users', label: 'portal.nav.users', icon: 'users', perms: ['users.manage'] },
  { key: 'settings', group: 'platform', to: '/app/admin/settings', label: 'portal.nav.settings', icon: 'settings', perms: manage },
  { key: 'evaluation-criteria', group: 'platform', to: '/app/admin/evaluation-criteria', label: 'portal.nav.criteria', icon: 'criteria', perms: ['settings.manage', 'evaluations.score', 'evaluations.assign'] },
  { key: 'reports', group: 'platform', to: '/app/admin/reports', label: 'portal.nav.reports', icon: 'reports', perms: ['reports.view'] },
  { key: 'audit-logs', group: 'platform', to: '/app/admin/audit-logs', label: 'portal.nav.audit', icon: 'audit', perms: ['audit.view'] },
]

const text = (v: unknown) => (typeof v === 'string' ? v.trim() : '')

/**
 * The menu as it is drawn: the council's sections and items in their order. Whatever the platform gained since the
 * council last saved comes after them (a new item at the end of its own section), and what it no longer has is left out.
 */
export function adminMenu(saved?: AdminMenuSaved | null): AdminMenuGroup[] {
  const groups: AdminMenuGroup[] = []
  const add = (key: string, title_ar = '', title_en = '') => {
    if (groups.some((g) => g.key === key)) return
    const own = ADMIN_MENU_GROUPS.find((g) => g.key === key)
    // a section of the council's own has no name but the one it was given
    if (own || title_ar || title_en) groups.push({ key, label: own?.label, title_ar, title_en, items: [] })
  }
  for (const g of saved?.groups ?? []) if (g && typeof g.key === 'string') add(g.key, text(g.title_ar), text(g.title_en))
  for (const g of ADMIN_MENU_GROUPS) add(g.key)

  const placed = new Set<string>()
  const home = (def: AdminMenuItemDef, group?: string) => groups.find((g) => g.key === group) ?? groups.find((g) => g.key === def.group)!
  for (const s of saved?.items ?? []) {
    const def = s ? ADMIN_MENU_ITEMS.find((d) => d.key === s.key) : undefined
    if (!def || placed.has(def.key)) continue
    placed.add(def.key)
    home(def, s.group).items.push({ ...def, hidden: s.hidden === true, label_ar: text(s.label_ar), label_en: text(s.label_en) })
  }
  for (const def of ADMIN_MENU_ITEMS) if (!placed.has(def.key)) home(def).items.push({ ...def, hidden: false, label_ar: '', label_en: '' })
  return groups
}

/** What is stored for a menu: sections in order, then items in order with the section each sits in. */
export const adminMenuSaved = (groups: Pick<AdminMenuGroup, 'key' | 'title_ar' | 'title_en' | 'items'>[]) => ({
  groups: groups.map((g) => ({ key: g.key, title_ar: text(g.title_ar) || null, title_en: text(g.title_en) || null })),
  items: groups.flatMap((g) => g.items.map((i) => ({ key: i.key, group: g.key, hidden: i.hidden, label_ar: text(i.label_ar) || null, label_en: text(i.label_en) || null }))),
})

type Say = (key: string) => string
/** Name of a section in a language: the council's, else the platform's own. */
export const adminMenuTitle = (g: Pick<AdminMenuGroup, 'label' | 'title_ar' | 'title_en'>, lang: string, t: Say) =>
  (lang === 'en' ? g.title_en : g.title_ar) || (g.label ? t(g.label) : g.title_ar || g.title_en)
/** Name of an item in a language: the council's, else the platform's own. */
export const adminMenuLabel = (i: Pick<AdminMenuItem, 'label' | 'label_ar' | 'label_en'>, lang: string, t: Say) => (lang === 'en' ? i.label_en : i.label_ar) || t(i.label)
