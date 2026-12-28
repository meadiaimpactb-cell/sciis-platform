<script setup lang="ts">
/**
 * The handle a row of an arranged list is dragged by (composables/useRowDrag.ts). The list that owns the row gives it
 * its name and its pointer and key handlers; they land on the button itself.
 */
</script>

<template>
  <button type="button" class="row-grip kbd-focus" data-no-tip @contextmenu.prevent>
    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle v-for="n in 6" :key="n" :cx="n % 2 ? 9 : 15" :cy="6 + Math.floor((n - 1) / 2) * 6" r="1.6" /></svg>
  </button>
</template>
