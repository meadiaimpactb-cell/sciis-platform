<script setup lang="ts">
/**
 * Page hero of the inner public pages (design v7). With a photo — the page's default (`image`, utils/sitePhotos.ts) or
 * the one uploaded in admin → content (`photo`, wins) — the title, lead and actions stand on the 1200 px measure at the
 * start and the photograph runs to the edge of the screen in the emblem's arc (EmblemWindow). Without a photo: the
 * title on the page's highlight band with the pale arcs.
 * Slots: default = actions row · `bottom` = small print under the content · `media` = something else than a photograph
 * inside the arc («مشاريعنا»: the wall of logos).
 */
import type { ContentImage } from '~/types/api'
import type { SitePhotoName } from '~/utils/sitePhotos'

const props = defineProps<{ title: string; lead?: string; image?: SitePhotoName; photo?: ContentImage | null }>()
// the same entrance as the home banner: the headline comes up word by word, then the lead and the actions
const words = computed(() => props.title.split(/\s+/).filter(Boolean))
</script>

<template>
  <section class="page-hero" :class="(image || photo?.url || $slots.media) && 'page-hero--photo'">
    <OrbitBackdrop v-if="!image && !photo?.url && !$slots.media" />
    <div class="page-hero__copy" :style="{ '--n': Math.min(words.length, 10) }">
      <h1 class="page-hero__title"><template v-for="(w, i) in words" :key="i"><span class="page-hero__word"><span :style="{ '--i': Math.min(i, 10) }">{{ w }}</span></span>{{ ' ' }}</template></h1>
      <p v-if="lead" class="page-hero__lead">{{ lead }}</p>
      <div v-if="$slots.default" class="page-hero__actions"><slot /></div>
      <div v-if="$slots.bottom" class="page-hero__bottom"><slot name="bottom" /></div>
    </div>
    <div v-if="image || photo?.url || $slots.media" class="page-hero__media">
      <EmblemWindow edge><slot name="media"><SitePhoto :name="image" :image="photo" priority sizes="(min-width: 1024px) 60vw, 110vw" /></slot></EmblemWindow>
    </div>
  </section>
</template>

<style scoped>
.page-hero {
  position: relative;
  overflow: hidden;
  padding-inline: max(32px, calc((100% - 1200px) / 2));
  background: var(--bg-footer);
  color: var(--fg);
}
.page-hero--photo {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 43%);
  gap: clamp(32px, 5vw, 72px);
  min-height: 440px;
  padding-inline-end: 0;
}
.page-hero__copy { position: relative; align-self: center; padding-block: 56px; }
.page-hero__title { max-width: 18em; margin: 0; font: 700 clamp(24px, 2.8vw, 36px)/1.45 var(--fd); color: var(--fg); text-wrap: balance; }
.page-hero__lead { max-width: 36em; margin: 18px 0 0; font: 400 var(--fs-lead)/1.85 var(--fb); color: var(--t2); }
.page-hero__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-top: 28px; }
.page-hero__bottom { margin-top: 22px; }
.page-hero__media { min-height: inherit; --r: clamp(120px, 20vw, 290px); }
[dir='rtl'] .page-hero__media { padding-bottom: 24px; }
[dir='ltr'] .page-hero__media { padding-top: 24px; }

/* entrance, once per page: words, lead, actions; the photograph settles inside its arc and the ring closes on it */
.page-hero__copy { --t0: calc(120ms + var(--n, 5) * 55ms); }
.page-hero__word { display: inline-block; clip-path: inset(-0.2em -0.15em -0.36em -0.15em); }
.page-hero__word > span { display: inline-block; animation: page-hero-word 900ms cubic-bezier(0.22, 1, 0.36, 1) both; animation-delay: calc(120ms + var(--i) * 55ms); }
.page-hero__lead, .page-hero__actions, .page-hero__bottom { animation: rise-in 850ms cubic-bezier(0.22, 1, 0.36, 1) both; animation-delay: var(--t0); }
.page-hero__actions { animation-delay: calc(var(--t0) + 110ms); }
.page-hero__bottom { animation-delay: calc(var(--t0) + 220ms); }
.page-hero__media :deep(.ewin__photo) { animation: page-hero-photo 1200ms cubic-bezier(0.22, 1, 0.36, 1) both; }
.page-hero__media :deep(.ewin__photo > img) { animation: unveil-in 1800ms cubic-bezier(0.22, 1, 0.36, 1) both, page-hero-drift 24s ease-in-out 1800ms infinite alternate; }
.page-hero__media :deep(.ewin__ring) { animation: page-hero-ring 1100ms cubic-bezier(0.22, 1, 0.36, 1) 380ms both; }
[dir='rtl'] .page-hero__media :deep(.ewin__ring) { transform-origin: left top; }
[dir='ltr'] .page-hero__media :deep(.ewin__ring) { transform-origin: right bottom; }
@keyframes page-hero-word { from { transform: translate3d(0, 118%, 0); } }
@keyframes page-hero-photo { from { opacity: 0; transform: translate3d(0, 28px, 0); } }
@keyframes page-hero-ring { from { opacity: 0; transform: scale(0.82); } }
@keyframes page-hero-drift { to { transform: scale(1.06); } }
@media (prefers-reduced-motion: reduce) {
  .page-hero__word > span, .page-hero__lead, .page-hero__actions, .page-hero__bottom, .page-hero__media :deep(.ewin__photo), .page-hero__media :deep(.ewin__photo > img), .page-hero__media :deep(.ewin__ring) { animation: none; }
}

@media (max-width: 1023px) {
  .page-hero--photo { grid-template-columns: minmax(0, 1fr); gap: 0; min-height: 0; padding-inline: 0; }
  .page-hero__media { order: -1; height: clamp(200px, 38vw, 360px); min-height: 0; padding-block: 0 !important; }
  .page-hero__copy { padding-block: 40px; }
  .page-hero--photo .page-hero__copy { padding: 26px 32px 40px; }
}
@media (max-width: 640px) {
  .page-hero { padding-inline: 16px; }
  .page-hero--photo { padding-inline: 0; }
  .page-hero--photo .page-hero__copy { padding-inline: 16px; }
}
</style>
