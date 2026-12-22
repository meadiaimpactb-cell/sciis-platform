<script setup lang="ts">
// The first-paint faces are preloaded for the current language (no swap → no layout shift): text 400 and headings 800.
// Same hashed files as the @fontsource CSS (nuxt.config).
import textArabic from '@fontsource/ibm-plex-sans-arabic/files/ibm-plex-sans-arabic-arabic-400-normal.woff2?url'
import textLatin from '@fontsource/ibm-plex-sans-arabic/files/ibm-plex-sans-arabic-latin-400-normal.woff2?url'
import headArabic from '@fontsource/almarai/files/almarai-arabic-800-normal.woff2?url'
import headLatin from '@fontsource/almarai/files/almarai-latin-800-normal.woff2?url'
import { isNightPage } from '~/utils/pageMode'

const { locale, t } = useI18n()
// Arabic pages also show Latin (digits, e-mails), so both subsets are needed there; English needs only Latin.
const fontPreloads = computed(() =>
  (locale.value === 'ar' ? [textArabic, headArabic, textLatin] : [textLatin, headLatin]).map((href) => ({ rel: 'preload' as const, as: 'font' as const, type: 'font/woff2', href, crossorigin: 'anonymous' as const })),
)
const head = useLocaleHead({ dir: true, lang: true })
const route = useRoute()
const siteUrl = useSiteUrl()
// Official channels, the council's name and the open areas of the site, from admin → settings (one shared SSR payload).
const contact = usePlatformContact()
// An area the council closed (admin → settings → «أقسام الموقع»): its addresses answer «الصفحة غير موجودة»
// (middleware/site-modules.global.ts). A stored page learns of it a moment after it opens, when the settings
// arrive, so it closes here; links into the area written inside an article leave the page with the rule below.
watch(() => contact.moduleOpen(route.path), (open) => { if (!open) showError({ statusCode: 404, statusMessage: 'Not found' }) })
const closedAreas = computed(() => closedAreasRule(contact.closedModules.value))

// Site-wide structured data (Organization + WebSite). Pages add their own (FAQPage, Article, Breadcrumbs).
const organization = computed(() => ({
  '@context': 'https://schema.org',
  '@type': 'Organization',
  '@id': `${siteUrl}/#organization`,
  name: contact.name.value,
  alternateName: contact.shortName.value,
  url: siteUrl,
  logo: { '@type': 'ImageObject', url: `${siteUrl}/brand/logo.png`, width: 900, height: 306 },
  email: contact.email.value || 'info@sciis.sa',
  areaServed: 'SA',
  description: t('app.tagline'),
  // Official social profiles (platform.social.*) — only the ones that are set.
  ...(contact.social.value.length ? { sameAs: contact.social.value.map((s) => s.url) } : {}),
}))
const website = computed(() => ({
  '@context': 'https://schema.org',
  '@type': 'WebSite',
  '@id': `${siteUrl}/#website`,
  url: siteUrl,
  name: contact.name.value,
  inLanguage: locale.value === 'ar' ? 'ar-SA' : 'en',
  publisher: { '@id': `${siteUrl}/#organization` },
}))

useHead({
  // "Page | المجلس السعودي للمستثمرين الاجتماعيين" (pages that already carry the brand, like home, are left as-is).
  titleTemplate: (title?: string) => withBrand(title, contact.name.value, contact.shortName.value),
  htmlAttrs: {
    lang: () => locale.value,
    dir: () => (locale.value === 'ar' ? 'rtl' : 'ltr'),
    // night or light by page (utils/pageMode.ts); the visitor's own theme choice wins (tokens.css)
    'data-mode': () => (isNightPage(route.path) ? 'night' : undefined),
  },
  link: () => [...fontPreloads.value, ...(head.value.link ?? [])],
  meta: () => [...(head.value.meta ?? []), { name: 'description', content: t('app.tagline') }],
  style: () => (closedAreas.value ? [{ key: 'closed-areas', innerHTML: closedAreas.value }] : []),
  script: () => [
    { type: 'application/ld+json', innerHTML: JSON.stringify(organization.value) },
    { type: 'application/ld+json', innerHTML: JSON.stringify(website.value) },
  ],
})
</script>

<template>
  <div class="min-h-screen flex flex-col">
    <!-- page-change progress in the brand colours (teal → navy), above the sticky headers -->
    <NuxtLoadingIndicator color="linear-gradient(90deg, #58B0A8 0%, #7FD3C9 40%, #6C7BC4 100%)" :height="3" :throttle="120" />
    <NuxtLayout>
      <NuxtPage />
    </NuxtLayout>
  </div>
</template>
