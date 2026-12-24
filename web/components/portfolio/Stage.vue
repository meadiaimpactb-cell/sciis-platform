<script setup lang="ts">
/**
 * Home — «مشاريعنا»: the projects the council chose for the home page, on the night ground. One photograph at a time, and
 * the logos standing on its lower edge as white plates: picking one changes the photograph and the words beside it,
 * with the way into the project's own website; «كل المشاريع» leads to the full page. A tab list for the keyboard and
 * screen readers. All the words are in the page from the start, so nothing jumps when the project changes and search
 * engines read them all; the other photographs load once the section nears the screen.
 */
import type { PortfolioProject } from '~/types/api'

const props = defineProps<{ items: PortfolioProject[]; title: string; lead: string; cta: string }>()
const { t, locale } = useI18n()
const localePath = useLocalePath()
const { track } = useTrack()
const id = useId()
const active = ref(0)
const tabs = ref<HTMLButtonElement[]>([])
const rail = ref<HTMLElement | null>(null)
const root = ref<HTMLElement | null>(null)
const awake = ref(false) // the photographs of the other projects are fetched only when the section is near
useIntersectionObserver(root, ([e]) => { if (e?.isIntersecting) awake.value = true }, { rootMargin: '400px 0px' })
watch(() => props.items.length, (n) => { if (active.value >= n) active.value = 0 })

const pick = (i: number, focus = false) => {
  active.value = i
  const tab = tabs.value[i]
  const box = rail.value
  if (focus) tab?.focus({ preventScroll: true })
  // on a phone the plates are a strip: bring the chosen one to the middle, without moving the page
  if (tab && box && box.scrollWidth > box.clientWidth) {
    const a = tab.getBoundingClientRect(); const b = box.getBoundingClientRect()
    box.scrollBy({ left: a.left + a.width / 2 - (b.left + b.width / 2), behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
  }
}
const onKey = (e: KeyboardEvent) => {
  const n = props.items.length
  const fwd = locale.value === 'ar' ? 'ArrowLeft' : 'ArrowRight'
  const back = locale.value === 'ar' ? 'ArrowRight' : 'ArrowLeft'
  const next = e.key === fwd ? (active.value + 1) % n : e.key === back ? (active.value - 1 + n) % n : e.key === 'Home' ? 0 : e.key === 'End' ? n - 1 : -1
  if (next < 0) return
  e.preventDefault()
  pick(next, true)
}
const label = (p: PortfolioProject) => t('portfolio.visitOf', { name: p.name })
</script>

<template>
  <section ref="root" data-theme="dark" class="show" :aria-labelledby="`${id}-title`">
    <div class="site-wrap">
      <header v-reveal class="show__head">
        <div>
          <h2 :id="`${id}-title`" class="show__title">{{ title }}</h2>
          <p class="show__lead">{{ lead }}</p>
        </div>
        <NuxtLink :to="localePath('/portfolio')" class="site-btn site-btn--outline site-btn--lg kbd-focus show__all">{{ cta }}</NuxtLink>
      </header>

      <div class="show__stage">
        <div v-reveal.photo class="show__photos">
          <template v-for="(p, i) in items" :key="p.id">
            <img v-if="p.cover && (i === 0 || awake)" :src="p.cover.url" alt="" :width="p.cover.width ?? 1200" :height="p.cover.height ?? 800" loading="lazy" decoding="async" class="show__photo" :class="i === active && 'is-on'">
            <!-- a project without a photograph is led by its logo -->
            <div v-else-if="!p.cover" class="show__photo show__photo--logo" :class="i === active && 'is-on'"><PortfolioLogo :name="p.name" :logo="p.logo" class="show__big" /></div>
          </template>
        </div>
        <div class="show__panels">
          <article v-for="(p, i) in items" :id="`${id}-p${i}`" :key="p.id" role="tabpanel" :aria-labelledby="`${id}-t${i}`" class="show__panel" :class="i === active && 'is-on'">
            <p v-if="p.sector" class="show__sector">{{ p.sector }}</p>
            <h3 class="show__name">{{ p.name }}</h3>
            <p v-if="p.description ?? p.summary" class="show__text">{{ p.description ?? p.summary }}</p>
            <div class="show__foot">
              <template v-if="p.url">
                <a :href="p.url" target="_blank" rel="noopener" class="site-btn site-btn--primary site-btn--lg kbd-focus" :aria-label="label(p)" @click="track('project_opened', { project: p.slug })">{{ $t('portfolio.visit') }}</a>
                <bdi class="ltr show__host" aria-hidden="true">{{ p.host }}</bdi>
              </template>
              <span v-else-if="p.is_soon" class="show__soon">{{ $t('portfolio.soon') }}</span>
            </div>
          </article>
        </div>
        <div v-if="items.length > 1" ref="rail" v-reveal.group role="tablist" :aria-label="$t('landing.showcase.pick')" class="show__rail" :style="{ '--n': items.length }" @keydown="onKey">
          <button
            v-for="(p, i) in items" :id="`${id}-t${i}`" :key="p.id" :ref="(el) => { if (el) tabs[i] = el as HTMLButtonElement }" type="button" role="tab"
            :aria-selected="i === active" :aria-controls="`${id}-p${i}`" :aria-label="p.name" :tabindex="i === active ? 0 : -1" class="show__tab kbd-focus" :class="i === active && 'is-on'" @click="pick(i)"
          ><PortfolioLogo :name="p.name" :logo="p.logo" class="show__plate" /></button>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.show { background: var(--bg0); color: var(--fg); padding-block: 104px 96px; overflow: clip; }
.show__head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 20px 40px; }
.show__title { font: 700 var(--fs-title)/1.5 var(--fd); }
.show__lead { max-width: 36em; margin: 8px 0 0; font: 400 var(--fs-desc)/1.8 var(--fb); color: var(--t2); }
.show__all { border-color: rgba(var(--fg-rgb), 0.34); padding-inline: 24px; }

.show__stage { margin-top: 40px; display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 8fr); grid-template-rows: auto auto; }
/* the photograph stands at the far side, its inner corner cut by the emblem's quarter circle */
.show__photos { position: relative; grid-area: 1 / 2; min-height: 430px; overflow: hidden; border-radius: 18px; border-end-start-radius: 150px; background: rgba(var(--fg-rgb), 0.08); }
.show__photo { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: 0; transform: scale(1.05); transition: opacity 700ms cubic-bezier(0.22, 1, 0.36, 1), transform 1400ms cubic-bezier(0.22, 1, 0.36, 1); }
.show__photo.is-on { opacity: 1; transform: none; }
.show__photo--logo { display: grid; place-items: center; }
.show__big { --k: 150px; width: min(70%, 420px); height: 230px; border-radius: 18px; }

/* every project's words share one cell: the tallest keeps the height, so changing project moves nothing */
.show__panels { grid-area: 1 / 1; display: grid; align-items: start; padding-block: 8px 40px; padding-inline-end: 56px; }
.show__panel { grid-area: 1 / 1; opacity: 0; visibility: hidden; transform: translate3d(0, 14px, 0); transition: opacity 260ms ease-out, transform 260ms ease-out, visibility 0s 260ms; }
.show__panel.is-on { opacity: 1; visibility: visible; transform: none; transition: opacity 620ms cubic-bezier(0.22, 1, 0.36, 1) 120ms, transform 620ms cubic-bezier(0.22, 1, 0.36, 1) 120ms, visibility 0s; }
.show__sector { margin: 0; font: 400 14px/1.6 var(--fb); color: var(--t3); }
.show__name { margin-top: 4px; font: 700 24px/1.5 var(--fd); }
.show__text { margin: 12px 0 0; font: 400 var(--fs-desc)/1.85 var(--fb); color: var(--t2); text-wrap: pretty; }
.show__foot { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 20px; margin-top: 26px; }
.show__host { font: 400 14.5px/1.6 var(--fb); color: var(--t3); }
.show__soon { font: 500 15px/1.6 var(--fb); color: var(--sand-text); }

/* the plates stand on the lower edge of the photograph; the lit window of the banner marks the one on show */
.show__rail { position: relative; grid-area: 2 / 1 / 3 / 3; z-index: 1; display: grid; grid-template-columns: repeat(var(--n), minmax(0, 1fr)); gap: 14px; margin-top: -44px; }
.show__tab { position: relative; display: block; border-radius: 14px; }
.show__plate { --k: 74px; height: 112px; border-radius: 14px; opacity: 0.86; transition: opacity 300ms, transform 500ms cubic-bezier(0.22, 1, 0.36, 1); }
.show__tab.is-on .show__plate { opacity: 1; transform: translate3d(0, -12px, 0); }
.show__tab::after { content: ''; position: absolute; inset-inline-start: calc(50% - 7px); bottom: -8px; width: 14px; height: 12px; background: var(--sand); clip-path: polygon(50% 0, 100% 100%, 0 100%); opacity: 0; transform: translate3d(0, 6px, 0); transition: opacity 300ms, transform 500ms cubic-bezier(0.22, 1, 0.36, 1); }
.show__tab.is-on::after { opacity: 1; transform: none; }
@media (hover: hover) { .show__tab:hover .show__plate { opacity: 1; } .show__tab:not(.is-on):hover .show__plate { transform: translate3d(0, -6px, 0); } }

@media (max-width: 1023px) {
  .show { padding-block: 72px 64px; }
  .show__stage { grid-template-columns: minmax(0, 1fr); margin-top: 30px; }
  .show__photos { grid-area: 1 / 1; min-height: 0; aspect-ratio: 16 / 9; border-end-start-radius: 18px; border-start-end-radius: 90px; }
  .show__panels { grid-area: 3 / 1; padding: 30px 0 0; }
  .show__rail { grid-area: 2 / 1; padding-inline: 14px; gap: 10px; }
  .show__plate { --k: 56px; height: 88px; }
}
@media (max-width: 767px) {
  .show { padding-block: 56px; }
  .show__photos { aspect-ratio: 4 / 3; border-start-end-radius: 76px; }
  /* a strip that runs under the thumb, edge to edge */
  .show__rail { display: flex; margin-inline: -16px; padding: 14px 24px 14px; margin-top: -58px; overflow-x: auto; scroll-snap-type: x proximity; scrollbar-width: none; }
  .show__rail::-webkit-scrollbar { display: none; }
  .show__tab { flex: 0 0 132px; scroll-snap-align: center; }
  .show__plate { --k: 58px; }
  .show__panels { padding-top: 18px; }
  .show__name { font-size: 21px; }
  .show__text { font-size: var(--fs-body); }
  .show__head { flex-direction: column; align-items: flex-start; }
}
@media (max-width: 480px) { .show__foot .site-btn { flex: 1 1 100%; } }
@media (prefers-reduced-motion: reduce) { .show__photo, .show__panel, .show__plate, .show__tab::after { transition: none !important; } }
</style>
