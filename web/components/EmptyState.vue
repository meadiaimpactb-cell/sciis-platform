<script setup lang="ts">
/**
 * Empty / no-result state: the subject's icon on a quiet ground, a title that says what is missing, a line on
 * what to do next and an optional action. `icon` takes a UI_ICONS key or a path (or use the `icon` slot).
 */
const props = withDefaults(defineProps<{ title?: string; text?: string; compact?: boolean; icon?: string }>(), { compact: false })
const path = computed(() => uiIconPath(props.icon ?? 'folder'))
</script>

<template>
  <div class="flex flex-col items-center justify-center rounded-2xl border border-border bg-surface text-center" :class="compact ? 'p-6' : 'px-4 py-12 sm:px-6'">
    <div class="empty-mark" :class="compact && 'empty-mark--sm'" aria-hidden="true">
      <slot name="icon"><svg class="empty-mark__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path :d="path" /></svg></slot>
    </div>
    <p class="mt-5 font-display text-lg font-bold text-ink">{{ title ?? $t('components.empty.default') }}</p>
    <p v-if="text" class="mt-1.5 max-w-md leading-7 text-muted">{{ text }}</p>
    <div v-if="$slots.default" class="mt-5"><slot /></div>
  </div>
</template>

<style scoped>
.empty-mark { display: grid; place-items: center; width: 76px; height: 76px; border-radius: 24px; background: rgba(var(--accent-rgb), 0.14); color: var(--accent-text); }
.empty-mark--sm { width: 56px; height: 56px; border-radius: 18px; }
.empty-mark__icon, .empty-mark :slotted(svg) { width: 36%; height: 36%; }
</style>
