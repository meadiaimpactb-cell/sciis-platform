<script setup lang="ts">
/** Two ways of showing a list (cards or table / rows), kept in the address. */
import type { ListingList } from '~/composables/useListingList'

defineProps<{ list: ListingList, other: 'table' | 'rows' }>()
</script>

<template>
  <div class="vt" role="group" :aria-label="$t('directory.view.label')">
    <button type="button" class="kbd-focus" :class="list.query.value.view !== other && 'on'" :aria-pressed="list.query.value.view !== other" :aria-label="$t('directory.view.cards')" @click="list.set({ view: null, page: list.query.value.page }, { replace: true })"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.700" stroke-linejoin="round" aria-hidden="true"><path d="M3 3h5.500v5.500H3zM11.500 3H17v5.500h-5.500zM3 11.500h5.500V17H3zM11.500 11.500H17V17h-5.500z" /></svg></button>
    <button type="button" class="kbd-focus" :class="list.query.value.view === other && 'on'" :aria-pressed="list.query.value.view === other" :aria-label="$t(`directory.view.${other}`)" @click="list.set({ view: other, page: list.query.value.page }, { replace: true })"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.700" stroke-linecap="round" aria-hidden="true"><path d="M3 5h14M3 10h14M3 15h14" /></svg></button>
  </div>
</template>

<style scoped>
.vt { display: none; padding: 3px; border-radius: 14px; border: 1px solid rgb(var(--c-input-border) / 0.75); background: rgb(var(--c-surface)); }
@media (min-width: 768px) { .vt { display: inline-flex; } }
.vt button { width: 42px; height: 40px; display: inline-flex; align-items: center; justify-content: center; border-radius: 11px; color: rgb(var(--c-muted)); }
.vt button.on { background: rgb(var(--c-teal-50)); color: rgb(var(--c-teal-700)); }
.vt svg { width: 19px; height: 19px; }
</style>
