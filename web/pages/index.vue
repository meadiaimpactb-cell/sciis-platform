<script setup lang="ts">
/**
 * Home — design v4: the meeting point of the two audiences (investors · the photo · project owners), the headline,
 * the nine-stage strip; below the first screen (HomeBelowFold): where to start, what impact means, the two paths, how
 * the platform works, membership benefits and the call to join, the latest news.
 * The centre is a slideshow of photographs in the emblem's leaf frame (Riyadh, a partnership, an entrepreneur), with
 * two round portraits of the audiences; the photos uploaded in admin → content (home → meta.hero_images, max 3) replace
 * the defaults.
 */
import type { ContentItem, HeroImage } from '~/types/api'
import type { SitePhotoName } from '~/utils/sitePhotos'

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

// BRD-03 — admin photos (max 3), or the default three. The first slide is server-rendered as the hero image; the others
// join after the first paint (client, idle) and cross-fade every 6 s, so they never delay the page.
const DEFAULT_SLIDES: SitePhotoName[] = ['riyadh-golden', 'partnership', 'entrepreneur-woman']
type Slide = { key: string; name?: SitePhotoName; image?: HeroImage }
const heroImages = computed<HeroImage[]>(() => ((homePage.value?.meta?.hero_images ?? []) as HeroImage[]).filter((i) => !!i?.url).slice(0, 3))
const slideList = computed<Slide[]>(() => (heroImages.value.length
  ? heroImages.value.map((image) => ({ key: image.url, image }))
  : DEFAULT_SLIDES.map((name) => ({ key: name, name }))))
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
    <section class="hero" aria-labelledby="home-title">
      <div class="hero__stars site-stars" aria-hidden="true" />
      <div class="site-wrap hero__inner">
        <p class="hero__eyebrow"><span class="hero__eyebrow-dot" aria-hidden="true" />{{ text('hero_badge', 'landing.hero.eyebrow') }}</p>

        <div class="hero__meet">
          <div class="hero__side hero__side--investors">
            <span class="site-label">{{ text('investors_label', 'landing.hero.aLabel') }}</span>
            <h2 class="hero__side-title">{{ text('investors_title', 'landing.hero.aTitle') }}</h2>
            <p class="hero__side-text">{{ text('investors_text', 'landing.hero.aText') }}</p>
            <NuxtLink :to="$localePath('/for-investors')" class="site-btn site-btn--primary site-btn--lg site-btn--glow kbd-focus">{{ text('investors_cta', 'landing.hero.aCta') }}</NuxtLink>
          </div>

          <div class="hero__visual">
            <svg class="hero__orbits" viewBox="0 0 1200 1200" aria-hidden="true">
              <defs>
                <radialGradient id="home-halo" cx="50%" cy="50%" r="50%">
                  <stop offset="0" stop-color="var(--scii-teal)" stop-opacity=".45" />
                  <stop offset="1" stop-color="var(--scii-teal)" stop-opacity="0" />
                </radialGradient>
              </defs>
              <circle cx="600" cy="600" r="320" fill="url(#home-halo)" />
              <circle cx="600" cy="600" r="262" fill="none" stroke="rgba(var(--fg-rgb), .14)" stroke-width="1" />
              <circle cx="600" cy="600" r="560" fill="none" stroke="rgba(var(--fg-rgb), .06)" stroke-width="1" />
              <path d="M499 361A262 262 0 0 1 701 361" fill="none" stroke="var(--accent-hi)" stroke-width="3" stroke-linecap="round" opacity=".85" />
              <circle cx="701" cy="361" r="6" fill="var(--sand)" />
            </svg>
            <div class="hero__frame" role="group" aria-roledescription="carousel" :aria-label="$t('home.heroGalleryLabel')">
              <SitePhoto
                v-for="(s, i) in slides" :key="s.key" :name="s.name" :image="s.image" :priority="i === 0" sizes="(min-width: 641px) 340px, 260px"
                class="hero__slide" :class="i === slide && 'hero__slide--on'" :aria-hidden="i === slide ? undefined : 'true'"
              />
            </div>
            <span class="hero__bubble hero__bubble--a" aria-hidden="true"><SitePhoto name="impact-education" alt="" sizes="96px" /></span>
            <span class="hero__bubble hero__bubble--b" aria-hidden="true"><SitePhoto name="entrepreneur" alt="" sizes="96px" /></span>
            <span class="hero__badge" aria-hidden="true"><BrandMark :width="20" :framed="false" /></span>
            <button v-if="slideList.length > 1" type="button" class="site-icon-btn hero__pause kbd-focus" :aria-pressed="paused" :aria-label="$t('platform.a11y.pauseSlides')" @click="togglePause">
              <svg v-if="paused" width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6 4l10 6-10 6V4z" /></svg>
              <svg v-else width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6 4h3v12H6zM11 4h3v12h-3z" /></svg>
            </button>
          </div>

          <div class="hero__side hero__side--projects">
            <span class="site-label hero__label-sand">{{ text('projects_label', 'landing.hero.bLabel') }}</span>
            <h2 class="hero__side-title">{{ text('projects_title', 'landing.hero.bTitle') }}</h2>
            <p class="hero__side-text">{{ text('projects_text', 'landing.hero.bText') }}</p>
            <NuxtLink :to="$localePath('/for-entrepreneurs')" class="site-btn site-btn--secondary site-btn--lg kbd-focus">{{ text('projects_cta', 'landing.hero.bCta') }}</NuxtLink>
          </div>
        </div>

        <div class="hero__headline">
          <h1 id="home-title" class="hero__title">{{ text('headline', 'landing.hero.title') }}</h1>
          <p class="hero__lead">{{ text('headline_lead', 'landing.hero.lead') }}</p>
          <p class="hero__disclaimer">{{ $t('landing.hero.disclaimer') }}</p>
        </div>
      </div>
      <StageMarquee :label="text('stages_label', 'landing.stages.label')" :items="list('stages_list', 'landing.stages.items')" />
    </section>

    <!-- Everything below the first screen hydrates when it scrolls into view (server-rendered for SEO). -->
    <LazyHomeBelowFold hydrate-on-visible :content="{ text, list, items }" :news="latestNews" />
  </div>
</template>

<style scoped>
.hero {
  position: relative;
  overflow: hidden;
  background: var(--mesh);
}
.hero__stars {
  background-image:
    radial-gradient(1.5px 1.5px at 10% 22%, rgba(var(--fg-rgb), 0.9), transparent 60%),
    radial-gradient(1px 1px at 20% 68%, rgba(var(--fg-rgb), 0.7), transparent 60%),
    radial-gradient(1.5px 1.5px at 31% 14%, rgba(var(--fg-rgb), 0.8), transparent 60%),
    radial-gradient(1px 1px at 44% 86%, rgba(var(--fg-rgb), 0.7), transparent 60%),
    radial-gradient(1.5px 1.5px at 57% 10%, rgba(var(--fg-rgb), 0.75), transparent 60%),
    radial-gradient(1px 1px at 69% 78%, rgba(var(--fg-rgb), 0.8), transparent 60%),
    radial-gradient(2px 2px at 81% 30%, rgba(var(--accent-rgb), 0.9), transparent 60%),
    radial-gradient(1px 1px at 90% 60%, rgba(var(--fg-rgb), 0.8), transparent 60%),
    radial-gradient(1.5px 1.5px at 6% 88%, rgba(var(--fg-rgb), 0.6), transparent 60%),
    radial-gradient(2px 2px at 16% 42%, rgba(var(--sand-rgb), 0.8), transparent 60%),
    radial-gradient(1px 1px at 95% 12%, rgba(var(--fg-rgb), 0.7), transparent 60%);
}
.hero__inner {
  position: relative;
  padding-top: 72px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 56px;
}
.hero__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  height: 36px;
  margin: 0;
  padding-inline: 16px;
  border-radius: 999px;
  border: 1px solid rgba(var(--accent-rgb), 0.35);
  background: rgba(var(--scii-teal-rgb), 0.08);
  font: 500 14px var(--fb);
  color: var(--accent-text);
}
.hero__eyebrow-dot { width: 6px; height: 6px; border-radius: 50%; background: var(--accent-hi); }

/* The meeting point: investors · photo · project owners (stacks in that order on narrow screens). */
.hero__meet {
  width: 100%;
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 236px), 1fr));
  align-items: center;
  gap: 40px 36px;
}
.hero__side {
  display: flex;
  flex-direction: column;
  gap: 16px;
  max-width: 400px;
  position: relative;
  z-index: 1;
}
.hero__side--investors { text-align: end; align-items: flex-end; justify-self: end; }
.hero__side--projects { text-align: start; align-items: flex-start; justify-self: start; }
.hero__label-sand { color: var(--sand-text); }
.hero__side-title { font: 800 var(--fs-heading)/1.45 var(--fd); }
.hero__side-text { margin: 0; font: 400 var(--fs-desc)/1.85 var(--fb); color: var(--t2); }
.hero__side .site-btn { margin-top: 6px; }

.hero__visual {
  --leaf: 150px;
  position: relative;
  justify-self: center;
  width: 340px;
  height: 420px;
}
.hero__orbits {
  position: absolute;
  left: 50%;
  top: 50%;
  width: 1200px;
  height: 1200px;
  max-width: none;
  transform: translate(-50%, -50%);
  pointer-events: none;
}
/* the emblem's leaf: two opposite quarter-circle corners */
.hero__frame {
  position: absolute;
  inset: 0;
  overflow: hidden;
  border-start-start-radius: var(--leaf);
  border-end-end-radius: var(--leaf);
  border-start-end-radius: 24px;
  border-end-start-radius: 24px;
  background: rgba(var(--fg-rgb), 0.08);
  box-shadow: 0 40px 80px -36px rgba(var(--shadow-rgb), 0.75), inset 0 0 0 1px rgba(255, 255, 255, 0.12);
}
.hero__slide { position: absolute; inset: 0; opacity: 0; transition: opacity 1.2s ease; }
.hero__slide--on { opacity: 1; }
.hero__bubble {
  position: absolute;
  z-index: 1;
  width: 92px;
  height: 92px;
  border-radius: 50%;
  overflow: hidden;
  border: 4px solid var(--bg1);
  box-shadow: 0 18px 36px -18px rgba(var(--shadow-rgb), 0.8);
}
.hero__bubble--a { inset-inline-end: -38px; top: 34px; }
.hero__bubble--b { inset-inline-start: -38px; bottom: 54px; }
.hero__badge {
  position: absolute;
  z-index: 1;
  left: 50%;
  bottom: -22px;
  width: 52px;
  height: 52px;
  margin-left: -26px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--bg1);
  border: 1px solid rgba(var(--fg-rgb), 0.14);
  box-shadow: 0 12px 28px -12px rgba(var(--shadow-rgb), 0.8);
}
.hero__pause { position: absolute; z-index: 2; inset-inline-end: 14px; bottom: 14px; background: rgba(var(--bg0-rgb), 0.7); }

.hero__headline {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  gap: 18px;
  padding-bottom: 72px;
}
.hero__title { max-width: 980px; font: 800 var(--fs-display)/1.35 var(--fd); text-wrap: balance; }
/* v5 — the headline in the brand gradient (navy → teal on light, white → teal on dark); readable at ≥ 3:1 end to end */
@supports (background-clip: text) or (-webkit-background-clip: text) {
  .hero__title {
    background: linear-gradient(90deg, var(--accent-text) 0%, var(--fg) 55%);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    padding-bottom: 0.08em;
  }
}
.hero__lead { max-width: 720px; margin: 0; font: 400 var(--fs-lead)/1.8 var(--fb); color: var(--t2); }
.hero__disclaimer { margin: 6px 0 0; font: 400 var(--fs-body)/1.6 var(--fb); color: var(--t3); }

/* Stacked (one column): centre both texts around the photo. */
@media (max-width: 860px) {
  .hero__side--investors,
  .hero__side--projects { text-align: center; align-items: center; justify-self: center; }
}
@media (max-width: 640px) {
  .hero__inner { padding-top: 48px; gap: 40px; }
  .hero__visual { --leaf: 110px; width: 248px; height: 306px; }
  .hero__bubble { width: 70px; height: 70px; border-width: 3px; }
  .hero__bubble--a { inset-inline-end: -26px; top: 22px; }
  .hero__bubble--b { inset-inline-start: -26px; bottom: 40px; }
  /* the orbits scale with the photo so the arcs stay clear of the texts above and below */
  .hero__orbits { width: 880px; height: 880px; }
  .hero__lead { font-size: var(--fs-desc); }
}
@media (prefers-reduced-motion: reduce) {
  .hero__slide { transition: none; }
}
</style>
