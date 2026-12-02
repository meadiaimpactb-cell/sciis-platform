<script setup lang="ts">
/**
 * Empty / no-result state (design v5): an icon in a glowing teal disc, a title that says what is missing, a line on
 * what to do next and an optional action. `icon` takes a UI_ICONS key or a path (or use the `icon` slot).
 */
const props = withDefaults(defineProps<{ title?: string; text?: string; compact?: boolean; icon?: string }>(), { compact: false })
const path = computed(() => uiIconPath(props.icon ?? 'folder'))
</script>

<template>
  <div class="flex flex-col items-center justify-center text-center rounded-2xl border border-dashed border-ink/20 bg-surface/60" :class="compact ? 'p-6' : 'px-6 py-12'">
    <div class="relative mb-4" aria-hidden="true">
      <span class="absolute inset-0 rounded-full bg-accent/25 blur-xl" />
      <span class="relative flex items-center justify-center rounded-full bg-grad-teal text-on-accent shadow-[0_14px_30px_-14px_rgba(88,180,168,1)] ring-8 ring-accent/10" :class="compact ? 'h-12 w-12' : 'h-16 w-16'">
        <slot name="icon">
          <svg :class="compact ? 'h-6 w-6' : 'h-8 w-8'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path :d="path" /></svg>
        </slot>
      </span>
    </div>
    <p class="font-display text-lg font-bold text-ink">{{ title ?? $t('components.empty.default') }}</p>
    <p v-if="text" class="text-sm text-muted mt-1.5 max-w-md leading-7">{{ text }}</p>
    <div v-if="$slots.default" class="mt-5"><slot /></div>
  </div>
</template>
