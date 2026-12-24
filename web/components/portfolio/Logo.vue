<script setup lang="ts">
/**
 * A project's logo on its white plate. Logos come in every proportion, from a crest taller than wide to a line four times
 * as long as it is high; each is drawn on the same optical area (its width grows with the square root of its
 * proportion), so a row of them reads as one set. The plate is white in both themes, as brands require. Without a
 * logo the plate carries the project's name. Sizes come from the parent: `--k` is the side of a square logo.
 */
import type { ContentImage } from '~/types/api'

const props = withDefaults(defineProps<{ name: string; logo: ContentImage | null; alt?: string; eager?: boolean }>(), { alt: '', eager: false })
const ratio = computed(() => {
  const w = props.logo?.width ?? 0
  const h = props.logo?.height ?? 0
  return w > 0 && h > 0 ? Math.sqrt(w / h) : 1.3
})
</script>

<template>
  <span class="plogo">
    <img v-if="logo?.url" :src="logo.url" :alt="alt" :width="logo.width ?? 640" :height="logo.height ?? 380" :loading="eager ? 'eager' : 'lazy'" decoding="async" class="plogo__img" :style="{ '--r': ratio.toFixed(3) }">
    <span v-else class="plogo__name" :aria-hidden="alt ? undefined : 'true'">{{ name }}</span>
  </span>
</template>

<style scoped>
.plogo { display: flex; align-items: center; justify-content: center; overflow: hidden; background: #fff; }
.plogo__img { width: min(calc(var(--k, 84px) * var(--r)), 84%); height: auto; max-height: 80%; object-fit: contain; }
.plogo__name { padding: 6px 12px; font: 700 15px/1.5 var(--fd); color: #24306c; text-align: center; text-wrap: balance; }
</style>
