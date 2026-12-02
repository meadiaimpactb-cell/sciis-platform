<script setup lang="ts">
/** Inline message box (design v5): a coloured start edge and an icon per tone — info, warning, danger, success. */
withDefaults(defineProps<{ tone?: 'info' | 'warning' | 'danger' | 'success'; title?: string }>(), { tone: 'info' })
const tones = {
  info: 'border-accent/35 border-s-accent bg-accent/[0.08]',
  warning: 'border-warning/35 border-s-warning bg-warning/[0.08]',
  danger: 'border-danger/35 border-s-danger bg-danger/[0.07]',
  success: 'border-success/35 border-s-success bg-success/[0.08]',
}
const tiles = { info: 'tile-teal', warning: 'tile-warning', danger: 'tile-danger', success: 'tile-success' }
const icons = { info: UI_ICONS.info, warning: UI_ICONS.alert, danger: UI_ICONS.xCircle, success: UI_ICONS.checkCircle }
</script>

<template>
  <div class="rounded-xl border border-s-4 px-4 py-3 text-sm flex gap-3" :class="tones[tone]" role="status">
    <span class="tile tile-sm !h-8 !w-8" :class="tiles[tone]" aria-hidden="true">
      <svg class="h-[1.125rem] w-[1.125rem]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path :d="icons[tone]" /></svg>
    </span>
    <div class="min-w-0 flex-1 self-center">
      <p v-if="title" class="font-semibold text-ink mb-0.5">{{ title }}</p>
      <div class="text-text leading-7"><slot /></div>
    </div>
  </div>
</template>
