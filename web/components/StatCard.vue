<script setup lang="ts">
/**
 * Key figure: the value first and largest, its label under it, a line of context. Only figures that call for attention
 * (warning, danger) take a colour, with their icon. With `to` the whole card is a link. A numeric figure counts up to
 * its value when the card appears and when the value changes (not with reduced motion, not while hydrating).
 */
type Tone = 'default' | 'blue' | 'teal' | 'warning' | 'success' | 'danger' | 'violet' | 'sand' | 'sky' | 'rose'
// a component chosen at run time is not found by its name alone: with the bare name the card was drawn as a dead box
const Link = resolveComponent('NuxtLink')
const props = withDefaults(defineProps<{ label: string; value: string | number; hint?: string; tone?: Tone; to?: string; icon?: string }>(), { tone: 'default' })

const ALERTS: Partial<Record<Tone, { color: string; icon: string }>> = { warning: { color: 'text-warning', icon: 'clock' }, danger: { color: 'text-danger', icon: 'alert' } }
const alert = computed(() => (Number(props.value) === 0 ? undefined : ALERTS[props.tone]))

const shown = ref<string | number>(props.value)
const hydrating = !!useNuxtApp().isHydrating
let frame = 0
function count(from: number, to: number) {
  cancelAnimationFrame(frame)
  if (from === to || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { shown.value = to; return }
  const decimals = (String(to).split('.')[1] ?? '').length
  const start = performance.now()
  const tick = (now: number) => {
    const k = Math.min(1, (now - start) / 650)
    shown.value = k < 1 ? (from + (to - from) * (1 - (1 - k) ** 3)).toFixed(decimals) : to
    if (k < 1) frame = requestAnimationFrame(tick)
  }
  shown.value = from.toFixed(decimals)
  frame = requestAnimationFrame(tick)
}
onMounted(() => { if (!hydrating && typeof props.value === 'number') count(0, props.value) })
watch(() => props.value, (to, from) => { if (typeof to === 'number' && typeof from === 'number') count(from, to); else { cancelAnimationFrame(frame); shown.value = to } })
onBeforeUnmount(() => cancelAnimationFrame(frame))
</script>

<template>
  <component :is="to ? Link : 'div'" :to="to ? $localePath(to) : undefined" class="card flex flex-col p-5" :class="to && 'card-hover kbd-focus'">
    <span class="flex items-center gap-2.5 font-sans text-[1.625rem] font-semibold leading-[2.5rem] num" :class="alert?.color ?? 'text-ink'">{{ shown }}<UiIcon v-if="alert" :name="alert.icon" class="!h-5 !w-5" /></span>
    <span class="mt-1 block font-medium text-t2">{{ label }}</span>
    <span v-if="hint" class="mt-1 block text-sm text-muted">{{ hint }}</span>
  </component>
</template>
