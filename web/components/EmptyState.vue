<script setup lang="ts">
/**
 * Empty / no-result state: the emblem's two arcs around the subject's icon, a title that says what is missing, a line on
 * what to do next and an optional action. `icon` takes a UI_ICONS key or a path (or use the `icon` slot).
 */
const props = withDefaults(defineProps<{ title?: string; text?: string; compact?: boolean; icon?: string }>(), { compact: false })
const path = computed(() => uiIconPath(props.icon ?? 'folder'))
</script>

<template>
  <div class="flex flex-col items-center justify-center rounded-2xl border border-border bg-surface text-center" :class="compact ? 'p-6' : 'px-4 py-12 sm:px-6'">
    <div class="empty-mark" :class="compact && 'empty-mark--sm'" aria-hidden="true">
      <svg class="empty-mark__arcs" viewBox="0 0 100 100"><path d="M52 0A52 52 0 0 0 0 52H13A39 39 0 0 1 52 13Z" fill="rgba(var(--accent-rgb), 0.75)" /><path d="M48 100A52 52 0 0 0 100 48H87A39 39 0 0 1 48 87Z" fill="rgba(var(--fg-rgb), 0.18)" /></svg>
      <slot name="icon"><svg class="empty-mark__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path :d="path" /></svg></slot>
    </div>
    <p class="mt-5 font-display text-lg font-bold text-ink">{{ title ?? $t('components.empty.default') }}</p>
    <p v-if="text" class="mt-1.5 max-w-md leading-7 text-muted">{{ text }}</p>
    <div v-if="$slots.default" class="mt-5"><slot /></div>
  </div>
</template>

<style scoped>
.empty-mark { position: relative; display: grid; place-items: center; width: 84px; height: 84px; color: rgb(var(--c-ink)); }
.empty-mark--sm { width: 60px; height: 60px; }
.empty-mark__arcs { position: absolute; inset: 0; width: 100%; height: 100%; }
.empty-mark__icon, .empty-mark :slotted(svg) { width: 36%; height: 36%; }
</style>
