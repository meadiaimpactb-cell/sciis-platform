<script setup lang="ts">
/**
 * Search feedback for lists (design v5): while loading — "searching…"; then a clear outcome — how many results
 * were found (and for which words), or "no matching results" with a button that clears the search and filters.
 * Announced politely to screen readers. Place it between the filters and the list.
 */
const props = withDefaults(defineProps<{ total: number; loading?: boolean; query?: string; filtered?: boolean }>(), { loading: false, query: '', filtered: false })
defineEmits<{ (e: 'clear'): void }>()
const { number } = useFormat()
const q = computed(() => props.query.trim())
const narrowed = computed(() => !!q.value || props.filtered)
const none = computed(() => !props.loading && props.total === 0 && narrowed.value)
</script>

<template>
  <div class="mb-3 flex min-h-[2.5rem] flex-wrap items-center justify-between gap-2 rounded-xl px-3 py-2 text-sm transition-colors" :class="none ? 'bg-warning/10 ring-1 ring-warning/30' : 'bg-surface ring-1 ring-border'" aria-live="polite" role="status">
    <span class="inline-flex items-center gap-2 font-medium text-ink">
      <template v-if="loading">
        <svg class="h-4 w-4 animate-spin text-accent-text" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25" /><path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="3" stroke-linecap="round" /></svg>
        {{ $t('components.results.searching') }}
      </template>
      <template v-else-if="none">
        <svg class="h-4 w-4 text-warning" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="UI_ICONS.search" /></svg>
        {{ $t('components.results.none') }}
      </template>
      <template v-else>
        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-success/15 text-success" aria-hidden="true"><svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path :d="UI_ICONS.check" /></svg></span>
        <span>{{ $t('components.results.found', { n: number(total) }, total) }}<template v-if="q">{{ ` ${$t('components.results.for', { q })}` }}</template></span>
      </template>
    </span>
    <button v-if="narrowed && !loading" type="button" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold text-accent-text hover:bg-accent/10 kbd-focus" @click="$emit('clear')">
      <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
      {{ $t('components.results.clear') }}
    </button>
  </div>
</template>
