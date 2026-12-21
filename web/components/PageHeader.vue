<script setup lang="ts">
/**
 * Page header of the portals (design v5): a navy banner — the section's icon, title, a one-line
 * description and the page actions — so every section opens with a clear, recognisable title.
 *
 * The banner is a dark island (`data-theme="dark"`): text and buttons inside read the dark token set in both themes.
 * The icon defaults to the active sidebar item's (provided by layouts/portal.vue), so each page carries the same
 * symbol as its menu entry. `plain` keeps the text-only header for pages that already open with their own hero.
 */
const props = defineProps<{ title: string; sub?: string; eyebrow?: string; icon?: string; plain?: boolean }>()
const sectionIcon = inject<Ref<string | undefined> | undefined>('portal-section-icon', undefined)
const bannerIcon = computed(() => uiIconPath(props.icon) ?? sectionIcon?.value)
</script>

<template>
  <header v-if="plain" class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between mb-6">
    <div class="min-w-0">
      <p v-if="eyebrow" class="mb-1 text-[0.9375rem] text-t2">{{ eyebrow }}</p>
      <h1 class="font-display text-2xl md:text-3xl font-bold text-ink">{{ title }}</h1>
      <p v-if="sub" class="text-desc text-muted mt-1.5 max-w-2xl">{{ sub }}</p>
    </div>
    <div v-if="$slots.actions" class="flex flex-wrap gap-2 shrink-0"><slot name="actions" /></div>
  </header>

  <header v-else data-theme="dark" class="brand-band page-banner mb-6 rounded-[22px] px-5 py-6 sm:px-8 sm:py-7">
    <span class="page-banner__arc" aria-hidden="true" />

    <div class="relative flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
      <div class="flex items-center gap-4 min-w-0">
        <span v-if="bannerIcon" class="tile tile-lg tile-teal !hidden sm:!inline-flex" aria-hidden="true">
          <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path :d="bannerIcon" /></svg>
        </span>
        <div class="min-w-0">
          <p v-if="eyebrow" class="mb-1 text-[0.9375rem] text-t2">{{ eyebrow }}</p>
          <h1 class="font-display text-2xl md:leading-[2.2rem] font-bold text-ink">{{ title }}</h1>
          <p v-if="sub" class="mt-1 max-w-2xl text-[0.9375rem] leading-7 text-t2">{{ sub }}</p>
        </div>
      </div>
      <!-- the actions stand clear of the arc in the end corner -->
      <div v-if="$slots.actions" class="flex flex-wrap gap-2 shrink-0 sm:pe-28"><slot name="actions" /></div>
    </div>
  </header>
</template>

<style scoped>
/* the emblem's lower arc closing the banner's end corner */
.page-banner__arc { position: absolute; inset-inline-end: 0; bottom: 0; width: 150px; height: 150px; border: 0 solid var(--scii-teal); pointer-events: none; }
[dir='ltr'] .page-banner__arc { border-width: 0 14px 14px 0; border-radius: 0 0 150px; }
[dir='rtl'] .page-banner__arc { border-width: 0 0 14px 14px; border-radius: 0 0 0 150px; }
/* a short, quiet arrival: the title settles and the arc closes the corner (work screens stay calm) */
.page-banner > .relative { animation: rise-in 520ms cubic-bezier(0.22, 1, 0.36, 1) both; }
.page-banner__arc { animation: page-banner-arc 800ms cubic-bezier(0.22, 1, 0.36, 1) 120ms both; }
[dir='ltr'] .page-banner__arc { transform-origin: right bottom; }
[dir='rtl'] .page-banner__arc { transform-origin: left bottom; }
@keyframes page-banner-arc { from { opacity: 0; transform: scale(0.6); } }
@media (prefers-reduced-motion: reduce) { .page-banner > .relative, .page-banner__arc { animation: none; } }
@media (max-width: 639px) { .page-banner__arc { width: 72px; height: 72px; } [dir] .page-banner__arc { border-width: 0; } [dir='ltr'] .page-banner__arc { border-width: 0 8px 8px 0; } [dir='rtl'] .page-banner__arc { border-width: 0 0 8px 8px; } }
</style>
