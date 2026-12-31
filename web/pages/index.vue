<script setup lang="ts">
/**
 * Home — design v10. The first screen is a stage as tall as the screen, set inside the council's frame: the evening
 * photograph of Najdi architecture fills it and the bar of the site floats over it. On the first visit of a session
 * the stage opens out of the council's mark (the frame grows from the mark to the edge of the screen, the photograph
 * inside it). Then the house lights its lamps one after another (HeroLamps) while the headline comes up; the words
 * sit in the lower part, over the sky, and a caption closes the stage. Below it (HomeBelowFold) the page turns light.
 * The photos uploaded in admin → content (home → meta.hero_images, max 3) replace the default one; with more than one
 * they cross-fade and can be paused. Only the default photograph has the lamps.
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
// the opening out of the mark belongs to the page a visitor lands on, not to a return from another page
const first = import.meta.server || useNuxtApp().isHydrating
// «رحلة من 9 مراحل…»: while the council shows the stages, the strip under the stage carries the sentence; with the
// list emptied in the panel it becomes the stage's caption, with as many small lamps as the number it names
const stageItems = computed(() => list('stages_list', 'landing.stages.items'))
const stageLabel = computed(() => text('stages_label', 'landing.stages.label'))
const stageLamps = computed(() => { const n = Number(/\d+/.exec(stageLabel.value)?.[0]); return n >= 3 && n <= 12 ? n : 0 })
const facts = computed(() => list('hero_facts', 'landing.hero.facts'))
</script>

<template>
  <div class="site-surface">
    <!-- the front of the site is always «مساء الرياض»; the page under it follows the visitor's theme -->
    <section ref="hero" data-theme="dark" data-lamps-stage class="stage" :class="[away && 'stage--away', first && 'stage--first']" aria-labelledby="home-title">
      <div class="stage__film">
        <div class="stage__media">
          <div v-for="(s, i) in slides" :key="s.key" class="stage__slide" :class="[i === slide && 'stage__slide--on', s.name && 'stage__slide--own']" :aria-hidden="i === slide ? undefined : 'true'">
            <SitePhoto :name="s.name" :image="s.image" :priority="i === 0" sizes="100vw" />
            <HeroLamps v-if="s.name === PAGE_PHOTOS.home" :live="!away && i === slide" />
          </div>
        </div>
        <i class="stage__dusk" aria-hidden="true" />
        <i class="stage__veil" aria-hidden="true" />
      </div>
      <!-- the council's frame around the stage, and the mark it opens from -->
      <i class="stage__frame" aria-hidden="true" />
      <svg class="stage__mark" viewBox="0 0 100 136" aria-hidden="true"><path d="M76 20A50 50 0 0 0 26 70H42A34 34 0 0 1 76 36Z" fill="#6cc6ba" /><path d="M24 116A50 50 0 0 0 74 66H58A34 34 0 0 1 24 100Z" fill="#fff" /></svg>
      <div class="site-wrap stage__inner">
        <div class="stage__copy" :style="{ '--n': Math.min(titleWords.length, 10) }">
          <h1 id="home-title" class="stage__title"><template v-for="(w, i) in titleWords" :key="i"><span class="stage__word"><span :style="{ '--i': Math.min(i, 10) }">{{ w }}</span></span>{{ ' ' }}</template></h1>
          <p class="stage__lead">{{ text('headline_lead', 'landing.hero.lead') }}</p>
          <div class="stage__actions">
            <NuxtLink v-if="$btn('home.hero_opportunities') && moduleOpen('/opportunities')" :to="$localePath('/opportunities')" class="site-btn site-btn--primary site-btn--xl kbd-focus">{{ text('investors_cta', 'landing.hero.aCta') }}</NuxtLink>
            <NuxtLink v-else-if="$btn('home.hero_opportunities')" :to="$localePath(joinPath)" class="site-btn site-btn--primary site-btn--xl kbd-focus">{{ $t('nav.joinCouncil') }}</NuxtLink>
            <NuxtLink v-if="$btn('home.hero_projects')" :to="$localePath('/for-entrepreneurs')" class="site-btn site-btn--outline site-btn--xl kbd-focus">{{ text('projects_cta', 'landing.hero.bCta') }}</NuxtLink>
          </div>
        </div>
        <ul v-if="facts.length" class="stage__facts" role="list"><li v-for="(f, i) in facts" :key="i">{{ f }}</li></ul>
        <div class="stage__foot">
          <p v-if="!stageItems.length && stageLabel" class="stage__caption"><span v-if="stageLamps" class="stage__ticks" aria-hidden="true"><i v-for="n in stageLamps" :key="n" :style="{ '--k': n }" /></span>{{ stageLabel }}</p>
          <p class="stage__disclaimer">{{ $t('landing.hero.disclaimer') }}</p>
        </div>
      </div>
      <button v-if="slideList.length > 1" type="button" class="site-icon-btn stage__pause kbd-focus" :aria-pressed="paused" :aria-label="$t('platform.a11y.pauseSlides')" @click="togglePause">
        <svg v-if="paused" width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6 4l10 6-10 6V4z" /></svg>
        <svg v-else width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6 4h3v12H6zM11 4h3v12h-3z" /></svg>
      </button>
    </section>
    <StageStrip v-if="stageItems.length" data-theme="dark" :label="stageLabel" :items="stageItems" />

    <!-- Everything below the first screen hydrates when it scrolls into view (server-rendered for SEO). -->
    <LazyHomeBelowFold hydrate-on-visible :content="content" :news="below.news" :showcase="below.showcase" @hydrated="belowReady = true" />
  </div>
</template>

<style scoped>
/* The stage: as tall as the screen, night navy, the photograph inside a frame set in from the edges by `--fi` (the
   same number the bar of the site goes by while it floats here: components/SiteHeader.vue). The navy band left
   around the picture is the thick line of the council's mark, the hairline is its inner edge. */
.stage {
  --p: 0; --mx: 0; --my: 0;
  --fi: 16px;
  /* the mark the stage opens from (100 : 136), when the frame starts to grow, and how long that takes */
  --mw: 108px; --mh: 147px; --o0: 620ms; --od: 1100ms;
  /* without the opening: the words come up at once and the first lamp lights soon after */
  --c0: 260ms; --lamps-t0: 340ms; --dusk0: 160ms;
  /* The stage's own night: deeper and quieter than the navy of the bands further down. A bright blue filling the whole
     screen tires the eye, so the photograph's cobalt sky is calmed (najdi-night, utils/sitePhotos.ts) and the navy the
     stage is built from (frame, veils, the ground under the words on a phone) follows it; the lit walls keep their warmth. */
  --bg0: var(--stage); --bg0-rgb: var(--stage-rgb);
  position: relative; isolation: isolate; overflow: hidden; background: var(--bg0); color: var(--fg);
}
/* its own navy under the picture: the dusk darkens that too, never an empty layer, while a photo is still on its way */
.stage__film { position: absolute; inset: 0; z-index: -1; background: var(--bg0); clip-path: inset(var(--fi)); }
.stage__media { position: absolute; inset: -4% -20px; translate: calc(var(--mx) * 1px) calc(var(--p) * 7% + var(--my) * 1px); }
/* every photo breathes: a very slow push in and back, so the stage is never a still picture. Each slide is a size
   container: the lamps over the default photo are laid out from its measures (HeroLamps). */
.stage__slide { position: absolute; inset: 0; container-type: size; opacity: 0; transition: opacity 1200ms cubic-bezier(0.22, 1, 0.36, 1); animation: stage-drift 26s ease-in-out infinite alternate; }
.stage__slide--on { opacity: 1; }
/* the default photo has its open sky on the right, where Arabic text sits; the English page mirrors it */
[dir='ltr'] .stage__slide--own { transform: scaleX(-1); }
/* dusk: the picture starts a shade colder and darker, as before the lamps are lit, and warms while they come on */
.stage__dusk { position: absolute; inset: 0; background: #7682ba; mix-blend-mode: multiply; opacity: 0; pointer-events: none; animation: stage-dusk 2800ms cubic-bezier(0.37, 0, 0.63, 1) var(--dusk0) backwards; }
/* three veils of the night navy keep the words readable whatever photo is used: one under the bar of the site, one
   rising from the paved court, one coming from the side where the text sits */
.stage__veil {
  position: absolute; inset: 0; pointer-events: none;
  background:
    linear-gradient(to bottom, rgba(var(--bg0-rgb), 0.78), rgba(var(--bg0-rgb), 0.36) 13%, rgba(var(--bg0-rgb), 0) 28%),
    linear-gradient(to top, rgba(var(--bg0-rgb), 0.97) 3%, rgba(var(--bg0-rgb), 0.82) 16%, rgba(var(--bg0-rgb), 0.3) 34%, rgba(var(--bg0-rgb), 0) 50%),
    var(--stage-side);
}
[dir='rtl'] .stage { --stage-side: linear-gradient(to left, rgba(var(--bg0-rgb), 0.9), rgba(var(--bg0-rgb), 0.72) 26%, rgba(var(--bg0-rgb), 0.26) 46%, rgba(var(--bg0-rgb), 0) 58%); }
[dir='ltr'] .stage { --stage-side: linear-gradient(to right, rgba(var(--bg0-rgb), 0.9), rgba(var(--bg0-rgb), 0.72) 26%, rgba(var(--bg0-rgb), 0.26) 46%, rgba(var(--bg0-rgb), 0) 58%); }
.stage__frame { position: absolute; inset: var(--fi); pointer-events: none; box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.24); }
.stage__mark { display: none; }

.stage__inner { position: relative; display: flex; flex-direction: column; justify-content: flex-end; min-height: clamp(620px, 100svh, 940px); padding-top: 148px; padding-bottom: calc(var(--fi) + 4px); }
.stage__copy { width: min(100%, 600px); }
.stage__title { font: 700 clamp(27px, 3.4vw, 44px)/1.42 var(--fd); text-wrap: balance; }
.stage__lead { max-width: 32em; margin: 20px 0 0; font: 400 var(--fs-lead)/1.85 var(--fb); color: var(--t2); text-wrap: pretty; }
.stage__actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 32px; }
.stage__actions .site-btn { font-size: var(--fs-desc); font-weight: 600; padding-inline: 26px; }
.stage__actions .site-btn:active { transform: scale(0.97); }

/* three facts on one ruled line; the small sand triangle is the lit window of the façade behind them */
.stage__facts { position: relative; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); margin: 48px 0 0; padding: 0; list-style: none; }
.stage__facts::before, .stage__foot::before { content: ''; position: absolute; inset: 0 0 auto; height: 1px; background: rgba(var(--fg-rgb), 0.2); }
.stage__facts li { display: flex; align-items: baseline; gap: 12px; padding: 18px 0; padding-inline-end: 28px; font: 500 var(--fs-body)/1.7 var(--fb); color: var(--fg); }
.stage__facts li + li { padding-inline-start: 28px; border-inline-start: 1px solid rgba(var(--fg-rgb), 0.2); }
.stage__facts li::before { content: ''; flex: none; width: 10px; height: 9px; background: var(--sand); clip-path: polygon(50% 0, 100% 100%, 0 100%); }
/* the stage's caption: the journey in as many small lamps as it has stages, and the platform's note */
.stage__foot { position: relative; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 40px; margin-top: 48px; padding-block: 15px 14px; }
.stage__facts + .stage__foot { margin-top: 0; }
.stage__caption { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 14px; margin: 0; font: 500 var(--fs-small)/1.7 var(--fb); color: var(--fg); }
.stage__ticks { display: inline-flex; align-items: center; gap: 5px; }
.stage__ticks i { width: 9px; height: 8px; background: var(--sand); clip-path: polygon(50% 0, 100% 100%, 0 100%); }
.stage__disclaimer { margin: 0; font: 400 var(--fs-small)/1.7 var(--fb); color: var(--t2); }
.stage__pause { position: absolute; z-index: 2; inset-inline-end: calc(var(--fi) + 16px); top: 104px; background: rgba(var(--bg0-rgb), 0.8); }

/* One arrival, once, in reading order: the headline comes up word by word, then the lead and the buttons; the ruled
   line is drawn from the side a line starts on, and the small lamps of the caption light one after another, each a
   little sooner after the one before it. */
.stage__copy { --t0: calc(var(--c0) + var(--n, 6) * 60ms); }
.stage__word { display: inline-block; clip-path: inset(-0.2em -0.15em -0.36em -0.15em); }
.stage__word > span { display: inline-block; animation: stage-word 950ms cubic-bezier(0.22, 1, 0.36, 1) both; animation-delay: calc(var(--c0) + var(--i) * 60ms); }
.stage__lead, .stage__actions, .stage__facts li, .stage__caption, .stage__disclaimer { animation: stage-rise 900ms cubic-bezier(0.22, 1, 0.36, 1) both; }
.stage__lead { animation-delay: var(--t0); }
.stage__actions { animation-delay: calc(var(--t0) + 110ms); }
.stage__facts::before, .stage__foot::before { animation: stage-line 1300ms cubic-bezier(0.22, 1, 0.36, 1) calc(var(--c0) + 640ms) both; }
[dir='rtl'] .stage__facts::before, [dir='rtl'] .stage__foot::before { transform-origin: right center; }
[dir='ltr'] .stage__facts::before, [dir='ltr'] .stage__foot::before { transform-origin: left center; }
.stage__facts li { --d: calc(var(--c0) + 740ms); animation-delay: var(--d); }
.stage__facts li:nth-child(2) { --d: calc(var(--c0) + 850ms); }
.stage__facts li:nth-child(3) { --d: calc(var(--c0) + 960ms); }
.stage__facts li::before { animation: stage-lamp-on 700ms cubic-bezier(0.22, 1, 0.36, 1) both; animation-delay: calc(var(--d) + 260ms); }
.stage__caption { animation-delay: calc(var(--c0) + 860ms); }
.stage__disclaimer { animation-delay: calc(var(--c0) + 980ms); }
.stage__ticks i { animation: stage-tick 620ms cubic-bezier(0.23, 1, 0.32, 1) both; animation-delay: calc(var(--c0) + 1150ms + var(--k) * 150ms - var(--k) * var(--k) * 5ms); }
.stage--away .stage__slide { animation-play-state: paused; }
/* far enough down that no mark above a letter (a hamza) shows through the line's window while the word waits */
@keyframes stage-word { from { transform: translate3d(0, 150%, 0); } }
@keyframes stage-rise { from { opacity: 0; transform: translate3d(0, 22px, 0); } }
@keyframes stage-line { from { transform: scaleX(0); } }
@keyframes stage-lamp-on { from { opacity: 0; transform: scale(0.4); } }
@keyframes stage-tick { from { opacity: 0.22; } }
@keyframes stage-drift { from { scale: 1; translate: 0 0; } to { scale: 1.08; translate: -1.1% -0.9%; } }
@keyframes stage-dusk { from { opacity: 1; } }

/* A tablet or a phone held upright: the photograph keeps the upper part of the stage, where its lit tower stands
   clear of the words, and sinks into the navy under them. */
@media (max-width: 1023px) {
  /* how tall the photograph stands, and where it starts to sink, is half under and is gone */
  .stage { --fi: 10px; --mw: 84px; --mh: 114px; --film: min(78svh, 940px); --v1: 46svh; --v2: 62svh; --v3: 76svh; }
  .stage__media { inset: -2% -16px auto; height: var(--film); translate: calc(var(--mx) * 1px) calc(var(--my) * 1px); }
  .stage__veil, [dir] .stage__veil {
    background:
      linear-gradient(to bottom, rgba(var(--bg0-rgb), 0.8), rgba(var(--bg0-rgb), 0.3) 12%, rgba(var(--bg0-rgb), 0) 24%),
      linear-gradient(to bottom, rgba(var(--bg0-rgb), 0) 0, rgba(var(--bg0-rgb), 0) var(--v1), rgba(var(--bg0-rgb), 0.72) var(--v2), rgba(var(--bg0-rgb), 1) var(--v3));
  }
  .stage__inner { min-height: max(600px, 100svh); padding-top: 56svh; }
  .stage__copy { width: 100%; max-width: 640px; }
  .stage__facts, .stage__foot { margin-top: 36px; }
}
@media (max-width: 767px) {
  .stage__facts { grid-template-columns: minmax(0, 1fr); }
  .stage__facts li { padding: 13px 0; }
  .stage__facts li + li { padding-inline-start: 0; border-inline-start: 0; border-top: 1px solid rgba(var(--fg-rgb), 0.14); }
}
@media (max-width: 640px) {
  .stage { --film: min(68svh, 620px); --v1: min(30svh, 270px); --v2: min(46svh, 420px); --v3: min(62svh, 566px); }
  .stage__inner { padding-top: min(42svh, 380px); padding-inline: 24px; }
  .stage__actions .site-btn { flex: 1 1 100%; }
  .stage__lead { margin-top: 14px; }
  .stage__actions { margin-top: 24px; }
  .stage__facts, .stage__foot { margin-top: 28px; }
}
@media (prefers-reduced-motion: reduce) {
  .stage__slide, .stage__dusk, .stage__word > span, .stage__lead, .stage__actions, .stage__facts::before, .stage__foot::before, .stage__facts li, .stage__facts li::before, .stage__caption, .stage__disclaimer, .stage__ticks i { animation: none; }
  .stage__slide { transition: none; }
}
</style>

<style>
/* The opening, once a visit. A script in the head (nuxt.config.ts) puts `intro` on <html> before the first paint,
   when this is the page a visitor lands on and they have not seen it in this visit; `stage--first` keeps it off a
   return from another page. The council's mark stands alone in the dark with the photograph already inside it; its
   frame then grows to the edges of the screen and becomes the frame of the stage, the two arcs let go, and only then
   the bar of the site, the lamps and the words arrive. Whoever asked their device for less motion never gets it. */
html.intro .stage--first { --c0: 1480ms; --lamps-t0: 1520ms; --dusk0: 1250ms; }
html.intro .stage--first::after { content: ''; position: absolute; inset: 0; z-index: 3; background: var(--bg0); pointer-events: none; animation: stage-open-curtain 460ms cubic-bezier(0.23, 1, 0.32, 1) both; }
html.intro .stage--first .stage__film { animation: stage-open-film var(--od) cubic-bezier(0.77, 0, 0.175, 1) var(--o0) both; }
html.intro .stage--first .stage__frame { animation: stage-open-frame var(--od) cubic-bezier(0.77, 0, 0.175, 1) var(--o0) both; }
html.intro .stage--first .stage__mark { display: block; position: absolute; left: 50%; top: 50%; width: var(--mw); height: var(--mh); margin: calc(var(--mh) / -2) 0 0 calc(var(--mw) / -2); pointer-events: none; animation: stage-open-mark 760ms cubic-bezier(0.77, 0, 0.175, 1) var(--o0) both; }
/* on a wide screen the picture is seen bare inside the mark and the veils come with the words; where the picture
   only keeps the upper part of the stage its lower edge is never shown, so there the veil is in place from the start */
@media (min-width: 1024px) {
  html.intro .stage--first .stage__veil { animation: stage-open-veil 900ms cubic-bezier(0.37, 0, 0.63, 1) calc(var(--o0) + 300ms) both; }
}
@keyframes stage-open-curtain { from { opacity: 1; } to { opacity: 0; } }
@keyframes stage-open-film { from { clip-path: inset(calc(50% - var(--mh) / 2) calc(50% - var(--mw) / 2)); } to { clip-path: inset(var(--fi)); } }
@keyframes stage-open-frame { from { inset: calc(50% - var(--mh) / 2) calc(50% - var(--mw) / 2); box-shadow: inset 0 0 0 8px #fff; } to { inset: var(--fi); box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.24); } }
@keyframes stage-open-mark { to { opacity: 0; transform: scale(1.9); } }
@keyframes stage-open-veil { from { opacity: 0; } }
</style>
