<script setup lang="ts">
/**
 * Page header of the portals (design v5): a navy brand banner — the section's icon, eyebrow, title, a one-line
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
      <SectionLabel v-if="eyebrow" class="mb-2">{{ eyebrow }}</SectionLabel>
      <h1 class="font-display text-2xl md:text-3xl font-bold text-ink">{{ title }}</h1>
      <p v-if="sub" class="text-desc text-muted mt-1.5 max-w-2xl">{{ sub }}</p>
    </div>
    <div v-if="$slots.actions" class="flex flex-wrap gap-2 shrink-0"><slot name="actions" /></div>
  </header>

  <header v-else data-theme="dark" class="brand-band page-banner mb-6 rounded-3xl px-5 py-6 sm:px-8 sm:py-7 shadow-lift">
    <!-- decoration: dotted grid, the emblem's arcs at the end edge -->
    <div class="pointer-events-none absolute inset-0 brand-grid opacity-70" aria-hidden="true" />
    <div class="pointer-events-none absolute -end-4 -bottom-12 opacity-[0.12] select-none" aria-hidden="true"><BrandMark :width="170" :framed="false" /></div>

    <div class="relative flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
      <div class="flex items-center gap-4 min-w-0">
        <span v-if="bannerIcon" class="tile tile-lg tile-solid-teal hidden sm:inline-flex" aria-hidden="true">
          <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path :d="bannerIcon" /></svg>
        </span>
        <div class="min-w-0">
          <SectionLabel v-if="eyebrow" class="mb-1">{{ eyebrow }}</SectionLabel>
          <h1 class="font-display text-2xl md:text-[1.875rem] md:leading-[2.625rem] font-bold text-ink">{{ title }}</h1>
          <p v-if="sub" class="mt-1 max-w-2xl text-[0.9375rem] leading-7 text-t2">{{ sub }}</p>
        </div>
      </div>
      <div v-if="$slots.actions" class="flex flex-wrap gap-2 shrink-0"><slot name="actions" /></div>
    </div>
  </header>
</template>

<style scoped>
.page-banner { animation: banner-in 0.35s ease-out both; }
@keyframes banner-in { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) { .page-banner { animation: none; } }
</style>
