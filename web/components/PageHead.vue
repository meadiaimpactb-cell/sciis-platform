<script setup lang="ts">
/** Head of an inner page without a photo (article, event, legal text, self-assessment): the way back, the title, one line of facts. */
defineProps<{ title: string; crumbs?: { to: string; label: string }[]; lead?: string | null }>()
</script>

<template>
  <section class="surface-hero">
    <OrbitBackdrop />
    <div class="container-x relative py-14 md:py-20">
      <nav v-if="crumbs?.length" class="crumbs flex flex-wrap items-center gap-2 text-sm text-t3" :aria-label="$t('news.breadcrumb')">
        <template v-for="(c, i) in crumbs" :key="c.to"><span v-if="i" aria-hidden="true">/</span><NuxtLink :to="$localePath(c.to)" class="hover:text-ink transition-colors">{{ c.label }}</NuxtLink></template>
      </nav>
      <h1 class="mt-5 max-w-4xl font-display text-[clamp(1.5rem,2.8vw,2.125rem)] font-bold leading-[1.4] text-ink">{{ title }}</h1>
      <p v-if="lead" class="mt-4 max-w-2xl text-lg leading-8 text-t2">{{ lead }}</p>
      <div v-if="$slots.default" class="mt-5 text-t2"><slot /></div>
    </div>
  </section>
</template>
