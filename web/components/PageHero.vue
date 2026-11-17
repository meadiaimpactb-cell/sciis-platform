<script setup lang="ts">
/**
 * Page hero of the inner public pages (design v4). With a photo — the page's default (`image`, utils/sitePhotos.ts) or
 * the one uploaded in admin → content (`photo`, wins) — it is a split hero: the label, title, lead and actions on the
 * start side, the photo on the end side in the emblem's leaf frame (two opposite quarter-circle corners) with the
 * teal arc and a sand dot; on phones the photo follows the text. Without a photo it keeps the centred v3 layout.
 * Slots: default = actions row · `bottom` = small print under the content · `chip` = a caption floating on the photo.
 */
import type { ContentImage } from '~/types/api'
import type { SitePhotoName } from '~/utils/sitePhotos'

defineProps<{ title: string; lead?: string; kicker?: string; image?: SitePhotoName; photo?: ContentImage | null }>()
</script>

<template>
  <section v-if="image || photo?.url" class="page-hero">
    <div class="page-hero__grid" aria-hidden="true" />
    <div class="container-x page-hero__inner">
      <div class="page-hero__copy">
        <SectionLabel v-if="kicker" pill>{{ kicker }}</SectionLabel>
        <h1 class="page-hero__title">{{ title }}</h1>
        <p v-if="lead" class="page-hero__lead">{{ lead }}</p>
        <div v-if="$slots.default" class="page-hero__actions"><slot /></div>
        <div v-if="$slots.bottom" class="page-hero__bottom"><slot name="bottom" /></div>
      </div>
      <div class="page-hero__media">
        <!-- the teal orbit around the leaf's large corner (drawn for the top-left corner, mirrored in Arabic) -->
        <svg class="page-hero__arc" viewBox="-3 -3 106 106" aria-hidden="true"><path d="M0 100A100 100 0 0 1 100 0" fill="none" stroke="var(--accent-hi)" stroke-width="3" stroke-linecap="round" vector-effect="non-scaling-stroke" /><circle cx="100" cy="0" r="2.6" fill="var(--sand)" /></svg>
        <div class="page-hero__frame">
          <SitePhoto :name="image" :image="photo" priority sizes="(min-width: 1024px) 560px, 100vw" />
        </div>
        <div v-if="$slots.chip" class="page-hero__chip"><slot name="chip" /></div>
      </div>
    </div>
  </section>

  <section v-else class="surface-hero">
    <OrbitBackdrop />
    <div class="container-x relative flex flex-col items-center text-center py-20 md:py-24">
      <SectionLabel v-if="kicker" pill>{{ kicker }}</SectionLabel>
      <h1 class="display text-ink text-balance max-w-4xl" :class="kicker ? 'mt-6' : ''">{{ title }}</h1>
      <p v-if="lead" class="lead mx-auto mt-6 max-w-3xl text-t2">{{ lead }}</p>
      <div v-if="$slots.default" class="mt-10 flex flex-wrap items-center justify-center gap-3"><slot /></div>
      <div v-if="$slots.bottom" class="w-full pt-12"><slot name="bottom" /></div>
    </div>
  </section>
</template>

<style scoped>
.page-hero {
  position: relative;
  overflow: hidden;
  background: var(--mesh);
  color: var(--fg);
  border-bottom: 1px solid rgba(var(--fg-rgb), 0.08);
}
/* faint dot grid fading towards the bottom */
.page-hero__grid {
  position: absolute;
  inset: 0;
  background-image: radial-gradient(rgba(var(--fg-rgb), 0.1) 1px, transparent 1px);
  background-size: 26px 26px;
  mask-image: linear-gradient(to bottom, #000 0%, transparent 85%);
  pointer-events: none;
}
.page-hero__inner {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr);
  align-items: center;
  gap: 56px;
  padding-block: 72px 80px;
}
.page-hero__copy { display: flex; flex-direction: column; align-items: flex-start; gap: 22px; }
.page-hero__title { font: 800 var(--fs-display)/1.35 var(--fd); color: var(--fg); margin: 0; max-width: 640px; }
.page-hero__lead { margin: 0; max-width: 560px; font: 400 var(--fs-lead)/1.85 var(--fb); color: var(--t2); }
.page-hero__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-top: 8px; }
.page-hero__bottom { width: 100%; padding-top: 12px; }

.page-hero__media { --leaf: 180px; position: relative; justify-self: end; width: 100%; max-width: 560px; }
/* the emblem's leaf: large quarter-circles on two opposite corners */
.page-hero__frame {
  position: relative;
  aspect-ratio: 5 / 4;
  overflow: hidden;
  border-start-start-radius: var(--leaf);
  border-end-end-radius: var(--leaf);
  border-start-end-radius: 28px;
  border-end-start-radius: 28px;
  background: rgba(var(--fg-rgb), 0.06);
  box-shadow: 0 40px 80px -40px rgba(var(--shadow-rgb), 0.7);
}
.page-hero__frame::after {
  content: '';
  position: absolute;
  inset: 0;
  border-radius: inherit;
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.12);
  pointer-events: none;
}
.page-hero__arc {
  position: absolute;
  z-index: 1;
  inset-inline-start: -16px;
  top: -16px;
  width: calc(var(--leaf) + 16px);
  height: calc(var(--leaf) + 16px);
  overflow: visible;
  pointer-events: none;
}
[dir='rtl'] .page-hero__arc { transform: scaleX(-1); }
.page-hero__chip {
  position: absolute;
  z-index: 2;
  inset-inline-start: -20px;
  bottom: 28px;
  max-width: 280px;
  padding: 14px 18px;
  border-radius: 18px;
  background: rgba(var(--bg1-rgb), 0.86);
  border: 1px solid rgba(var(--fg-rgb), 0.12);
  box-shadow: 0 24px 48px -24px rgba(var(--shadow-rgb), 0.8);
  backdrop-filter: blur(12px);
  font: 500 var(--fs-body)/1.6 var(--fb);
  color: var(--fg);
}

@media (max-width: 1023px) {
  .page-hero__inner { grid-template-columns: minmax(0, 1fr); gap: 40px; padding-block: 48px 56px; }
  .page-hero__media { --leaf: 120px; justify-self: stretch; max-width: none; }
  .page-hero__frame { aspect-ratio: 16 / 10; }
  .page-hero__chip { inset-inline-start: 12px; bottom: 12px; }
}
@media (max-width: 640px) {
  .page-hero__media { --leaf: 80px; }
  .page-hero__lead { font-size: var(--fs-desc); }
}
</style>
