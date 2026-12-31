<script setup lang="ts">
/**
 * The stage that opens an inner public page (design v10), the home page's first screen in a shorter form: night navy,
 * the page's photograph inside the council's frame (set in from the edges by `--fi`), the bar of the site floating
 * clear over it (SiteHeader, for a page marked `definePageMeta({ stage: true })`), and the title, lead and actions
 * standing on the side a line starts on. The photograph is the page's default (`image`, utils/sitePhotos.ts) or the one
 * uploaded in admin → content (`photo`, wins). Up to 1023 px the photograph keeps the upper part and sinks into the
 * navy under the words.
 * Slots: default = actions row · `top` = breadcrumb · `bottom` = small print or figures · `media` = something else than a
 * photograph («مشاريعنا»: the moving wall of logos).
 */
import type { ContentImage } from '~/types/api'
import type { SitePhotoName } from '~/utils/sitePhotos'

const props = defineProps<{ title: string; lead?: string; image?: SitePhotoName; /** the page photo uploaded in admin → content; required, so a page cannot forget it (null = it has none) */ photo: ContentImage | null }>()
// the same entrance as the home stage: the headline comes up word by word, then the lead and the actions
const words = computed(() => props.title.split(/\s+/).filter(Boolean))
const root = ref<HTMLElement | null>(null)
const away = ref(false)
// the photograph leans a few pixels away from the pointer, and its slow drift rests while the stage is off screen
usePointerDrift(root, { max: 10, onLive: (live) => { away.value = !live } })
// the bar floats over the stage only on a page that says so; without the mark the stage simply starts under the bar
const float = useRoute().meta.stage === true
if (import.meta.dev && !float) console.warn('[PageHero] this page opens on a stage: add definePageMeta({ stage: true }) so the bar of the site floats over it')
</script>

<template>
  <section ref="root" data-theme="dark" class="pstage" :class="[float && 'pstage--float', away && 'pstage--away']">
    <div v-if="image || photo?.url || $slots.media" class="pstage__film" :class="$slots.media && 'pstage__film--own'">
      <div class="pstage__media">
        <slot name="media"><SitePhoto :name="image" :image="photo" priority sizes="100vw" /></slot>
      </div>
      <i class="pstage__dusk" aria-hidden="true" />
      <i class="pstage__veil" aria-hidden="true" />
    </div>
    <i class="pstage__frame" aria-hidden="true" />
    <div class="site-wrap pstage__inner">
      <div class="pstage__copy" :style="{ '--n': Math.min(words.length, 10) }">
        <slot name="top" />
        <h1 class="pstage__title"><template v-for="(w, i) in words" :key="i"><span class="pstage__word"><span :style="{ '--i': Math.min(i, 10) }">{{ w }}</span></span>{{ ' ' }}</template></h1>
        <p v-if="lead" class="pstage__lead">{{ lead }}</p>
        <div v-if="$slots.default" class="pstage__actions"><slot /></div>
        <div v-if="$slots.bottom" class="pstage__bottom"><slot name="bottom" /></div>
      </div>
    </div>
  </section>
</template>

<style scoped>
/* `--fi` is the frame's margin, the same number the bar of the site goes by while it floats here (SiteHeader) and the
   home stage uses (pages/index.vue). `--bar` is the room the floating bar takes at the top. The navy is the stage's
   own quiet night (tokens.css `--stage`), not the brighter navy of the night theme. */
.pstage {
  --mx: 0; --my: 0; --fi: 16px; --bar: 0px; --c0: 220ms;
  --bg0: var(--stage); --bg0-rgb: var(--stage-rgb);
  position: relative; isolation: isolate; overflow: hidden; background: var(--bg0); color: var(--fg);
}
.pstage--float { --bar: 88px; }
/* its own navy under the picture, so the dusk never darkens an empty layer while a photo is still on its way */
.pstage__film { position: absolute; inset: 0; z-index: -1; background: var(--bg0); clip-path: inset(var(--fi)); animation: pstage-open-film 1100ms cubic-bezier(0.23, 1, 0.32, 1) both; }
.pstage__media { position: absolute; inset: -3% -18px; translate: calc(var(--mx) * 1px) calc(var(--my) * 1px); }
/* the photograph settles as the window opens, then breathes: a very slow push in and back */
.pstage__media > :deep(img) { animation: pstage-settle 1900ms cubic-bezier(0.22, 1, 0.36, 1) both, pstage-drift 26s ease-in-out 1900ms infinite alternate; }
.pstage--away .pstage__media > :deep(img) { animation-play-state: paused; }
/* dusk: the picture opens a shade darker and comes up to its own light as the words arrive. The shade is a grey
   with only a breath of blue, and none of it stays: a photograph keeps its own colours, it is never tinted blue. */
.pstage__dusk { position: absolute; inset: 0; background: #8d91a6; mix-blend-mode: multiply; opacity: 0; pointer-events: none; animation: pstage-dusk 2400ms cubic-bezier(0.37, 0, 0.63, 1) 140ms backwards; }
/* three veils of the night navy keep the words readable whatever photo is used: one under the bar of the site
   (measured in the bar's own pixels, so it holds on a short stage as on a tall one), one rising from the lower edge,
   one coming from the side where the text sits */
.pstage { --veil-top: linear-gradient(to bottom, rgba(var(--bg0-rgb), 0.9), rgba(var(--bg0-rgb), 0.72) calc(var(--bar) + 6px), rgba(var(--bg0-rgb), 0) calc(var(--bar) + 150px)); }
.pstage__veil {
  position: absolute; inset: 0; pointer-events: none;
  background:
    var(--veil-top),
    linear-gradient(to top, rgba(var(--bg0-rgb), 0.9) 2%, rgba(var(--bg0-rgb), 0.5) 22%, rgba(var(--bg0-rgb), 0) 46%),
    var(--stage-side);
}
[dir='rtl'] .pstage { --stage-side: linear-gradient(to left, rgba(var(--bg0-rgb), 0.95), rgba(var(--bg0-rgb), 0.86) 26%, rgba(var(--bg0-rgb), 0.5) 48%, rgba(var(--bg0-rgb), 0) 68%); }
[dir='ltr'] .pstage { --stage-side: linear-gradient(to right, rgba(var(--bg0-rgb), 0.95), rgba(var(--bg0-rgb), 0.86) 26%, rgba(var(--bg0-rgb), 0.5) 48%, rgba(var(--bg0-rgb), 0) 68%); }
.pstage__frame { position: absolute; inset: var(--fi); pointer-events: none; box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.24); animation: pstage-open-frame 1100ms cubic-bezier(0.23, 1, 0.32, 1) both; }

/* the words take the pointer, the room around them leaves it to what is behind (the wall's pause button) */
.pstage__inner { pointer-events: none; }
.pstage__copy { pointer-events: auto; }
.pstage__inner { position: relative; display: flex; flex-direction: column; justify-content: flex-end; min-height: clamp(520px, 74svh, 700px); padding-top: calc(var(--bar) + 64px); padding-bottom: calc(var(--fi) + 52px); }
/* the words stop before the middle of the screen, where the side veil thins out (a 1024 px laptop as a wide desk) */
.pstage__copy { width: min(100%, 600px, 46vw); }
/* no photograph and nothing in its place: the words alone, without the empty height of a picture */
.pstage:not(:has(.pstage__film)) .pstage__inner { min-height: 0; padding-top: calc(var(--bar) + 84px); }
.pstage__title { max-width: 18em; margin: 0; font: 700 clamp(25px, 3vw, 40px)/1.42 var(--fd); color: var(--fg); text-wrap: balance; }
.pstage__lead { max-width: 34em; margin: 18px 0 0; font: 400 var(--fs-lead)/1.85 var(--fb); color: var(--t2); text-wrap: pretty; }
.pstage__actions:empty { display: none; } /* every button switched off in admin → content */
.pstage__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-top: 28px; }
.pstage__bottom { margin-top: 24px; }
/* the way back above the title (a category of opportunities) stands on a photograph: the lighter of the two quiet inks */
.pstage__copy :deep(.crumbs) { color: var(--t2); }

/* A stage without a photograph of its own («مشاريعنا»: the wall of logos): it keeps the far side and melts into the
   navy on the side of the words; no dusk and no veils over it. */
.pstage__film--own .pstage__media { inset: 0; inset-inline-start: auto; width: 66%; translate: none; --melt: transparent 0, rgb(0 0 0 / 0.1) 14%, rgb(0 0 0 / 0.5) 34%, #000 58%; }
[dir='rtl'] .pstage__film--own .pstage__media { mask-image: linear-gradient(to left, var(--melt)); }
[dir='ltr'] .pstage__film--own .pstage__media { mask-image: linear-gradient(to right, var(--melt)); }
.pstage__film--own .pstage__dusk { display: none; }
.pstage__film--own :deep(.pwall__pause) { inset-inline-end: calc(var(--fi) + 14px); bottom: calc(var(--fi) + 14px); }
.pstage__film--own .pstage__veil { background: var(--veil-top); }

/* One arrival, once per page: the window opens to its frame, the headline comes up word by word, then the lead and
   the actions. */
.pstage__copy { --t0: calc(var(--c0) + var(--n, 5) * 55ms); }
.pstage__word { display: inline-block; clip-path: inset(-0.2em -0.15em -0.36em -0.15em); }
.pstage__word > span { display: inline-block; animation: pstage-word 900ms cubic-bezier(0.22, 1, 0.36, 1) both; animation-delay: calc(var(--c0) + var(--i) * 55ms); }
.pstage__lead, .pstage__actions, .pstage__bottom { animation: rise-in 850ms cubic-bezier(0.22, 1, 0.36, 1) both; animation-delay: var(--t0); }
.pstage__actions { animation-delay: calc(var(--t0) + 110ms); }
.pstage__bottom { animation-delay: calc(var(--t0) + 220ms); }
/* far enough down that no mark above a letter (a hamza) shows through the line's window while the word waits */
@keyframes pstage-word { from { transform: translate3d(0, 150%, 0); } }
@keyframes pstage-open-film { from { clip-path: inset(calc(var(--fi) + 20px) calc(var(--fi) + 30px)); } }
@keyframes pstage-open-frame { from { inset: calc(var(--fi) + 20px) calc(var(--fi) + 30px); opacity: 0; } }
@keyframes pstage-settle { from { scale: 1.07; } }
@keyframes pstage-drift { to { scale: 1.06; translate: -0.9% -0.7%; } }
@keyframes pstage-dusk { from { opacity: 1; } }

/* A tablet or a phone held upright: the photograph keeps the upper part of the stage and sinks into the navy under
   the words. `--film` is how tall it stands. */
@media (max-width: 1023px) {
  .pstage { --fi: 10px; --film: clamp(300px, 50svh, 460px); }
  .pstage--float { --bar: 74px; }
  .pstage__media { inset: -2% -16px auto; height: var(--film); }
  .pstage__veil, [dir] .pstage__veil {
    background:
      var(--veil-top),
      linear-gradient(to bottom, rgba(var(--bg0-rgb), 0) 0, rgba(var(--bg0-rgb), 0) calc(var(--film) * 0.46), rgba(var(--bg0-rgb), 0.74) calc(var(--film) * 0.74), rgba(var(--bg0-rgb), 1) calc(var(--film) * 0.97));
  }
  .pstage__inner { min-height: 0; padding-top: calc(var(--film) * 0.7); padding-bottom: calc(var(--fi) + 38px); }
  .pstage:not(:has(.pstage__film)) .pstage__inner { padding-top: calc(var(--bar) + 52px); }
  .pstage__copy { width: 100%; max-width: 640px; }
  [dir] .pstage__film--own .pstage__media { inset: 0 0 auto; width: auto; height: var(--film); mask-image: linear-gradient(to bottom, #000 46%, transparent 96%); }
  .pstage__film--own .pstage__veil { background: var(--veil-top); }
  /* the wall's pause button stands under the floating bar, where a finger reaches it, not behind it */
  .pstage__film--own :deep(.pwall__pause) { top: calc(var(--bar) + 12px); bottom: auto; inset-inline-end: calc(var(--fi) + 8px); }
}
@media (max-width: 640px) {
  .pstage { --film: clamp(250px, 40svh, 330px); }
  .pstage__inner { padding-inline: 24px; }
  .pstage__lead { margin-top: 14px; }
  .pstage__actions { margin-top: 24px; }
}
@media (prefers-reduced-motion: reduce) {
  .pstage__film, .pstage__frame, .pstage__media > :deep(img), .pstage__dusk, .pstage__word > span, .pstage__lead, .pstage__actions, .pstage__bottom { animation: none; }
}
</style>
