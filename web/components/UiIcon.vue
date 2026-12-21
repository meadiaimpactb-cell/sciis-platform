<script setup lang="ts">
/** One line icon of the shared set (utils/uiIcons.ts): `<UiIcon name="clock" />`. Decorative — the text says it. */
const props = defineProps<{ name: string }>()
const path = computed(() => uiIconPath(props.name))
</script>

<template>
  <svg class="h-[1.15em] w-[1.15em] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="path" /></svg>
</template>
