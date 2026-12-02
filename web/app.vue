<script setup lang="ts">
// The platform face (design v5: Readex Pro, one variable file per script) is preloaded for the current language so
// it is ready at first paint (no swap → no layout shift). Same hashed file as the @fontsource CSS.
import arabicFace from '@fontsource-variable/readex-pro/files/readex-pro-arabic-wght-normal.woff2?url'
import latinFace from '@fontsource-variable/readex-pro/files/readex-pro-latin-wght-normal.woff2?url'

const { locale, t } = useI18n()
// Arabic pages also show Latin (digits, e-mails), so both subsets are needed there; English needs only Latin.
const fontPreloads = computed(() =>
  (locale.value === 'ar' ? [arabicFace, latinFace] : [latinFace]).map((href) => ({ rel: 'preload' as const, as: 'font' as const, type: 'font/woff2', href, crossorigin: 'anonymous' as const })),
)
const head = useLocaleHead({ dir: true, lang: true })
const siteUrl = useSiteUrl()
// Official channels from admin → settings (shared SSR payload with the footer/contact page).
const contact = usePlatformContact()

// Site-wide structured data (Organization + WebSite). Pages add their own (FAQPage, Article, Breadcrumbs).
const organization = computed(() => ({
  '@context': 'https://schema.org',
  '@type': 'Organization',
  '@id': `${siteUrl}/#organization`,
  name: t('app.name'),
  alternateName: 'SCII',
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
  name: t('app.name'),
  inLanguage: locale.value === 'ar' ? 'ar-SA' : 'en',
  publisher: { '@id': `${siteUrl}/#organization` },
}))

useHead({
  // "Page | المجلس السعودي للمستثمرين الاجتماعيين" (pages that already carry the brand, like home, are left as-is).
  titleTemplate: (title?: string) => withBrand(title, locale.value),
  htmlAttrs: { lang: () => locale.value, dir: () => (locale.value === 'ar' ? 'rtl' : 'ltr') },
  link: () => [...fontPreloads.value, ...(head.value.link ?? [])],
  meta: () => [...(head.value.meta ?? []), { name: 'description', content: t('app.tagline') }],
  script: () => [
    { type: 'application/ld+json', innerHTML: JSON.stringify(organization.value) },
    { type: 'application/ld+json', innerHTML: JSON.stringify(website.value) },
  ],
})
</script>

<template>
  <div class="min-h-screen flex flex-col">
    <!-- page-change progress in the brand colours (teal → navy), above the sticky headers -->
    <NuxtLoadingIndicator color="linear-gradient(90deg, #58B4A8 0%, #7FD3C9 40%, #3D55B5 100%)" :height="3" :throttle="120" />
    <NuxtLayout>
      <NuxtPage />
    </NuxtLayout>
  </div>
</template>
