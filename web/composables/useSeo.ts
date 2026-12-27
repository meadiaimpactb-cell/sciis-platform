/**
 * Page-level SEO: title, description, canonical, Open Graph / Twitter cards and optional JSON-LD.
 * hreflang/alternate links come from `useLocaleHead` in app.vue (which also appends the brand to <title> via its
 * titleTemplate); this composable adds the per-page part.
 */
export interface SeoOptions {
  title: string
  description?: string
  /** Absolute or site-relative image URL (defaults to the 1200×630 brand share image). */
  image?: string
  imageAlt?: string
  type?: 'website' | 'article'
  noindex?: boolean
  jsonLd?: Record<string, unknown> | Record<string, unknown>[]
  publishedTime?: string
  modifiedTime?: string
}

/** Search results show ~60 characters of a title; longer ones are cut mid-word. */
const MAX_TITLE = 60

/**
 * "Page | Brand" unless the title already carries the brand (home page). The brand is the council's name from
 * admin → settings (usePlatformContact). When that would be too long for search results, the short name is used,
 * and a title that is long on its own stays unsuffixed.
 */
export const withBrand = (title: string | undefined, brand: string, short: string) => {
  if (!title) return brand
  if (title.includes(brand) || title.includes(short)) return title
  const full = `${title} | ${brand}`
  if (full.length <= MAX_TITLE) return full
  const brief = `${title} | ${short}`
  return brief.length <= MAX_TITLE ? brief : title
}

export function useSiteUrl() {
  const config = useRuntimeConfig()
  return (config.public.siteUrl as string | undefined)?.replace(/\/$/, '') || 'http://localhost:3000'
}

const DEFAULT_IMAGE = '/brand/og-image.jpg'

/**
 * Give a function (`useSeo(() => ({ title: t('…'), … }))`) for texts the council can edit: the browser tab and the shared
 * data then follow an edit like the rest of the page. A plain object is read once.
 */
export function useSeo(opts: SeoOptions | (() => SeoOptions)) {
  const route = useRoute()
  const { locale } = useI18n()
  const siteUrl = useSiteUrl()
  const seo = computed(() => (typeof opts === 'function' ? opts() : opts))
  const abs = (u?: string) => {
    const v = u || DEFAULT_IMAGE
    return v.startsWith('http') ? v : `${siteUrl}${v.startsWith('/') ? '' : '/'}${v}`
  }
  const canonical = `${siteUrl}${route.path === '/' ? '' : route.path.replace(/\/$/, '')}` || siteUrl
  const { name: brand, shortName } = usePlatformContact()
  const title = () => seo.value.title
  const description = () => seo.value.description
  const fullTitle = () => withBrand(seo.value.title, brand.value, shortName.value)
  const image = () => abs(seo.value.image)

  useSeoMeta({
    title,
    description,
    ogTitle: fullTitle,
    ogDescription: description,
    ogImage: image,
    ogImageWidth: () => (seo.value.image ? undefined : 1200),
    ogImageHeight: () => (seo.value.image ? undefined : 630),
    ogImageAlt: () => seo.value.imageAlt ?? brand.value,
    ogUrl: canonical,
    ogType: () => seo.value.type ?? 'website',
    ogSiteName: () => brand.value,
    ogLocale: locale.value === 'ar' ? 'ar_SA' : 'en_US',
    ogLocaleAlternate: locale.value === 'ar' ? 'en_US' : 'ar_SA',
    twitterCard: 'summary_large_image',
    twitterTitle: fullTitle,
    twitterDescription: description,
    twitterImage: image,
    robots: () => (seo.value.noindex ? 'noindex, nofollow' : 'index, follow, max-image-preview:large, max-snippet:-1'),
    articlePublishedTime: () => seo.value.publishedTime,
    articleModifiedTime: () => seo.value.modifiedTime,
  })

  useHead({
    link: [{ rel: 'canonical', href: canonical }],
    script: () => {
      const ld = seo.value.jsonLd
      return (!ld ? [] : Array.isArray(ld) ? ld : [ld]).map((x) => ({
        type: 'application/ld+json' as const,
        innerHTML: JSON.stringify({ '@context': 'https://schema.org', ...x }),
      }))
    },
  })

  return { canonical, siteUrl }
}
