<script setup lang="ts">
/** Card with a titled header; `icon` (a UI_ICONS key or a path) puts a symbol beside the title, `flush` lets tables run edge to edge. */
const props = defineProps<{ title?: string; sub?: string; flush?: boolean; icon?: string }>()
const path = computed(() => uiIconPath(props.icon))
</script>

<template>
  <section class="card">
    <header v-if="title || $slots.actions" class="flex items-start justify-between gap-3 px-5 pt-5" :class="flush ? 'pb-4 border-b border-border' : ''">
      <div class="flex items-center gap-3 min-w-0">
        <svg v-if="path" class="h-6 w-6 shrink-0 text-accent-text" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="path" /></svg>
        <div class="min-w-0">
          <h2 v-if="title" class="card-title">{{ title }}</h2>
          <p v-if="sub" class="text-sm text-muted mt-0.5">{{ sub }}</p>
        </div>
      </div>
      <div v-if="$slots.actions" class="shrink-0 flex gap-2"><slot name="actions" /></div>
    </header>
    <div :class="flush ? '' : 'px-5 pb-5 pt-4'"><slot /></div>
  </section>
</template>
