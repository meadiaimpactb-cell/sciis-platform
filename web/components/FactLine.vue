<script setup lang="ts">
/**
 * Short facts on one line, divided by thin rules. When the line wraps, the rule in front of the first fact of the new
 * line is clipped, so no divider is ever left hanging at the end or the start of a line.
 */
const props = defineProps<{ items: (string | null | undefined | false)[] }>()
const shown = computed(() => props.items.filter((x): x is string => !!x))
</script>

<template>
  <span class="facts"><template v-for="(f, i) in shown" :key="i"><span>{{ f }}</span>{{ i < shown.length - 1 ? ' ' : '' }}</template></span>
</template>

<style scoped>
.facts { display: flex; flex-wrap: wrap; overflow: hidden; }
.facts > span { position: relative; margin-inline: calc(-0.65em - 1px) 1.3em; padding-inline-start: calc(0.65em + 1px); min-width: 0; }
.facts > span::before { content: ''; position: absolute; inset-inline-start: 0; top: 0.42em; height: 0.85em; width: 1px; background: currentColor; opacity: 0.35; }
</style>
