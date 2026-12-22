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

export function useSeo(opts: SeoOptions) {
  const route = useRoute()
  const { locale } = useI18n()
  const siteUrl = useSiteUrl()
  const abs = (u?: string) => {
    const v = u || DEFAULT_IMAGE
    return v.startsWith('http') ? v : `${siteUrl}${v.startsWith('/') ? '' : '/'}${v}`
  }
  const canonical = `${siteUrl}${route.path === '/' ? '' : route.path.replace(/\/$/, '')}` || siteUrl
  const { name: brand, shortName } = usePlatformContact()
  const fullTitle = () => withBrand(opts.title, brand.value, shortName.value)
  const isDefaultImage = !opts.image

  useSeoMeta({
    title: opts.title,
    description: opts.description,
    ogTitle: fullTitle,
    ogDescription: opts.description,
    ogImage: abs(opts.image),
    ogImageWidth: isDefaultImage ? 1200 : undefined,
    ogImageHeight: isDefaultImage ? 630 : undefined,
    ogImageAlt: () => opts.imageAlt ?? brand.value,
    ogUrl: canonical,
    ogType: opts.type ?? 'website',
    ogSiteName: () => brand.value,
    ogLocale: locale.value === 'ar' ? 'ar_SA' : 'en_US',
    ogLocaleAlternate: locale.value === 'ar' ? 'en_US' : 'ar_SA',
    twitterCard: 'summary_large_image',
    twitterTitle: fullTitle,
    twitterDescription: opts.description,
    twitterImage: abs(opts.image),
    robots: opts.noindex ? 'noindex, nofollow' : 'index, follow, max-image-preview:large, max-snippet:-1',
    articlePublishedTime: opts.publishedTime,
    articleModifiedTime: opts.modifiedTime,
  })

  const scripts = opts.jsonLd
    ? (Array.isArray(opts.jsonLd) ? opts.jsonLd : [opts.jsonLd]).map((ld) => ({
        type: 'application/ld+json',
        innerHTML: JSON.stringify({ '@context': 'https://schema.org', ...ld }),
      }))
    : []

  useHead({
    link: [{ rel: 'canonical', href: canonical }],
    script: scripts,
  })

  return { canonical, siteUrl }
}
