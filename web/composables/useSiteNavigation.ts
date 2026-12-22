import type { PublicPage } from '~/types/api'
import { DEFAULT_FOOTER, DEFAULT_HEADER, NAV_DEFAULT_LABELS, isExternalLink, type NavGroup, type NavLink, type SiteNav } from '~/utils/siteNavigation'

export interface ResolvedNavLink { to: string; label: string; external: boolean; key: string | null; children: ResolvedNavLink[] }
export interface ResolvedNavGroup { key: string; title: string; links: ResolvedNavLink[] }

/**
 * The site menus as the visitor sees them (CMS `navigation` page → meta.nav, else the defaults in
 * utils/siteNavigation.ts): visible links only, labelled in the current language — an empty label falls back to the
 * other language, then to the built-in text. One request for the header and the footer (shared key).
 */
export async function useSiteNavigation() {
  const api = useApi()
  const { t, locale } = useI18n()
  // Areas the council closed in admin → settings leave the menus (utils/siteModules.ts).
  const { moduleOpen } = usePlatformContact()

  const { data } = await useAsyncData('site-navigation', () =>
    api.get<{ data: PublicPage }>('/public/pages/navigation').then((r) => (r.data?.meta?.nav ?? null) as SiteNav | null).catch(() => null),
  )

  const label = (ar?: string | null, en?: string | null, key?: string | null) => {
    const mine = locale.value === 'en' ? en : ar
    const other = locale.value === 'en' ? ar : en
    const fallback = key && NAV_DEFAULT_LABELS[key] ? t(NAV_DEFAULT_LABELS[key]) : ''
    return (mine?.trim() || (key ? fallback : other?.trim()) || other?.trim() || '').trim()
  }
  const shown = <T extends { visible?: boolean }>(x: T) => x.visible !== false
  const usable = (l: ResolvedNavLink) => !!l.label && !!l.to && moduleOpen(l.to)
  const resolve = (l: NavLink): ResolvedNavLink => ({
    to: l.to, label: label(l.label_ar, l.label_en, l.key), external: isExternalLink(l.to), key: l.key ?? null,
    children: (l.children ?? []).filter(shown).map(resolve).filter(usable),
  })

  const headerSource = computed<NavLink[]>(() => (data.value?.header?.length ? data.value.header : DEFAULT_HEADER))
  const footerSource = computed<NavGroup[]>(() => (data.value?.footer?.length ? data.value.footer : DEFAULT_FOOTER))

  const header = computed(() => headerSource.value.filter(shown).map(resolve).filter(usable))
  const footer = computed<ResolvedNavGroup[]>(() => footerSource.value.filter(shown).map((g, i) => ({
    key: g.key || `group-${i}`,
    title: label(g.title_ar, g.title_en, g.key),
    links: g.links.filter(shown).map(resolve).filter(usable),
  })).filter((g) => g.title && g.links.length))

  return { header, footer }
}
