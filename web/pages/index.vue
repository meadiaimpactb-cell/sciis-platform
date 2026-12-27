<script setup lang="ts">
/**
 * Home — design v9: the evening photograph of Najdi architecture fills the first screen; the headline, the two actions and three
 * facts sit in its lower part, over the sky and the paved court. Then the nine published stages; below the first screen
 * (HomeBelowFold) the page turns light.
 * The photos uploaded in admin → content (home → meta.hero_images, max 3) replace the default one; with more than one
 * they cross-fade and can be paused.
 */
import type { ContentItem, HeroImage } from '~/types/api'
import { PAGE_PHOTOS, type SitePhotoName } from '~/utils/sitePhotos'

definePageMeta({ layout: 'default' })
const { t } = useI18n()
const { moduleOpen, joinPath } = usePlatformContact()
const siteUrl = useSiteUrl()
useSeo(() => ({
  title: t('home.seoTitle'),
  description: t('home.seoDescription'),
  jsonLd: { '@type': 'WebPage', name: t('home.seoTitle'), description: t('home.seoDescription'), isPartOf: { '@id': `${siteUrl}/#website` }, about: { '@id': `${siteUrl}/#organization` } },
}))
const api = useApi()
// Copy from the CMS (home → meta.sections, editable in admin → content) with the landing.* texts as the fallback.
const { page: homePage, text, list, items } = await usePageContent('home')
// one object for the life of the page: a new one on every redraw would update the part below before it hydrates
const content = { text, list, items }
const { data: latestNews } = await useAsyncData('home-news', () => api.get<{ data: ContentItem[] }>('/public/media', { per_page: 1 }).then((r) => r.data[0] ?? null).catch(() => null))
// «مشاريعنا»: the projects the council chose for this page (admin → content → «مشاريعنا»)
const { data: showcase } = await useHomePortfolio()
// The part below the first screen keeps what it was built with until it comes alive: new data handed to it before that
// makes Vue throw its HTML away and draw it again, and the page jumps.
const belowReady = ref(false)
const below = shallowRef({ news: latestNews.value, showcase: showcase.value })
watch([latestNews, showcase, belowReady], () => { if (belowReady.value) below.value = { news: latestNews.value, showcase: showcase.value } })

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

// the photograph drifts a little slower than the page while the banner leaves the screen
const hero = ref<HTMLElement | null>(null)
useViewProgress(hero, { from: 0.12, to: -0.7 })
// it leans a few pixels away from the pointer, and its endless movements rest while the banner is off screen
const away = ref(false)
usePointerDrift(hero, { max: 14, onLive: (live) => { away.value = !live } })
// the headline comes up word by word, each from behind its own line
const titleWords = computed(() => text('headline', 'landing.hero.title').split(/\s+/).filter(Boolean))
</script>

<template>
  <div class="site-surface">
    <!-- the front of the site is always «مساء الرياض»; the page under it follows the visitor's theme -->
    <section ref="hero" data-theme="dark" class="hero" :class="away && 'hero--away'" aria-labelledby="home-title">
      <div class="hero__media">
        <SitePhoto
          v-for="(s, i) in slides" :key="s.key" :name="s.name" :image="s.image" :priority="i === 0" sizes="100vw"
          class="hero__slide" :class="[i === slide && 'hero__slide--on', s.name && 'hero__slide--own']" :aria-hidden="i === slide ? undefined : 'true'"
        />
      </div>
      <div class="site-wrap hero__inner">
        <div class="hero__copy" :style="{ '--n': Math.min(titleWords.length, 10) }">
          <h1 id="home-title" class="hero__title"><template v-for="(w, i) in titleWords" :key="i"><span class="hero__word"><span :style="{ '--i': Math.min(i, 10) }">{{ w }}</span></span>{{ ' ' }}</template></h1>
          <p class="hero__lead">{{ text('headline_lead', 'landing.hero.lead') }}</p>
          <div class="hero__actions">
            <NuxtLink v-if="$btn('home.hero_opportunities') && moduleOpen('/opportunities')" :to="$localePath('/opportunities')" class="site-btn site-btn--primary site-btn--xl kbd-focus">{{ text('investors_cta', 'landing.hero.aCta') }}</NuxtLink>
            <NuxtLink v-else-if="$btn('home.hero_opportunities')" :to="$localePath(joinPath)" class="site-btn site-btn--primary site-btn--xl kbd-focus">{{ $t('nav.joinCouncil') }}</NuxtLink>
            <NuxtLink v-if="$btn('home.hero_projects')" :to="$localePath('/for-entrepreneurs')" class="site-btn site-btn--outline site-btn--xl kbd-focus">{{ text('projects_cta', 'landing.hero.bCta') }}</NuxtLink>
          </div>
        </div>
        <ul class="hero__facts" role="list"><li v-for="(f, i) in list('hero_facts', 'landing.hero.facts')" :key="i">{{ f }}</li></ul>
        <p class="hero__disclaimer">{{ $t('landing.hero.disclaimer') }}</p>
      </div>
      <button v-if="slideList.length > 1" type="button" class="site-icon-btn hero__pause kbd-focus" :aria-pressed="paused" :aria-label="$t('platform.a11y.pauseSlides')" @click="togglePause">
        <svg v-if="paused" width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6 4l10 6-10 6V4z" /></svg>
        <svg v-else width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6 4h3v12H6zM11 4h3v12h-3z" /></svg>
      </button>
    </section>
    <StageStrip data-theme="dark" :label="text('stages_label', 'landing.stages.label')" :items="list('stages_list', 'landing.stages.items')" />

    <!-- Everything below the first screen hydrates when it scrolls into view (server-rendered for SEO). -->
    <LazyHomeBelowFold hydrate-on-visible :content="content" :news="below.news" :showcase="below.showcase" @hydrated="belowReady = true" />
  </div>
</template>

<style scoped>
/* The photograph fills the banner. Two veils of the night navy keep the words readable whatever photo is used:
   one rising from the paved court, one coming from the side where the text sits. */
.hero { --p: 0; --mx: 0; --my: 0; position: relative; isolation: isolate; overflow: hidden; background: var(--bg0); color: var(--fg); }
.hero__media { position: absolute; z-index: -1; inset: -4% -20px; translate: calc(var(--mx) * 1px) calc(var(--p) * 7% + var(--my) * 1px); animation: hero-unveil 1500ms cubic-bezier(0.22, 1, 0.36, 1) both; }
.hero__media::after { content: ''; position: absolute; inset: 0; background: linear-gradient(to top, rgba(var(--bg0-rgb), 0.97) 3%, rgba(var(--bg0-rgb), 0.84) 15%, rgba(var(--bg0-rgb), 0.3) 30%, rgba(var(--bg0-rgb), 0) 44%), var(--hero-side); }
[dir='rtl'] .hero { --hero-side: linear-gradient(to left, rgba(var(--bg0-rgb), 0.9), rgba(var(--bg0-rgb), 0.74) 26%, rgba(var(--bg0-rgb), 0.28) 46%, rgba(var(--bg0-rgb), 0) 58%); }
[dir='ltr'] .hero { --hero-side: linear-gradient(to right, rgba(var(--bg0-rgb), 0.9), rgba(var(--bg0-rgb), 0.74) 26%, rgba(var(--bg0-rgb), 0.28) 46%, rgba(var(--bg0-rgb), 0) 58%); }
/* every photo breathes: a very slow push in and back, so the banner is never a still picture */
.hero__slide { position: absolute; inset: 0; opacity: 0; transition: opacity 1200ms cubic-bezier(0.22, 1, 0.36, 1); animation: hero-drift 26s ease-in-out infinite alternate; }
.hero__slide--on { opacity: 1; }
/* the default photo has its open sky on the right, where Arabic text sits; the English page mirrors it */
[dir='ltr'] .hero__slide--own { transform: scaleX(-1); }

.hero__inner { display: flex; flex-direction: column; justify-content: flex-end; min-height: clamp(580px, calc(100svh - 132px), 800px); padding-top: 140px; }
.hero__copy { width: min(100%, 600px); }
.hero__title { font: 700 clamp(27px, 3.4vw, 44px)/1.42 var(--fd); text-wrap: balance; }
.hero__lead { max-width: 32em; margin: 20px 0 0; font: 400 var(--fs-lead)/1.85 var(--fb); color: var(--t2); text-wrap: pretty; }
.hero__actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 32px; }
.hero__actions .site-btn { font-size: var(--fs-desc); font-weight: 600; padding-inline: 26px; }

/* three facts on one ruled line; the small sand triangle is the lit window of the façade behind them */
.hero__facts { position: relative; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); margin: 52px 0 0; padding: 0; list-style: none; }
.hero__facts::before { content: ''; position: absolute; inset: 0 0 auto; height: 1px; background: rgba(var(--fg-rgb), 0.2); }
.hero__facts li { display: flex; align-items: baseline; gap: 12px; padding: 18px 0; padding-inline-end: 28px; font: 500 var(--fs-body)/1.7 var(--fb); color: var(--fg); }
.hero__facts li + li { padding-inline-start: 28px; border-inline-start: 1px solid rgba(var(--fg-rgb), 0.2); }
.hero__facts li::before { content: ''; flex: none; width: 10px; height: 9px; background: var(--sand); clip-path: polygon(50% 0, 100% 100%, 0 100%); }
.hero__disclaimer { margin: 0; padding-block: 0 22px; font: 400 var(--fs-small)/1.7 var(--fb); color: var(--t2); }
.hero__pause { position: absolute; z-index: 2; inset-inline-end: 20px; top: 20px; background: rgba(var(--bg0-rgb), 0.8); }

/* One arrival, once, in reading order: the photograph is uncovered from its own side, the headline comes up word by
   word, then the lead and the buttons; the ruled line is drawn and the three lamps light, one after another. */
.hero__copy { --t0: calc(260ms + var(--n, 6) * 60ms); }
.hero__word { display: inline-block; clip-path: inset(-0.2em -0.15em -0.36em -0.15em); }
.hero__word > span { display: inline-block; animation: hero-word 950ms cubic-bezier(0.22, 1, 0.36, 1) both; animation-delay: calc(260ms + var(--i) * 60ms); }
.hero__lead, .hero__actions, .hero__facts li, .hero__disclaimer { animation: hero-rise 900ms cubic-bezier(0.22, 1, 0.36, 1) both; }
.hero__lead { animation-delay: var(--t0); }
.hero__actions { animation-delay: calc(var(--t0) + 110ms); }
.hero__facts::before { animation: hero-line 1300ms cubic-bezier(0.22, 1, 0.36, 1) 900ms both; }
[dir='rtl'] .hero__facts::before { transform-origin: right center; }
[dir='ltr'] .hero__facts::before { transform-origin: left center; }
.hero__facts li { --d: 1000ms; animation-delay: var(--d); }
.hero__facts li:nth-child(2) { --d: 1110ms; }
.hero__facts li:nth-child(3) { --d: 1220ms; }
/* the lamp comes on with its line, then keeps a slow glimmer of its own, never two together */
.hero__facts li::before { animation: hero-lamp-on 700ms cubic-bezier(0.22, 1, 0.36, 1) both, hero-lamp 5.4s ease-in-out infinite; animation-delay: calc(var(--d) + 260ms), calc(var(--d) + 2400ms); }
.hero__facts li:nth-child(2)::before { animation-delay: calc(var(--d) + 260ms), calc(var(--d) + 4200ms); }
.hero__facts li:nth-child(3)::before { animation-delay: calc(var(--d) + 260ms), calc(var(--d) + 6000ms); }
.hero__disclaimer { animation-delay: 1500ms; }
.hero--away .hero__slide, .hero--away .hero__facts li::before { animation-play-state: paused; }
@keyframes hero-word { from { transform: translate3d(0, 118%, 0); } }
@keyframes hero-rise { from { opacity: 0; transform: translate3d(0, 22px, 0); } }
@keyframes hero-line { from { transform: scaleX(0); } }
@keyframes hero-lamp-on { from { opacity: 0; transform: scale(0.2); } }
@keyframes hero-lamp { 50% { opacity: 0.4; } }
@keyframes hero-drift { from { scale: 1; translate: 0 0; } to { scale: 1.08; translate: -1.1% -0.9%; } }
[dir='rtl'] .hero { --unveil: inset(0 100% 0 0); }
[dir='ltr'] .hero { --unveil: inset(0 0 0 100%); }
@keyframes hero-unveil { from { clip-path: var(--unveil); scale: 1.06; } to { clip-path: inset(0 0 0 0); scale: 1; } }

@media (max-width: 1023px) {
  .hero__media { position: relative; inset: auto; height: clamp(270px, 62vw, 480px); translate: none; }
  [dir] .hero { --unveil: inset(0 0 100% 0); }
  .hero__media::after, [dir] .hero__media::after { background: linear-gradient(to top, rgba(var(--bg0-rgb), 1) 2%, rgba(var(--bg0-rgb), 0.55) 26%, rgba(var(--bg0-rgb), 0) 58%); }
  .hero__inner { min-height: 0; padding-top: 0; margin-top: -44px; }
  .hero__copy { width: 100%; max-width: 640px; }
  .hero__facts { margin-top: 40px; }
}
@media (max-width: 767px) {
  .hero__facts { grid-template-columns: minmax(0, 1fr); }
  .hero__facts li { padding: 13px 0; }
  .hero__facts li + li { padding-inline-start: 0; border-inline-start: 0; border-top: 1px solid rgba(var(--fg-rgb), 0.14); }
  .hero__disclaimer { padding-top: 6px; }
}
@media (max-width: 640px) {
  .hero__actions .site-btn { flex: 1 1 100%; }
}
@media (prefers-reduced-motion: reduce) {
  .hero__media, .hero__slide, .hero__word > span, .hero__lead, .hero__actions, .hero__facts::before, .hero__facts li, .hero__facts li::before, .hero__disclaimer { animation: none; }
  .hero__slide { transition: none; }
}
</style>
