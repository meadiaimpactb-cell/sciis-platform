<script setup lang="ts">
/**
 * One counter of a directory head. Numbers count up once when they first appear (not with reduced motion). While it
 * counts, the finished figure holds the space (unseen) and the moving one sits on top of it, so a growing number never
 * pushes its neighbours onto another line.
 */
const props = withDefaults(defineProps<{ label: string, value: number | null | undefined, money?: boolean }>(), { money: false })
const { number } = useFormat()
const shown = ref(props.value ?? 0)
const counting = ref(false)
onMounted(() => {
  const to = props.value ?? 0
  if (to < 2 || matchMedia('(prefers-reduced-motion: reduce)').matches) return
  const start = performance.now()
  counting.value = true
  const tick = (n: number) => {
    const k = Math.min(1, (n - start) / 700)
    shown.value = Math.round((props.value ?? 0) * (1 - (1 - k) ** 3))
    if (k < 1) requestAnimationFrame(tick)
    else counting.value = false
  }
  requestAnimationFrame(tick)
})
watch(() => props.value, (v) => { shown.value = v ?? 0; counting.value = false })
</script>

<template>
  <div class="dir-count"><dt>{{ label }}</dt><dd :class="counting && 'is-counting'"><span v-if="counting" class="dir-count__hold" aria-hidden="true"><Money v-if="money" :value="value ?? 0" /><span v-else class="num">{{ number(value ?? 0, { maximumFractionDigits: 0 }) }}</span></span><span class="dir-count__live"><Money v-if="money" :value="shown" /><span v-else class="num">{{ number(shown, { maximumFractionDigits: 0 }) }}</span></span></dd></div>
</template>

<style scoped>
.is-counting { position: relative; }
.dir-count__hold { visibility: hidden; }
.is-counting .dir-count__live { position: absolute; inset-block-start: 0; inset-inline-start: 0; white-space: nowrap; }
</style>
