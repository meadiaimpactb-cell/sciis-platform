<script setup lang="ts">
/**
 * Home — design v7: the headline and the two actions beside an evening photograph of Riyadh cut by the emblem's arc
 * (EmblemWindow), then the nine published stages; below the first screen (HomeBelowFold) the page turns light.
 * The photos uploaded in admin → content (home → meta.hero_images, max 3) replace the default one; with more than one
 * they cross-fade and can be paused.
 */
import type { ContentItem, HeroImage } from '~/types/api'
import { PAGE_PHOTOS, type SitePhotoName } from '~/utils/sitePhotos'

definePageMeta({ layout: 'default' })
const { t } = useI18n()
useSeo({
  title: t('home.seoTitle'),
  description: t('home.seoDescription'),
  jsonLd: { '@type': 'WebPage', name: t('home.seoTitle'), description: t('home.seoDescription'), isPartOf: { '@id': `${useSiteUrl()}/#website` }, about: { '@id': `${useSiteUrl()}/#organization` } },
})
const api = useApi()
// Copy from the CMS (home → meta.sections, editable in admin → content) with the landing.* texts as the fallback.
const { page: homePage, text, list, items } = await usePageContent('home')
const { data: latestNews } = await useAsyncData('home-news', () => api.get<{ data: ContentItem[] }>('/public/news').then((r) => r.data[0] ?? null).catch(() => null))

// BRD-03 — admin photos (max 3) or the default one. The first is server-rendered as the hero image; the others join after
// the first paint (client, idle) and cross-fade every 6 s, so they never delay the page.
type Slide = { key: string; name?: SitePhotoName; image?: HeroImage }
const heroImages = computed<HeroImage[]>(() => ((homePage.value?.meta?.hero_images ?? []) as HeroImage[]).filter((i) => !!i?.url).slice(0, 3))
const slideList = computed<Slide[]>(() => (heroImages.value.length
  ? heroImages.value.map((image) => ({ key: image.url, image }))
  : [{ key: PAGE_PHOTOS.home, name: PAGE_PHOTOS.home }]))
const allSlides = ref(false)
const slides = computed(() => (allSlides.value ? slideList.value : slideList.value.slice(0, 1)))
const slide = ref(0)
const paused = ref(false)
let timer: ReturnType<typeof setInterval> | undefined
const stopSlides = () => { clearInterval(timer); timer = undefined }
const startSlides = () => {
  stopSlides()
  if (paused.value || slideList.value.length < 2 || matchMedia('(prefers-reduced-motion: reduce)').matches) return
  timer = setInterval(() => { slide.value = (slide.value + 1) % slideList.value.length }, 6000)
}
const togglePause = () => { paused.value = !paused.value; if (paused.value) stopSlides(); else startSlides() }
onMounted(() => {
  if (slideList.value.length < 2) return
  const more = () => { allSlides.value = true; startSlides() }
  if ('requestIdleCallback' in window) requestIdleCallback(more, { timeout: 2500 })
  else setTimeout(more, 1500)
})
onBeforeUnmount(stopSlides)
</script>

<template>
  <div class="site-surface">
    <!-- the front of the site is always «مساء الرياض»; the page under it follows the visitor's theme -->
    <section data-theme="dark" class="hero" aria-labelledby="home-title">
      <div class="hero__copy">
        <h1 id="home-title" class="hero__title">{{ text('headline', 'landing.hero.title') }}</h1>
        <p class="hero__lead">{{ text('headline_lead', 'landing.hero.lead') }}</p>
        <div class="hero__actions">
          <NuxtLink :to="$localePath('/opportunities')" class="site-btn site-btn--primary site-btn--xl kbd-focus">{{ text('investors_cta', 'landing.hero.aCta') }}</NuxtLink>
          <NuxtLink :to="$localePath('/for-entrepreneurs')" class="site-btn site-btn--outline site-btn--xl kbd-focus">{{ text('projects_cta', 'landing.hero.bCta') }}</NuxtLink>
        </div>
        <p class="hero__disclaimer">{{ $t('landing.hero.disclaimer') }}</p>
      </div>
      <div class="hero__media">
        <EmblemWindow edge>
          <SitePhoto
            v-for="(s, i) in slides" :key="s.key" :name="s.name" :image="s.image" :priority="i === 0" sizes="(min-width: 1024px) 76vw, 130vw"
            class="hero__slide" :class="i === slide && 'hero__slide--on'" :aria-hidden="i === slide ? undefined : 'true'"
          />
          <template #over>
            <button v-if="slideList.length > 1" type="button" class="site-icon-btn hero__pause kbd-focus" :aria-pressed="paused" :aria-label="$t('platform.a11y.pauseSlides')" @click="togglePause">
              <svg v-if="paused" width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6 4l10 6-10 6V4z" /></svg>
              <svg v-else width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6 4h3v12H6zM11 4h3v12h-3z" /></svg>
            </button>
          </template>
        </EmblemWindow>
      </div>
    </section>
    <StageStrip data-theme="dark" :label="text('stages_label', 'landing.stages.label')" :items="list('stages_list', 'landing.stages.items')" />

    <!-- Everything below the first screen hydrates when it scrolls into view (server-rendered for SEO). -->
    <LazyHomeBelowFold hydrate-on-visible :content="{ text, list, items }" :news="latestNews" />
  </div>
</template>

<style scoped>
/* text on the 1200 px measure at the start, photograph to the edge of the screen at the end */
.hero {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 47%);
  gap: clamp(32px, 5vw, 72px);
  min-height: clamp(540px, calc(100svh - 228px), 680px);
  padding-inline-start: max(32px, calc((100% - 1200px) / 2));
  background: var(--bg0);
  color: var(--fg);
}
.hero__copy { align-self: center; padding-block: 56px 64px; }
.hero__title { font: 700 clamp(27px, 3.4vw, 44px)/1.42 var(--fd); text-wrap: balance; }
.hero__lead { max-width: 34em; margin: 22px 0 0; font: 400 var(--fs-lead)/1.85 var(--fb); color: var(--t2); }
.hero__actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 34px; }
.hero__actions .site-btn { font-size: var(--fs-desc); font-weight: 600; padding-inline: 26px; }
.hero__disclaimer { margin: 26px 0 0; font: 400 var(--fs-small)/1.7 var(--fb); color: var(--t3); }
.hero__media { min-height: inherit; }
[dir='rtl'] .hero__media { padding-bottom: 32px; }
[dir='ltr'] .hero__media { padding-top: 32px; }
.hero__slide { position: absolute; inset: 0; opacity: 0; transition: opacity 1.2s ease; }
.hero__slide--on { opacity: 1; }
.hero__pause { position: absolute; z-index: 2; inset-inline-end: 20px; top: 20px; background: rgba(var(--bg0-rgb), 0.8); }

@media (max-width: 1023px) {
  .hero { grid-template-columns: minmax(0, 1fr); gap: 0; min-height: 0; padding-inline: 0; }
  .hero__media { order: -1; height: clamp(230px, 46vw, 420px); min-height: 0; padding-block: 0 !important; }
  .hero__copy { padding: 28px 32px 44px; }
}
@media (max-width: 640px) {
  .hero__copy { padding-inline: 16px; }
  .hero__actions .site-btn { flex: 1 1 100%; }
}
@media (prefers-reduced-motion: reduce) {
  .hero__slide { transition: none; }
}
</style>
