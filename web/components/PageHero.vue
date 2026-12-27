<script setup lang="ts">
/**
 * Page hero of the inner public pages. With a photo — the page's default (`image`, utils/sitePhotos.ts) or the one
 * uploaded in admin → content (`photo`, wins) — a night banner, as on the home page: the photograph fills the far side and
 * melts into the navy where the title, lead and actions stand. On phones the photograph opens the page and melts
 * downwards into the words. Without a photo: the title on the page's highlight band.
 * Slots: default = actions row · `top` = breadcrumb · `bottom` = small print or figures · `media` = something else than a
 * photograph («مشاريعنا»: the moving wall of logos).
 */
import type { ContentImage } from '~/types/api'
import type { SitePhotoName } from '~/utils/sitePhotos'

const props = defineProps<{ title: string; lead?: string; image?: SitePhotoName; /** the page photo uploaded in admin → content; required, so a page cannot forget it (null = it has none) */ photo: ContentImage | null }>()
// the same entrance as the home banner: the headline comes up word by word, then the lead and the actions
const words = computed(() => props.title.split(/\s+/).filter(Boolean))
</script>

<template>
  <section class="page-hero" :class="(image || photo?.url || $slots.media) && 'page-hero--photo'" :data-theme="image || photo?.url || $slots.media ? 'dark' : undefined">
    <div v-if="image || photo?.url || $slots.media" class="page-hero__media" :class="$slots.media && 'page-hero__media--own'">
      <slot name="media"><SitePhoto :name="image" :image="photo" priority sizes="(min-width: 1024px) 70vw, 100vw" /></slot>
    </div>
    <div class="page-hero__copy" :style="{ '--n': Math.min(words.length, 10) }">
      <slot name="top" />
      <h1 class="page-hero__title"><template v-for="(w, i) in words" :key="i"><span class="page-hero__word"><span :style="{ '--i': Math.min(i, 10) }">{{ w }}</span></span>{{ ' ' }}</template></h1>
      <p v-if="lead" class="page-hero__lead">{{ lead }}</p>
      <div v-if="$slots.default" class="page-hero__actions"><slot /></div>
      <div v-if="$slots.bottom" class="page-hero__bottom"><slot name="bottom" /></div>
    </div>
  </section>
</template>

<style scoped>
.page-hero { position: relative; isolation: isolate; overflow: hidden; padding-inline: max(32px, calc((100% - 1200px) / 2)); background: var(--bg-footer); color: var(--fg); }
.page-hero--photo { display: flex; align-items: center; min-height: clamp(460px, 62svh, 580px); }
.page-hero__copy { padding-block: 56px; }
.page-hero--photo .page-hero__copy { width: min(100%, 560px); }
.page-hero__title { max-width: 18em; margin: 0; font: 700 clamp(25px, 3vw, 40px)/1.42 var(--fd); color: var(--fg); text-wrap: balance; }
.page-hero__lead { max-width: 36em; margin: 18px 0 0; font: 400 var(--fs-lead)/1.85 var(--fb); color: var(--t2); text-wrap: pretty; }
.page-hero__actions:empty { display: none; } /* every button switched off in admin → content */
.page-hero__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-top: 28px; }
.page-hero__bottom { margin-top: 24px; }

/* the photograph melts into the banner's navy on the side of the words */
.page-hero__media { position: absolute; z-index: -1; inset-block: 0; inset-inline-end: 0; width: 68%; overflow: hidden; --melt: transparent 0, rgb(0 0 0 / 0.1) 14%, rgb(0 0 0 / 0.5) 34%, #000 58%; animation: page-hero-fade 1100ms ease-out both; }
[dir='rtl'] .page-hero__media { mask-image: linear-gradient(to left, var(--melt)); }
[dir='ltr'] .page-hero__media { mask-image: linear-gradient(to right, var(--melt)); }
.page-hero__media > :deep(img) { animation: page-hero-settle 1900ms cubic-bezier(0.22, 1, 0.36, 1) both, page-hero-drift 24s ease-in-out 1900ms infinite alternate; }

/* entrance, once per page: words, lead, actions, while the photograph settles */
.page-hero__copy { --t0: calc(120ms + var(--n, 5) * 55ms); }
.page-hero__word { display: inline-block; clip-path: inset(-0.2em -0.15em -0.36em -0.15em); }
.page-hero__word > span { display: inline-block; animation: page-hero-word 900ms cubic-bezier(0.22, 1, 0.36, 1) both; animation-delay: calc(120ms + var(--i) * 55ms); }
.page-hero__lead, .page-hero__actions, .page-hero__bottom { animation: rise-in 850ms cubic-bezier(0.22, 1, 0.36, 1) both; animation-delay: var(--t0); }
.page-hero__actions { animation-delay: calc(var(--t0) + 110ms); }
.page-hero__bottom { animation-delay: calc(var(--t0) + 220ms); }
@keyframes page-hero-word { from { transform: translate3d(0, 118%, 0); } }
@keyframes page-hero-fade { from { opacity: 0; } }
@keyframes page-hero-settle { from { transform: scale(1.09); } }
@keyframes page-hero-drift { to { transform: scale(1.05); } }

@media (max-width: 1023px) {
  .page-hero--photo { display: block; min-height: 0; }
  .page-hero__media { position: relative; width: auto; height: clamp(250px, 58vw, 440px); margin-inline: -32px; }
  [dir] .page-hero__media { mask-image: linear-gradient(to bottom, #000 48%, transparent); }
  .page-hero__copy { padding-block: 40px; }
  .page-hero--photo .page-hero__copy { width: auto; margin-top: -44px; padding-block: 0 44px; }
}
@media (max-width: 640px) {
  .page-hero { padding-inline: 16px; }
  .page-hero__media { margin-inline: -16px; }
}
@media (prefers-reduced-motion: reduce) {
  .page-hero__media, .page-hero__media > :deep(img), .page-hero__word > span, .page-hero__lead, .page-hero__actions, .page-hero__bottom { animation: none; }
}
</style>
