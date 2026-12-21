<script setup lang="ts">
/** Dated events, newest first (milestones, request history). */
defineProps<{ items: { date?: string | null, title: string, sub?: string | null, done?: boolean }[], time?: boolean }>()
const { date, dateTime } = useFormat()
</script>

<template>
  <ol class="tl">
    <li v-for="(e, i) in items" :key="i" :class="e.done === false && 'tl--next'">
      <p v-if="e.date" class="tl__date num">{{ time ? dateTime(e.date) : date(e.date) }}</p>
      <p class="tl__title">{{ e.title }}</p>
      <p v-if="e.sub" class="tl__sub">{{ e.sub }}</p>
    </li>
  </ol>
</template>

<style scoped>
.tl { position: relative; display: grid; gap: 18px; }
.tl li { position: relative; padding-inline-start: 26px; }
.tl li::before { content: ''; position: absolute; inset-inline-start: 2px; top: 6px; width: 10px; height: 10px; border-radius: 50%; background: rgb(var(--c-teal-700)); box-shadow: 0 0 0 3px rgb(var(--c-teal-50)); }
.tl li::after { content: ''; position: absolute; inset-inline-start: 6px; top: 20px; bottom: -22px; width: 2px; background: rgb(var(--c-border)); }
.tl li:last-child::after { display: none; }
.tl li.tl--next::before { background: rgb(var(--c-surface)); border: 2px solid rgb(var(--c-teal-700)); }
.tl__date { font-size: 0.8125rem; line-height: 1.3rem; color: rgb(var(--c-muted)); }
.tl__title { font-weight: 500; color: rgb(var(--c-ink)); }
.tl__sub { font-size: 0.875rem; line-height: 1.5rem; color: rgb(var(--c-muted)); }
</style>
