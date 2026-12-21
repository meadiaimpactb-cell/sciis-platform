<script setup lang="ts">
/** Where a request stands: its states in order, the reached one marked; a refused or expired request stops there. */
import type { RequestItem } from '~/types/directory'

const props = defineProps<{ item: RequestItem }>()
const steps = computed(() => requestSteps(props.item))
</script>

<template>
  <ol class="rt" :aria-label="$t('request.tracker')">
    <li v-for="s in steps" :key="s.key" :class="`rt--${s.state}`" :aria-current="s.state === 'now' ? 'step' : undefined">
      <span class="rt__dot" aria-hidden="true"><UiIcon v-if="s.state === 'done'" name="check" /><UiIcon v-else-if="s.state === 'stopped'" name="xCircle" /></span>
      <span class="rt__label">{{ s.state === 'now' || s.state === 'stopped' ? item.status_label : $t(`request.state.${s.key}`) }}</span>
    </li>
  </ol>
</template>

<style scoped>
.rt { display: flex; }
.rt li { position: relative; flex: 1; display: flex; flex-direction: column; align-items: center; gap: 6px; text-align: center; font-size: 0.8125rem; line-height: 1.2rem; color: rgb(var(--c-muted)); min-width: 0; padding-inline: 2px; }
.rt li + li::before { content: ''; position: absolute; top: 12px; inset-inline-end: calc(50% + 16px); width: calc(100% - 32px); height: 2px; background: rgb(var(--c-border)); }
.rt li.rt--done::before, .rt li.rt--now::before { background: rgb(var(--c-teal-700)); }
.rt li.rt--stopped::before { background: var(--chip-bad); }
.rt__dot { display: grid; place-items: center; width: 26px; height: 26px; border-radius: 50%; border: 2px solid rgb(var(--c-border)); background: rgb(var(--c-surface)); }
.rt__dot :deep(svg) { width: 14px; height: 14px; stroke-width: 2.600; }
.rt--done .rt__dot { background: rgb(var(--c-teal-700)); border-color: rgb(var(--c-teal-700)); color: rgb(var(--c-surface)); }
.rt--now .rt__dot { border-color: rgb(var(--c-teal-700)); box-shadow: 0 0 0 4px rgba(var(--accent-rgb), 0.25); }
.rt--now .rt__dot::after { content: ''; width: 10px; height: 10px; border-radius: 50%; background: rgb(var(--c-teal-700)); }
.rt--now .rt__label { font-weight: 600; color: rgb(var(--c-ink)); }
.rt--stopped .rt__dot { border-color: var(--chip-bad); color: var(--chip-bad); }
.rt--stopped .rt__dot :deep(svg) { width: 18px; height: 18px; }
.rt--stopped .rt__label { font-weight: 600; color: var(--chip-bad); }
</style>
