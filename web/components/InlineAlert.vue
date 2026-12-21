<script setup lang="ts">
/** Inline message box (design v5): a tinted field and an icon per tone — info, warning, danger, success. */
withDefaults(defineProps<{ tone?: 'info' | 'warning' | 'danger' | 'success'; title?: string }>(), { tone: 'info' })
const tones = {
  info: 'border-accent/35 bg-accent/[0.08]',
  warning: 'border-warning/35 bg-warning/[0.08]',
  danger: 'border-danger/35 bg-danger/[0.07]',
  success: 'border-success/35 bg-success/[0.08]',
}
const tiles = { info: 'text-accent-text', warning: 'text-warning', danger: 'text-danger', success: 'text-success' }
const icons = { info: UI_ICONS.info, warning: UI_ICONS.alert, danger: UI_ICONS.xCircle, success: UI_ICONS.checkCircle }
</script>

<template>
  <div class="rounded-xl border px-4 py-3 text-sm flex gap-3" :class="tones[tone]" role="status">
    <span class="mt-0.5 shrink-0" :class="tiles[tone]" aria-hidden="true">
      <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path :d="icons[tone]" /></svg>
    </span>
    <div class="min-w-0 flex-1">
      <p v-if="title" class="font-semibold text-ink mb-0.5">{{ title }}</p>
      <div class="text-text leading-7"><slot /></div>
    </div>
  </div>
</template>
