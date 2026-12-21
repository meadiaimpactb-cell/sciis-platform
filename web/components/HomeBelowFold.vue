<script setup lang="ts">
/**
 * Home page below the first screen (design v7), on the light theme: the two ways in, side by side (their photographs
 * carry the emblem's two arcs) with "learn the terms first" under them; the directory (HomeDirectory); what impact means
 * with the arc gauge; how the platform works, every step visible; the latest news; the night band to join, with the
 * two seats. Rendered as `<LazyHomeBelowFold hydrate-on-visible>` — server-rendered, hydrated when it scrolls into view.
 */
import type { ContentItem } from '~/types/api'

/** Copy helpers of the home page (CMS home → meta.sections with the landing.* texts as the fallback). */
type Content = Pick<Awaited<ReturnType<typeof usePageContent>>, 'text' | 'list' | 'items'>
const props = defineProps<{ content: Content; news: ContentItem | null }>()
const { text, list } = props.content
const localePath = useLocalePath()
const join = useJoinChooser()
const { date } = useFormat()
const criteria = computed(() => list('impact_criteria', 'landing.impact.criteria'))
const benefits = computed(() => list('benefits_list', 'landing.benefits.items'))
const steps = computed(() => props.content.items<{ title?: string; text?: string; meta?: string }>('how_steps_list', 'landing.how.steps'))
const paths = computed(() => [
  { key: 'investor', side: 'investors', ns: 'a', cta: '/membership', tool: '/tools/investor-readiness', button: 'site-btn--primary', photo: 'planning' as const },
  { key: 'project', side: 'projects', ns: 'b', cta: '/for-entrepreneurs', tool: '/tools/project-readiness', button: 'site-btn--secondary', photo: 'entrepreneur-woman' as const },
].map((p) => ({
  ...p,
  title: text(`path_${p.key}_title`, `landing.paths.${p.key}.title`),
  promise: text(`${p.side}_title`, `landing.hero.${p.ns}Title`),
  text: text(`${p.side}_text`, `landing.hero.${p.ns}Text`),
  points: list(`path_${p.key}_points`, `landing.paths.${p.key}.points`),
  ctaLabel: text(`path_${p.key}_cta`, `landing.paths.${p.key}.cta`),
  toolLabel: text(`path_${p.key}_tool`, `landing.paths.${p.key}.tool`),
})))
</script>

<template>
  <div>
    <!-- The two ways in -->
    <section id="paths" class="ways" aria-labelledby="home-start">
      <div class="site-wrap">
        <h2 id="home-start" class="section-title">{{ text('start_heading', 'landing.start.title') }}</h2>
        <div class="ways__grid">
          <article v-for="p in paths" :key="p.key" class="way" :class="`way--${p.key}`">
            <div class="way__photo"><SitePhoto :name="p.photo" alt="" sizes="(min-width: 768px) 588px, 100vw" /></div>
            <h3 class="way__title">{{ p.title }}</h3>
            <p class="way__promise">{{ p.promise }}</p>
            <p class="way__text">{{ p.text }}</p>
            <ul class="way__points" role="list"><li v-for="(point, n) in p.points" :key="n"><UiIcon name="check" />{{ point }}</li></ul>
            <div class="way__actions">
              <NuxtLink :to="localePath(p.cta)" class="site-btn site-btn--lg kbd-focus" :class="p.button">{{ p.ctaLabel }}</NuxtLink>
              <NuxtLink :to="localePath(p.tool)" class="site-link kbd-focus">{{ p.toolLabel }}</NuxtLink>
            </div>
          </article>
        </div>
        <div class="ways__learn">
          <h3 class="ways__learn-title">{{ text('learn_title', 'landing.learn.title') }}</h3>
          <p>{{ text('learn_text', 'landing.learn.text') }}</p>
          <NuxtLink :to="localePath('/glossary')" class="site-link kbd-focus">{{ text('learn_cta', 'landing.learn.cta') }}</NuxtLink>
        </div>
      </div>
    </section>

    <!-- Council specification — categories, featured opportunities and startups -->
    <HomeDirectory />

    <!-- What we mean by impact -->
    <section class="impact site-deferred" aria-labelledby="home-impact">
      <div class="site-wrap impact__inner">
        <div>
          <h2 id="home-impact" class="section-title">{{ text('impact_heading', 'landing.impact.title') }}</h2>
          <p class="impact__text">{{ text('impact_body', 'landing.impact.text') }}</p>
          <ul class="impact__criteria" role="list"><li v-for="(c, i) in criteria" :key="i"><UiIcon :name="['target', 'chart', 'shield', 'layers'][i] ?? 'check'" />{{ c }}</li></ul>
        </div>
        <IndicatorCard />
      </div>
    </section>

    <!-- How the platform works -->
    <section class="how site-deferred" aria-labelledby="home-how">
      <div class="site-wrap how__inner">
        <div class="how__head">
          <h2 id="home-how" class="section-title">{{ text('how_heading', 'landing.how.title') }}</h2>
          <p class="how__note">{{ text('how_note', 'landing.how.note') }}</p>
          <div class="how__photo"><SitePhoto name="heritage-terrace" sizes="(min-width: 900px) 380px, 100vw" /></div>
        </div>
        <ol class="how__steps">
          <li v-for="(s, i) in steps" :key="i" class="how__step">
            <span class="how__num" aria-hidden="true">{{ i + 1 }}</span>
            <div><h3 class="how__title">{{ s.title }}</h3><p class="how__text">{{ s.text }}</p></div>
            <p v-if="s.meta" class="how__meta">{{ s.meta }}</p>
          </li>
        </ol>
      </div>
    </section>

    <!-- Latest news -->
    <section v-if="news" id="news" class="news site-deferred" aria-labelledby="home-news">
      <div class="site-wrap news__inner">
        <h2 id="home-news" class="news__label">{{ $t('landing.news.label') }}</h2>
        <div class="news__item">
          <NuxtLink :to="localePath(`/news/${news.slug}`)" class="news__title kbd-focus">{{ news.title ?? news.title_ar }}</NuxtLink>
          <time v-if="news.published_at" class="news__date num" :datetime="news.published_at">{{ date(news.published_at) }}</time>
        </div>
        <NuxtLink :to="localePath('/news')" class="site-link kbd-focus">{{ $t('landing.news.all') }}</NuxtLink>
      </div>
    </section>

    <!-- Membership: the call to join, the benefits, the two seats — a night band in both themes -->
    <section id="join" data-theme="dark" class="join site-deferred" aria-labelledby="home-join">
      <div class="join__photo" aria-hidden="true"><SitePhoto name="riyadh-night" alt="" sizes="100vw" /></div>
      <div class="site-wrap join__inner">
        <div class="join__cta">
          <h2 id="home-join" class="join__title">{{ text('join_title', 'landing.cta.title') }}</h2>
          <p class="join__text">{{ text('join_text', 'landing.cta.text') }}</p>
          <div class="join__actions">
            <button type="button" class="site-btn site-btn--primary site-btn--xl kbd-focus" aria-haspopup="dialog" @click="join.open($event)">{{ $t('landing.cta.join') }}</button>
            <NuxtLink :to="localePath('/auth/login')" class="site-link kbd-focus">{{ $t('landing.cta.login') }}</NuxtLink>
          </div>
        </div>
        <div>
          <h3 class="join__benefits-title">{{ text('benefits_heading', 'landing.benefits.title') }}</h3>
          <ul class="join__benefits" role="list"><li v-for="(b, n) in benefits" :key="n"><UiIcon name="check" />{{ b }}</li></ul>
        </div>
        <TierTeaser class="join__tiers" />
      </div>
    </section>
  </div>
</template>

<style scoped>
/* --------------------------------------------------------------------------------------- the two ways in */
.ways { background: var(--bg1); padding-block: 96px; }
.ways__grid { margin-top: 40px; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 48px 24px; }
.way { display: flex; flex-direction: column; align-items: flex-start; }
/* side by side, the two photographs make the emblem: an upper arc and a lower one */
.way__photo { width: 100%; aspect-ratio: 16 / 9; overflow: hidden; border-radius: 22px; }
.way--investor .way__photo { border-start-end-radius: clamp(90px, 17vw, 220px); }
.way--project .way__photo { border-end-start-radius: clamp(90px, 17vw, 220px); }
.way__title { margin-top: 28px; font: 700 var(--fs-subtitle)/1.4 var(--fd); }
.way__promise { margin: 6px 0 0; font: 600 var(--fs-lead)/1.7 var(--fb); color: var(--accent-text); }
.way__text { margin: 8px 0 0; max-width: 32em; font: 400 var(--fs-desc)/1.8 var(--fb); color: var(--t2); }
.way__points { width: 100%; margin: 20px 0 0; padding: 0; list-style: none; border-top: 1px solid rgb(var(--c-border)); }
.way__points li { padding-block: 12px; border-bottom: 1px solid rgb(var(--c-border)); font: 500 var(--fs-body)/1.6 var(--fb); color: var(--fg); }
.way__actions { width: 100%; margin-top: auto; padding-top: 26px; display: flex; flex-wrap: wrap; align-items: center; gap: 14px 26px; }
.ways__learn { margin-top: 56px; display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 24px; }
.ways__learn-title { font: 700 var(--fs-lead)/1.6 var(--fd); }
.ways__learn p { flex: 1 1 320px; margin: 0; font: 400 var(--fs-body)/1.75 var(--fb); color: var(--t2); }

/* ------------------------------------------------------------------------------------------------ impact */
.impact { background: var(--bg1); }
.impact__inner { padding-block: 96px; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 48px 96px; align-items: center; }
.impact__text { margin: 18px 0 0; max-width: 34em; font: 400 var(--fs-desc)/1.85 var(--fb); color: var(--t2); }
.impact__criteria { margin: 28px 0 0; padding: 0; list-style: none; border-top: 1px solid rgb(var(--c-border)); }
.impact__criteria li { padding-block: 14px; border-bottom: 1px solid rgb(var(--c-border)); font: 500 var(--fs-desc)/1.6 var(--fb); color: var(--fg); }

/* --------------------------------------------------------------------------------------------------- how */
.how { background: var(--bg0); }
.how__inner { padding-block: 96px; display: grid; grid-template-columns: minmax(0, 4fr) minmax(0, 8fr); gap: 32px 72px; align-items: start; }
.how__note { margin: 14px 0 0; font: 400 var(--fs-body)/1.75 var(--fb); color: var(--t3); }
/* the photograph closes the column beside the steps; its corner is the emblem's quarter circle */
.how__photo { margin-top: 28px; aspect-ratio: 4 / 3; overflow: hidden; border-radius: 18px; border-start-end-radius: 130px; }
.how__steps { margin: 0; padding: 0; list-style: none; }
.how__step { display: grid; grid-template-columns: 56px minmax(0, 1fr) minmax(0, 210px); gap: 4px 20px; align-items: baseline; padding-block: 24px; border-bottom: 1px solid rgb(var(--c-border)); }
.how__step:first-child { padding-top: 0; }
.how__step:last-child { border-bottom: 0; padding-bottom: 0; }
.how__num { font: 600 26px/1.3 var(--fb); color: var(--accent-text); }
.how__title { font: 700 var(--fs-card)/1.5 var(--fd); }
.how__text { margin: 6px 0 0; max-width: 34em; font: 400 var(--fs-body)/1.8 var(--fb); color: var(--t2); }
.how__meta { margin: 0; font: 400 var(--fs-small)/1.7 var(--fb); color: var(--t3); }

/* -------------------------------------------------------------------------------------------------- news */
.news { background: var(--bg1); border-top: 1px solid rgb(var(--c-border)); }
.news__inner { padding-block: 40px; display: flex; flex-wrap: wrap; align-items: baseline; gap: 12px 40px; }
.news__label { font: 700 var(--fs-body)/1.6 var(--fd); color: var(--t3); }
.news__item { flex: 1 1 320px; display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 18px; }
.news__title { font: 700 var(--fs-card)/1.5 var(--fd); color: var(--fg); }
.news__title:hover { text-decoration: underline; text-underline-offset: 6px; text-decoration-thickness: 2px; text-decoration-color: var(--scii-teal); }
.news__date { font: 400 var(--fs-small) var(--fb); color: var(--t3); }

/* -------------------------------------------------------------------------------------------------- join */
.join { position: relative; overflow: hidden; background: var(--bg0); color: var(--fg); }
.join__photo { position: absolute; inset: 0 0 auto; height: 560px; mask-image: linear-gradient(to bottom, #000 25%, transparent); pointer-events: none; }
.join__photo::after { content: ''; position: absolute; inset: 0; background: rgba(var(--bg0-rgb), 0.62); }
.join__inner { position: relative; padding-block: 112px 96px; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 56px 96px; }
.join__title { font: 700 clamp(22px, 2.6vw, 32px)/1.5 var(--fd); }
.join__text { margin: 14px 0 0; font: 400 var(--fs-lead)/1.8 var(--fb); color: var(--t2); }
.join__actions { margin-top: 32px; display: flex; flex-wrap: wrap; align-items: center; gap: 16px 28px; }
.join__benefits-title { font: 700 var(--fs-card)/1.5 var(--fd); }
.join__benefits { margin: 16px 0 0; padding: 0; list-style: none; border-top: 1px solid rgb(var(--c-border)); }
.join__benefits li, .way__points li, .impact__criteria li { display: flex; align-items: center; gap: 12px; }
.join__benefits li svg, .way__points li svg, .impact__criteria li svg { flex: none; width: 18px; height: 18px; color: var(--accent-text); }
.join__benefits li { padding-block: 13px; border-bottom: 1px solid rgb(var(--c-border)); font: 400 var(--fs-body)/1.7 var(--fb); color: var(--t2); }
.join__tiers { grid-column: 1 / -1; }

@media (max-width: 900px) {
  .impact__inner, .join__inner, .how__inner { grid-template-columns: minmax(0, 1fr); }
  .impact__inner, .join__inner { gap: 48px; }
}
@media (max-width: 767px) {
  .ways, .how__inner, .impact__inner { padding-block: 56px; }
  .ways__grid { grid-template-columns: minmax(0, 1fr); margin-top: 28px; }
  .way__actions .site-btn { width: 100%; }
  .how__step { grid-template-columns: 40px minmax(0, 1fr); gap: 2px 12px; padding-block: 20px; }
  .how__num { font-size: 26px; }
  .how__meta { grid-column: 2; }
  .join__inner { padding-block: 72px 56px; }
}
</style>
