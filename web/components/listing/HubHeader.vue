<script setup lang="ts">
/** Head of a directory page: title, one line of description, up to three counters, the emblem's double arc behind. */
defineProps<{ title: string, lead: string, crumbs?: { to?: string, label: string }[] }>()
</script>

<template>
  <header class="dir-head">
    <svg class="dir-head__arc" viewBox="0 0 400 400" fill="none" stroke="currentColor" stroke-linecap="round" aria-hidden="true"><path d="M20 380A360 360 0 0 1 380 20" stroke-width="14" /><path d="M110 380A270 270 0 0 1 380 110" stroke-width="14" /></svg>
    <div class="container-x relative py-10 md:py-14">
      <nav v-if="crumbs?.length" class="crumbs mb-4 flex flex-wrap items-center gap-2 text-xs text-muted" :aria-label="$t('news.breadcrumb')"><template v-for="(c, i) in crumbs" :key="i"><span v-if="i" aria-hidden="true">/</span><NuxtLink v-if="c.to" :to="$localePath(c.to)" class="hover:text-ink">{{ c.label }}</NuxtLink><span v-else aria-current="page">{{ c.label }}</span></template></nav>
      <div class="flex flex-col gap-8 lg:flex-row lg:items-end lg:justify-between">
        <div class="max-w-2xl"><slot name="icon" /><h1>{{ title }}</h1><p class="mt-3 text-lg text-text">{{ lead }}</p><slot name="actions" /></div>
        <dl v-if="$slots.counters" class="flex flex-wrap gap-x-10 gap-y-5"><slot name="counters" /></dl>
      </div>
    </div>
  </header>
</template>
