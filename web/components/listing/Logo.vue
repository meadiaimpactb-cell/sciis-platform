<script setup lang="ts">
/** Company logo on a white square with a thin border; its first letter when there is no logo. */
const props = withDefaults(defineProps<{ src?: string | null, name?: string | null, size?: number }>(), { src: null, name: null, size: 52 })
const failed = ref(false)
watch(() => props.src, () => (failed.value = false))
const letter = computed(() => (props.name ?? '').trim().charAt(0) || '·')
</script>

<template>
  <span class="logo" :style="{ width: `${size}px`, height: `${size}px`, fontSize: `${Math.round(size * 0.42)}px`, borderRadius: `${Math.max(10, Math.round(size * 0.24))}px` }">
    <img v-if="src && !failed" :src="src" alt="" :width="size" :height="size" loading="lazy" decoding="async" @error="failed = true">
    <span v-else aria-hidden="true">{{ letter }}</span>
  </span>
</template>

<style scoped>
.logo { display: inline-flex; align-items: center; justify-content: center; flex: none; overflow: hidden; background: #fff; border: 1px solid #dde2ee; color: #24306c; font-family: var(--fd); font-weight: 800; }
.logo img { width: 100%; height: 100%; object-fit: contain; padding: 8%; }
</style>
