<script setup lang="ts">
/**
 * Home page below the first screen (design v9), on the light theme: the two sides and where they meet (HomeMeet); the
 * directory (HomeDirectory); the projects already at work (PortfolioStage); the statement about impact, lit word by word, with the arc gauge; how the platform works,
 * a line that fills step by step beside a photograph that stays in place; the latest news; the night band to join,
 * with the two seats. Rendered as `<LazyHomeBelowFold hydrate-on-visible>` — server-rendered, hydrated when it scrolls into view.
 */
import type { ContentItem, PortfolioProject } from '~/types/api'

/** Copy helpers of the home page (CMS home → meta.sections with the landing.* texts as the fallback). */
type Content = Pick<Awaited<ReturnType<typeof usePageContent>>, 'text' | 'list' | 'items'>
const props = defineProps<{ content: Content; news: ContentItem | null; showcase: { items: PortfolioProject[]; total: number } }>()
const { text, list } = props.content
const localePath = useLocalePath()
const join = useJoinChooser()
const { date } = useFormat()
const criteria = computed(() => list('impact_criteria', 'landing.impact.criteria'))
// the statement about impact lights up word by word as it rises through the screen; at rest every word is lit
const statement = ref<HTMLElement | null>(null)
const words = computed(() => text('impact_heading', 'landing.impact.title').split(/\s+/).filter(Boolean))
const lit = ref(Number.POSITIVE_INFINITY)
useViewProgress(statement, { from: 0.86, to: 0.38, onUpdate: (p) => { lit.value = Math.round(p * words.value.length) } })
const benefits = computed(() => list('benefits_list', 'landing.benefits.items'))
const steps = computed(() => props.content.items<{ title?: string; text?: string; meta?: string }>('how_steps_list', 'landing.how.steps'))
// the line beside the steps fills as the list rises, and each step lights when the line reaches it
const rail = ref<HTMLElement | null>(null)
const reached = ref(Number.POSITIVE_INFINITY)
useViewProgress(rail, { from: 0.78, to: 0.22, onUpdate: (p) => { reached.value = Math.ceil(p * steps.value.length) } })
// the stage that closes the page: its frame waits a little closed below the screen and opens as it arrives
const joinStage = ref<HTMLElement | null>(null)
const joinEnter = useEnter(joinStage, { margin: '0px 0px -14% 0px' })
const newsDate = computed(() => {
  const at = props.news?.published_at
  // both parts go through the visitor's calendar (Gregorian or Hijri), so the day and the month always agree
  return at ? { day: date(at, { day: 'numeric' }), rest: date(at, { month: 'long', year: 'numeric' }) } : null
})
</script>

<template>
  <div>
    <!-- The two sides and where they meet -->
    <HomeMeet :content="content" />

    <!-- Council specification — categories, featured opportunities and startups -->
    <HomeDirectory />

    <!-- «مشاريعنا» — chosen, ordered and switched on or off in admin → content -->
    <PortfolioStage v-if="showcase.items.length" :items="showcase.items" :title="text('showcase_title', 'landing.showcase.title')" :lead="text('showcase_lead', 'landing.showcase.lead')" :cta="text('showcase_cta', 'landing.showcase.all')" />

    <!-- What we mean by impact -->
    <section class="impact site-deferred" aria-labelledby="home-impact">
      <div class="site-wrap">
        <div class="impact__inner">
          <div>
            <h2 id="home-impact" ref="statement" class="impact__statement"><span v-for="(w, i) in words" :key="i" :class="i < lit && 'is-lit'">{{ `${w} ` }}</span></h2>
            <p v-reveal class="impact__text">{{ text('impact_body', 'landing.impact.text') }}</p>
            <ul v-reveal.group class="impact__criteria" role="list"><li v-for="(c, i) in criteria" :key="i"><UiIcon :name="['target', 'chart', 'shield', 'layers'][i] ?? 'check'" />{{ c }}</li></ul>
          </div>
          <IndicatorCard v-reveal />
        </div>
      </div>
    </section>

    <!-- How the platform works -->
    <section class="how site-deferred" aria-labelledby="home-how">
      <div class="site-wrap how__inner">
        <div class="how__head">
          <RiseTitle id="home-how" class="section-title" :text="text('how_heading', 'landing.how.title')" />
          <p v-reveal class="how__note">{{ text('how_note', 'landing.how.note') }}</p>
          <div v-reveal class="how__photo pframe"><SitePhoto name="heritage-terrace" sizes="(min-width: 900px) 380px, 100vw" /></div>
        </div>
        <ol ref="rail" class="how__steps">
          <li v-for="(s, i) in steps" :key="i" class="how__step" :class="i < reached && 'is-reached'">
            <span class="how__num" aria-hidden="true">{{ i + 1 }}</span>
            <div><h3 class="how__title">{{ s.title }}</h3><p class="how__text">{{ s.text }}</p></div>
            <p v-if="s.meta" class="how__meta">{{ s.meta }}</p>
          </li>
        </ol>
      </div>
    </section>

    <!-- Latest news -->
    <section v-if="news" id="news" class="news site-deferred" aria-labelledby="home-news">
      <div v-reveal class="site-wrap news__inner">
        <time v-if="newsDate" class="news__date" :datetime="news.published_at ?? undefined"><span class="news__day num">{{ newsDate.day }}</span><span class="news__month">{{ newsDate.rest }}</span></time>
        <div class="news__item">
          <h2 id="home-news" class="news__label">{{ $t('landing.news.label') }}</h2>
          <NuxtLink :to="localePath(postPath(news))" class="news__title kbd-focus">{{ news.title ?? news.title_ar }}</NuxtLink>
        </div>
        <NuxtLink v-if="$btn('home.all_news')" :to="localePath('/news')" class="site-link kbd-focus">{{ $t('landing.news.all') }}</NuxtLink>
      </div>
    </section>

    <!-- Membership: the call to join, the benefits, the two seats — the stage that closes the page, night in both
         themes and in the council's frame like the one that opens it -->
    <section id="join" ref="joinStage" data-theme="dark" class="join site-deferred" :class="joinEnter === 'armed' ? 'join--armed' : undefined" aria-labelledby="home-join">
      <div class="join__film" aria-hidden="true"><div class="join__photo"><SitePhoto name="riyadh-night" alt="" sizes="100vw" /></div></div>
      <i class="join__frame" aria-hidden="true" />
      <div class="site-wrap join__inner">
        <div class="join__cta">
          <RiseTitle id="home-join" class="join__title" :text="text('join_title', 'landing.cta.title')" />
          <p v-reveal class="join__text">{{ text('join_text', 'landing.cta.text') }}</p>
          <div v-reveal class="join__actions">
            <button v-if="$btn('home.join')" type="button" class="site-btn site-btn--primary site-btn--xl kbd-focus" aria-haspopup="dialog" @click="join.open($event)">{{ $t('landing.cta.join') }}</button>
            <NuxtLink v-if="$btn('home.login')" :to="localePath('/auth/login')" class="site-link kbd-focus">{{ $t('landing.cta.login') }}</NuxtLink>
          </div>
        </div>
        <div>
          <h3 class="join__benefits-title">{{ text('benefits_heading', 'landing.benefits.title') }}</h3>
          <ul v-reveal.group class="join__benefits" role="list"><li v-for="(b, n) in benefits" :key="n">{{ b }}</li></ul>
        </div>
        <TierTeaser v-reveal button="home.compare_seats" class="join__tiers" />
      </div>
    </section>
  </div>
</template>

<style scoped>
/* ------------------------------------------------------------------------------------------------ impact */
.impact { background: var(--bg1); padding-block: 112px 104px; }
/* large enough to count as large text: an unlit word keeps a 3:1 contrast, a lit one the full ink */
.impact__statement { max-width: 17em; font: 700 clamp(22px, 2.7vw, 33px)/1.62 var(--fd); text-wrap: balance; }
.impact__statement span { color: color-mix(in srgb, var(--fg) 50%, var(--bg1)); transition: color 500ms cubic-bezier(0.22, 1, 0.36, 1); }
.impact__statement span.is-lit { color: var(--fg); }
.impact__inner { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 48px 96px; align-items: start; }
.impact__text { margin: 28px 0 0; max-width: 34em; font: 400 var(--fs-desc)/1.85 var(--fb); color: var(--t2); }
.impact__criteria { margin: 28px 0 0; padding: 0; list-style: none; border-top: 1px solid rgb(var(--c-border)); }
.impact__criteria li { padding-block: 14px; border-bottom: 1px solid rgb(var(--c-border)); font: 500 var(--fs-desc)/1.6 var(--fb); color: var(--fg); }

/* --------------------------------------------------------------------------------------------------- how */
.how { background: var(--bg0); }
.how__inner { padding-block: 104px; display: grid; grid-template-columns: minmax(0, 4fr) minmax(0, 8fr); gap: 32px 72px; align-items: start; }
.how__head { position: sticky; top: 112px; }
.how__note { margin: 14px 0 0; font: 400 var(--fs-body)/1.75 var(--fb); color: var(--t3); }
/* the photograph stays beside the steps while they pass */
.how__photo { margin-top: 28px; aspect-ratio: 4 / 3; overflow: hidden; border-radius: 18px; }
/* --p fills the line; at rest (and with reduced motion) it is full and every step is reached */
.how__steps { --p: 1; position: relative; margin: 0; padding: 0; padding-inline-start: 36px; list-style: none; }
.how__steps::before, .how__steps::after { content: ''; position: absolute; inset-block: 6px; inset-inline-start: 0; width: 2px; border-radius: 2px; background: rgb(var(--c-border)); }
.how__steps::after { background: var(--scii-teal); transform-origin: top; transform: scaleY(var(--p)); }
.how__step { position: relative; display: grid; grid-template-columns: 48px minmax(0, 1fr) minmax(0, 210px); gap: 4px 20px; align-items: baseline; padding-block: 26px; border-bottom: 1px solid rgb(var(--c-border)); }
.how__step:first-child { padding-top: 0; }
.how__step:last-child { border-bottom: 0; padding-bottom: 0; }
/* the lit window of the hero marks each step the line has reached */
.how__step::before { content: ''; position: absolute; inset-inline-start: -41px; top: 37px; width: 12px; height: 11px; background: rgb(var(--c-border-strong, var(--c-border))); clip-path: polygon(50% 0, 100% 100%, 0 100%); transition: background-color 400ms cubic-bezier(0.22, 1, 0.36, 1); }
.how__step:first-child::before { top: 11px; }
.how__step.is-reached::before { background: var(--sand); }
.how__num { font: 600 26px/1.3 var(--fb); color: var(--t3); transition: color 400ms cubic-bezier(0.22, 1, 0.36, 1); }
.how__step.is-reached .how__num { color: var(--accent-text); }
.how__title { font: 700 var(--fs-card)/1.5 var(--fd); }
.how__text { margin: 6px 0 0; max-width: 34em; font: 400 var(--fs-body)/1.8 var(--fb); color: var(--t2); }
.how__meta { margin: 0; font: 400 var(--fs-small)/1.7 var(--fb); color: var(--t3); }

/* -------------------------------------------------------------------------------------------------- news */
.news { background: var(--bg1); border-top: 1px solid rgb(var(--c-border)); }
.news__inner { padding-block: 44px; display: flex; flex-wrap: wrap; align-items: center; gap: 16px 36px; }
.news__date { display: flex; align-items: baseline; gap: 10px; padding-inline-end: 36px; border-inline-end: 1px solid rgb(var(--c-border)); }
.news__day { font: 700 34px/1 var(--fd); color: var(--fg); }
.news__month { font: 400 var(--fs-small)/1.5 var(--fb); color: var(--t3); }
.news__item { flex: 1 1 320px; }
.news__label { font: 500 var(--fs-small)/1.6 var(--fb); color: var(--t3); }
.news__title { display: inline-block; margin-top: 2px; font: 700 var(--fs-heading)/1.55 var(--fd); color: var(--fg); text-wrap: balance; }
.news__title:hover { text-decoration: underline; text-underline-offset: 6px; text-decoration-thickness: 2px; text-decoration-color: var(--scii-teal); }

/* -------------------------------------------------------------------------------------------------- join */
/* a stage, like the first screen: its own quiet night (tokens.css `--stage`) and the council's frame, set in by `--fi` */
.join { --fi: 16px; --bg0: var(--stage); --bg0-rgb: var(--stage-rgb); position: relative; isolation: isolate; overflow: hidden; background: var(--bg0); color: var(--fg); }
.join__film { position: absolute; inset: 0; z-index: -1; clip-path: inset(var(--fi)); pointer-events: none; transition: clip-path 1100ms cubic-bezier(0.23, 1, 0.32, 1); }
.join__photo { position: absolute; inset: 0 0 auto; height: 600px; mask-image: linear-gradient(to bottom, #000 25%, transparent); }
.join__photo::after { content: ''; position: absolute; inset: 0; background: rgba(var(--bg0-rgb), 0.62); }
.join__frame { position: absolute; inset: var(--fi); pointer-events: none; box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.24); transition: inset 1100ms cubic-bezier(0.23, 1, 0.32, 1), opacity 700ms cubic-bezier(0.23, 1, 0.32, 1); }
.join--armed .join__film { clip-path: inset(calc(var(--fi) + 18px) calc(var(--fi) + 28px)); transition: none; }
.join--armed .join__frame { inset: calc(var(--fi) + 18px) calc(var(--fi) + 28px); opacity: 0; transition: none; }
.join__inner { position: relative; padding-block: calc(var(--fi) + 104px) calc(var(--fi) + 80px); display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 56px 96px; }
.join__title { font: 700 clamp(24px, 2.9vw, 36px)/1.45 var(--fd); }
.join__text { margin: 14px 0 0; font: 400 var(--fs-lead)/1.8 var(--fb); color: var(--t2); }
.join__actions { margin-top: 32px; display: flex; flex-wrap: wrap; align-items: center; gap: 16px 28px; }
.join__benefits-title { font: 700 var(--fs-card)/1.5 var(--fd); }
.join__benefits { margin: 16px 0 0; padding: 0; list-style: none; border-top: 1px solid rgba(var(--fg-rgb), 0.2); }
.impact__criteria li { display: flex; align-items: center; gap: 12px; }
.impact__criteria li svg { flex: none; width: 18px; height: 18px; color: var(--accent-text); }
.join__benefits li { display: flex; align-items: baseline; gap: 14px; padding-block: 13px; border-bottom: 1px solid rgba(var(--fg-rgb), 0.2); font: 400 var(--fs-body)/1.7 var(--fb); color: var(--fg); }
.join__benefits li::before { content: ''; flex: none; width: 10px; height: 9px; background: var(--sand); clip-path: polygon(50% 0, 100% 100%, 0 100%); }
/* each line's lamp lights a moment after the line has arrived (`rv` / `rv-in`: plugins/reveal.ts) */
.join__benefits li.rv::before { opacity: 0.22; }
.join__benefits li.rv.rv-in::before { opacity: 1; transition: opacity 620ms cubic-bezier(0.23, 1, 0.32, 1); transition-delay: calc(var(--ri, 0) * 75ms + 420ms); }
.join__tiers { grid-column: 1 / -1; }

@media (prefers-reduced-motion: reduce) {
  .impact__statement span, .how__num, .how__step::before, .join__film, .join__frame { transition: none; }
}
@media (max-width: 1023px) { .join { --fi: 10px; } }
@media (max-width: 900px) {
  .how__head { position: static; }
  .impact__inner, .join__inner, .how__inner { grid-template-columns: minmax(0, 1fr); }
  .impact__inner, .join__inner { gap: 48px; }
}
@media (max-width: 767px) {
  .how__inner { padding-block: 56px; }
  .impact { padding-block: 64px 56px; }
  .how__steps { padding-inline-start: 28px; }
  .how__step { grid-template-columns: 36px minmax(0, 1fr); gap: 2px 12px; padding-block: 20px; }
  .how__step::before { inset-inline-start: -33px; top: 31px; }
  .how__num { font-size: 24px; }
  .news__date { padding-inline-end: 22px; }
  .how__meta { grid-column: 2; }
  .join__inner { padding-block: calc(var(--fi) + 62px) calc(var(--fi) + 46px); }
}
@media (max-width: 640px) { .join__inner { padding-inline: 24px; } }
</style>
