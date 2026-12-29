/**
 * CMS-driven marketing copy for a public page (`GET /public/pages/{slug}` → meta.sections), with the i18n
 * locale texts as the fallback whenever a section is missing or empty (mock mode, API down, new keys).
 * A section the council emptied in the page editor (`off`) is no fallback case: it gives '' or an empty list, and the
 * page shows nothing there (the empty tag is taken out of the layout by theme-site.css).
 *
 *   const { text, list, items } = await usePageContent('about')
 *   text('lead', 'about.lead') · list('goals', 'about.goalsList') · items<{ title: string; text: string }>('why', 'forInvestors.why')
 *   photo — the page photo from the CMS (or null)
 */
import type { ContentImage, PublicPage } from '~/types/api'
import { sectionOff, type PageSections, type SectionItem, type SectionValue } from '~/utils/pageSections'

const isFilled = (v: unknown) => typeof v === 'string' ? v.trim() !== '' : Array.isArray(v) ? v.length > 0 : v != null

export async function usePageContent(slug: string) {
  const nuxtApp = useNuxtApp()
  const api = useApi()
  const { t, tm, rt, locale } = useI18n()

  const { data: page } = await useAsyncData(`page-content-${slug}-${locale.value}`, () =>
    api.get<{ data: PublicPage }>(`/public/pages/${slug}`).then((r): Partial<PublicPage> => r.data ?? {}).catch((): Partial<PublicPage> => ({})),
  )

  // Static build, first page of the visit: the payload is as old as the build. The photo of today is already on the page
  // (build/siteState.ts); starting from the same one keeps the old one from coming back while the app wakes up.
  if (import.meta.client && nuxtApp.isHydrating) {
    const today = (window as Window & { __SITE_STATE?: { photos?: Record<string, ContentImage | null> } }).__SITE_STATE?.photos?.[slug]
    const built = page.value?.meta?.hero_images ?? []
    if (today !== undefined && built[0]?.url !== today?.url) page.value = { ...page.value, meta: { ...page.value?.meta, hero_images: today ? [today, ...built.slice(1)] : [] } }
  }

  const sections = computed<PageSections>(() => {
    const s = page.value?.meta?.sections
    return s && typeof s === 'object' && !Array.isArray(s) ? (s as PageSections) : {}
  })

  /** The council emptied this text in the language being read. */
  const off = (key: string) => sectionOff(sections.value, key, locale.value === 'en' ? 'en' : 'ar')

  /** CMS value for the current locale (null when missing or empty). */
  const cms = (key: string): SectionValue | undefined => {
    const entry = sections.value[key]
    if (!entry) return undefined
    const v = entry[locale.value === 'en' ? 'en' : 'ar']
    if (!isFilled(v)) return undefined
    // figures from the settings inside the copy: «خلال [[workdays:sla_review]]» (utils/settingTokens.ts)
    if (Array.isArray(v)) return v.map((x) => (x && typeof x === 'object' ? Object.fromEntries(Object.entries(x).map(([k, f]) => [k, nuxtApp.$figures(f)])) : nuxtApp.$figures(x))) as SectionValue
    return nuxtApp.$figures(v)
  }

  /** i18n raw messages as a list (objects keyed 1..n — e.g. `home.how` — become arrays). */
  const raw = (i18nKey: string): unknown[] => {
    const m = tm(i18nKey) as unknown
    if (Array.isArray(m)) return m
    return m && typeof m === 'object' ? Object.values(m as Record<string, unknown>) : []
  }
  // rt() resolves compiled messages; plain primitives (booleans, numbers) pass through untouched.
  const resolve = (v: unknown): unknown => (typeof v === 'boolean' || typeof v === 'number' || v == null ? v : rt(v as Parameters<typeof rt>[0]))

  const text = (key: string, i18nKey: string): string => {
    if (off(key)) return ''
    const v = cms(key)
    return typeof v === 'string' ? v : t(i18nKey)
  }

  const list = (key: string, i18nKey: string): string[] => {
    if (off(key)) return []
    const v = cms(key)
    if (Array.isArray(v)) {
      const strings = v.filter((x): x is string => typeof x === 'string' && x.trim() !== '')
      if (strings.length) return strings
    }
    return raw(i18nKey).map((x) => String(resolve(x) ?? ''))
  }

  const items = <T extends object = SectionItem>(key: string, i18nKey: string): T[] => {
    if (off(key)) return []
    const v = cms(key)
    if (Array.isArray(v)) {
      const objects = v.filter((x): x is SectionItem => !!x && typeof x === 'object' && !Array.isArray(x))
      if (objects.length) return objects as unknown as T[]
    }
    return raw(i18nKey).map((x) => {
      const obj = (x && typeof x === 'object' ? x : {}) as Record<string, unknown>
      return Object.fromEntries(Object.entries(obj).map(([k, fv]) => [k, resolve(fv)])) as T
    })
  }

  /** BRD-03 — the page photo uploaded in admin → content (meta.hero_images[0]); null → the page's default photo. */
  const photo = computed<ContentImage | null>(() => {
    const first = page.value?.meta?.hero_images?.[0]
    return first?.url ? first : null
  })

  return { page, sections, text, list, items, photo }
}
