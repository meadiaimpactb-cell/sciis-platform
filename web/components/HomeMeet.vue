<script setup lang="ts">
/**
 * Home — «اللقاء»: the two sides of the council, set like its emblem. The investor's photograph holds the upper
 * corner and the project owner's the lower one; their rounded corners face each other across the middle, and as the
 * section scrolls into view the two photographs travel toward that point until they almost touch. Each side's words
 * sit in the free corner beside its photograph. Below 1024 px the four pieces stack in reading order.
 */
type Content = Pick<Awaited<ReturnType<typeof usePageContent>>, 'text' | 'list' | 'items'>
const props = defineProps<{ content: Content }>()
const { text, list } = props.content
const localePath = useLocalePath()
const { joinPath } = usePlatformContact()
const stage = ref<HTMLElement | null>(null)
useViewProgress(stage, { from: 0.95, to: 0.42 })

const sides = computed(() => [
  { key: 'investor', side: 'investors', ns: 'a', ctaKey: 'home.investor_join' as const, toolKey: 'home.investor_tool' as const, cta: joinPath.value, tool: '/tools/investor-readiness', button: 'site-btn--primary', photo: 'planning' as const },
  { key: 'project', side: 'projects', ns: 'b', ctaKey: 'home.project_start' as const, toolKey: 'home.project_tool' as const, cta: '/for-entrepreneurs', tool: '/tools/project-readiness', button: 'site-btn--secondary', photo: 'entrepreneur-woman' as const },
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
  <section id="paths" class="meet" aria-labelledby="home-start">
    <div class="site-wrap">
      <h2 id="home-start" v-reveal class="section-title">{{ text('start_heading', 'landing.start.title') }}</h2>
      <div ref="stage" class="meet__stage">
        <template v-for="s in sides" :key="s.key">
          <div class="meet__photo pframe" :class="`meet__photo--${s.key}`"><SitePhoto :name="s.photo" alt="" sizes="(min-width: 1024px) 700px, 100vw" /></div>
          <article v-reveal class="meet__side" :class="`meet__side--${s.key}`" :aria-labelledby="`meet-${s.key}`">
            <h3 :id="`meet-${s.key}`" class="meet__title">{{ s.title }}</h3>
            <p class="meet__promise">{{ s.promise }}</p>
            <p class="meet__text">{{ s.text }}</p>
            <ul class="meet__points" role="list"><li v-for="(point, n) in s.points" :key="n"><UiIcon name="check" />{{ point }}</li></ul>
            <div class="meet__actions">
              <NuxtLink v-if="$btn(s.ctaKey)" :to="localePath(s.cta)" class="site-btn site-btn--lg kbd-focus" :class="s.button">{{ s.ctaLabel }}</NuxtLink>
              <NuxtLink v-if="$btn(s.toolKey)" :to="localePath(s.tool)" class="site-link kbd-focus">{{ s.toolLabel }}</NuxtLink>
            </div>
          </article>
        </template>
      </div>
      <div v-reveal class="meet__learn">
        <h3 class="meet__learn-title">{{ text('learn_title', 'landing.learn.title') }}</h3>
        <p>{{ text('learn_text', 'landing.learn.text') }}</p>
        <NuxtLink v-if="$btn('home.glossary')" :to="localePath('/glossary')" class="site-link kbd-focus">{{ text('learn_cta', 'landing.learn.cta') }}</NuxtLink>
      </div>
    </div>
  </section>
</template>

<style scoped>
.meet { background: var(--bg1); padding-block: 104px 96px; overflow: clip; }
/* --p runs 0 → 1 while the stage rises into view; at rest (and with reduced motion) the photographs have met */
.meet__stage { --p: 1; --travel: 7cqw; container-type: inline-size; margin-top: 48px; display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); column-gap: 24px; row-gap: 24px; }
[dir='rtl'] .meet__stage { --side: 1; }
[dir='ltr'] .meet__stage { --side: -1; }

.meet__photo { --pf-r: 22px; overflow: hidden; border-radius: 22px; will-change: transform; }
.meet__photo :deep(img) { width: 100%; height: 100%; object-fit: cover; }
/* the second photograph rests on the first, with a rim of the page between them */
.meet__photo--investor { grid-column: 1 / span 7; grid-row: 1; aspect-ratio: 16 / 11; transform: translate3d(calc((1 - var(--p)) * var(--side) * var(--travel)), calc((1 - var(--p)) * -2.4cqw), 0); }
.meet__photo--project { grid-column: 6 / span 7; grid-row: 2; aspect-ratio: 16 / 11; margin-top: -6.2cqw; box-shadow: 0 0 0 10px var(--bg1); transform: translate3d(calc((1 - var(--p)) * var(--side) * -1 * var(--travel)), calc((1 - var(--p)) * 2.4cqw), 0); }

/* framed (theme-site.css): the second still rests on the first, so its gap is the page's colour, not a cut that would let the first show through */
/* where the second photograph rests on the lower corner of the first (wide screens), the first draws only its upper one */
@media (min-width: 1024px) {
  [data-frame] .meet__photo--investor.pframe { --pf-arm2: 0px; }
  [data-frame='line'] .meet__photo--investor.pframe { --pf-arm2: 100%; }
}
[data-frame] .meet__photo--project.pframe { --pf-t: var(--pf-w); -webkit-mask: none; mask: none; padding: var(--pf-g); background-color: var(--bg1); }
[data-frame] .meet__photo--project.pframe :deep(img) { border-radius: var(--pf-c); }

.meet__side { display: flex; flex-direction: column; align-items: flex-start; }
.meet__side--investor { grid-column: 8 / span 5; grid-row: 1; align-self: start; padding-top: 8px; }
.meet__side--project { grid-column: 1 / span 5; grid-row: 2; align-self: end; padding-bottom: 8px; }
.meet__title { font: 700 var(--fs-subtitle)/1.4 var(--fd); }
.meet__promise { margin: 6px 0 0; font: 600 var(--fs-lead)/1.7 var(--fb); color: var(--accent-text); }
.meet__text { margin: 8px 0 0; max-width: 30em; font: 400 var(--fs-desc)/1.8 var(--fb); color: var(--t2); text-wrap: pretty; }
.meet__points { width: 100%; margin: 18px 0 0; padding: 0; list-style: none; border-top: 1px solid rgb(var(--c-border)); }
.meet__points li { display: flex; align-items: center; gap: 12px; padding-block: 11px; border-bottom: 1px solid rgb(var(--c-border)); font: 500 var(--fs-body)/1.6 var(--fb); color: var(--fg); }
.meet__points li svg { flex: none; width: 18px; height: 18px; color: var(--accent-text); }
.meet__actions { width: 100%; margin-top: 24px; display: flex; flex-wrap: wrap; align-items: center; gap: 14px 26px; }

.meet__learn { margin-top: 64px; padding-top: 28px; border-top: 1px solid rgb(var(--c-border)); display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 24px; }
.meet__learn-title { font: 700 var(--fs-lead)/1.6 var(--fd); }
.meet__learn p { flex: 1 1 320px; margin: 0; font: 400 var(--fs-body)/1.75 var(--fb); color: var(--t2); }

@media (max-width: 1023px) {
  .meet { padding-block: 64px; }
  .meet__stage { --travel: 5cqw; margin-top: 30px; grid-template-columns: minmax(0, 1fr); row-gap: 0; }
  .meet__photo--investor, .meet__photo--project { grid-column: 1; grid-row: auto; aspect-ratio: 16 / 10; margin-top: 0; }
  .meet__photo--investor { }
  .meet__photo--project { margin-top: 56px; box-shadow: none; }
  .meet__side--investor, .meet__side--project { grid-column: 1; grid-row: auto; align-self: auto; padding: 26px 0 0; }
  .meet__learn { margin-top: 48px; }
}
@media (max-width: 767px) {
  .meet { padding-block: 56px; }
  .meet__actions .site-btn { width: 100%; }
}
</style>
