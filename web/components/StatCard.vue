<script setup lang="ts">
/**
 * Key figure: the value first and largest, its label under it, a line of context. Only figures that call for attention
 * (warning, danger) take a colour, with their icon. With `to` the whole card is a link.
 */
type Tone = 'default' | 'blue' | 'teal' | 'warning' | 'success' | 'danger' | 'violet' | 'sand' | 'sky' | 'rose'
const props = withDefaults(defineProps<{ label: string; value: string | number; hint?: string; tone?: Tone; to?: string; icon?: string }>(), { tone: 'default' })

const ALERTS: Partial<Record<Tone, { color: string; icon: string }>> = { warning: { color: 'text-warning', icon: 'clock' }, danger: { color: 'text-danger', icon: 'alert' } }
const alert = computed(() => (Number(props.value) === 0 ? undefined : ALERTS[props.tone]))
</script>

<template>
  <component :is="to ? 'NuxtLink' : 'div'" :to="to ? $localePath(to) : undefined" class="card flex flex-col p-5" :class="to && 'card-hover kbd-focus'">
    <span class="flex items-center gap-2.5 font-sans text-[1.625rem] font-semibold leading-[2.5rem] num" :class="alert?.color ?? 'text-ink'">{{ value }}<UiIcon v-if="alert" :name="alert.icon" class="!h-5 !w-5" /></span>
    <span class="mt-1 block font-medium text-t2">{{ label }}</span>
    <span v-if="hint" class="mt-1 block text-sm text-muted">{{ hint }}</span>
  </component>
</template>
