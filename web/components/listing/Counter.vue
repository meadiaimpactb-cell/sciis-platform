<script setup lang="ts">
/** One counter of a directory head. Numbers count up once when they first appear (not with reduced motion). */
const props = withDefaults(defineProps<{ label: string, value: number | null | undefined, money?: boolean }>(), { money: false })
const { number } = useFormat()
const shown = ref(props.value ?? 0)
onMounted(() => {
  const to = props.value ?? 0
  if (to < 2 || matchMedia('(prefers-reduced-motion: reduce)').matches) return
  const start = performance.now()
  const tick = (n: number) => {
    const k = Math.min(1, (n - start) / 700)
    shown.value = Math.round((props.value ?? 0) * (1 - (1 - k) ** 3))
    if (k < 1) requestAnimationFrame(tick)
  }
  requestAnimationFrame(tick)
})
watch(() => props.value, (v) => { shown.value = v ?? 0 })
</script>

<template>
  <div class="dir-count"><dt>{{ label }}</dt><dd><Money v-if="money" :value="shown" /><span v-else class="num">{{ number(shown, { maximumFractionDigits: 0 }) }}</span></dd></div>
</template>
