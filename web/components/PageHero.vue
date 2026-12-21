<script setup lang="ts">
/**
 * Page hero of the inner public pages (design v7). With a photo — the page's default (`image`, utils/sitePhotos.ts) or
 * the one uploaded in admin → content (`photo`, wins) — the title, lead and actions stand on the 1200 px measure at the
 * start and the photograph runs to the edge of the screen in the emblem's arc (EmblemWindow). Without a photo: the
 * title on the page's highlight band with the pale arcs.
 * Slots: default = actions row · `bottom` = small print under the content.
 */
import type { ContentImage } from '~/types/api'
import type { SitePhotoName } from '~/utils/sitePhotos'

defineProps<{ title: string; lead?: string; image?: SitePhotoName; photo?: ContentImage | null }>()
</script>

<template>
  <section class="page-hero" :class="(image || photo?.url) && 'page-hero--photo'">
    <OrbitBackdrop v-if="!image && !photo?.url" />
    <div class="page-hero__copy">
      <h1 class="page-hero__title">{{ title }}</h1>
      <p v-if="lead" class="page-hero__lead">{{ lead }}</p>
      <div v-if="$slots.default" class="page-hero__actions"><slot /></div>
      <div v-if="$slots.bottom" class="page-hero__bottom"><slot name="bottom" /></div>
    </div>
    <div v-if="image || photo?.url" class="page-hero__media">
      <EmblemWindow edge><SitePhoto :name="image" :image="photo" priority sizes="(min-width: 1024px) 60vw, 110vw" /></EmblemWindow>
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
