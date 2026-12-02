<script setup lang="ts">
/**
 * Key figure card (design v5): label, a large value, an icon tile in the card's hue and a soft glow of the same hue.
 * With `to` the whole card is a link (it lifts on hover and ends with "view details").
 */
type Tone = 'default' | 'blue' | 'teal' | 'warning' | 'success' | 'danger' | 'violet' | 'sand' | 'sky' | 'rose'
const props = withDefaults(defineProps<{ label: string; value: string | number; hint?: string; tone?: Tone; to?: string; icon?: string }>(), { tone: 'default' })

const tones: Record<Tone, { value: string; tile: string; glow: string; icon: string }> = {
  default: { value: 'text-ink', tile: 'tile-navy', glow: 'bg-indigo', icon: 'chart' },
  blue: { value: 'text-indigo', tile: 'tile-navy', glow: 'bg-indigo', icon: 'inbox' },
  teal: { value: 'text-accent-text', tile: 'tile-teal', glow: 'bg-accent', icon: 'checkCircle' },
  warning: { value: 'text-warning', tile: 'tile-warning', glow: 'bg-warning', icon: 'clock' },
  success: { value: 'text-success', tile: 'tile-success', glow: 'bg-success', icon: 'trend' },
  danger: { value: 'text-danger', tile: 'tile-danger', glow: 'bg-danger', icon: 'alert' },
  violet: { value: 'text-violet', tile: 'tile-violet', glow: 'bg-violet', icon: 'star' },
  sand: { value: 'text-sand-text', tile: 'tile-sand', glow: 'bg-sand', icon: 'flag' },
  sky: { value: 'text-sky', tile: 'tile-sky', glow: 'bg-sky', icon: 'calendar' },
  rose: { value: 'text-rose', tile: 'tile-rose', glow: 'bg-rose', icon: 'heart' },
}
const look = computed(() => tones[props.tone] ?? tones.default)
const path = computed(() => uiIconPath(props.icon ?? look.value.icon))
</script>

<template>
  <component :is="to ? 'NuxtLink' : 'div'" :to="to ? $localePath(to) : undefined" class="card relative overflow-hidden p-5 flex flex-col animate-fade-up-fast" :class="to && 'card-hover kbd-focus'">
    <span class="pointer-events-none absolute -top-10 -end-10 h-28 w-28 rounded-full opacity-[0.14] blur-2xl" :class="look.glow" aria-hidden="true" />
    <div class="relative flex items-start justify-between gap-3">
      <div class="min-w-0">
        <span class="block text-sm font-medium text-t2">{{ label }}</span>
        <span class="mt-2 block font-display text-[2rem] leading-[2.5rem] font-bold num" :class="look.value">{{ value }}</span>
        <span v-if="hint" class="mt-1 block text-xs text-muted">{{ hint }}</span>
      </div>
      <span class="tile" :class="look.tile" aria-hidden="true">
        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path :d="path" /></svg>
      </span>
    </div>
    <span v-if="to" class="relative mt-4 inline-flex items-center gap-1.5 text-xs font-semibold text-accent-text">
      {{ $t('common.details') }}
      <svg class="h-3.5 w-3.5 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
    </span>
  </component>
</template>
