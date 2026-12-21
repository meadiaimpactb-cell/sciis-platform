<script setup lang="ts">
/** The emblem's two arcs at the end of a page head, pale and cropped by it (decorative). Parent: `relative overflow-hidden`. */
withDefaults(defineProps<{ orbits?: boolean }>(), { orbits: true })
</script>

<template>
  <svg v-if="orbits" class="arcs" viewBox="0 0 100 100" aria-hidden="true">
    <path d="M52 0A52 52 0 0 0 0 52H17A35 35 0 0 1 52 17Z" fill="var(--accent-hi)" />
    <path d="M48 100A52 52 0 0 0 100 48H83A35 35 0 0 1 48 83Z" fill="var(--fg)" />
  </svg>
</template>

<style scoped>
.arcs { position: absolute; inset-inline-end: -60px; top: 50%; width: clamp(260px, 34vw, 460px); aspect-ratio: 1; transform: translateY(-50%); opacity: 0.1; pointer-events: none; }
@media (max-width: 767px) { .arcs { opacity: 0.06; } }
</style>
