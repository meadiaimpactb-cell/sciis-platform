<script setup lang="ts">
/** A titled part of a profile with the source and date of its numbers; `note` adds the disclaimer under figures. */
import type { SourceMeta } from '~/types/directory'

defineProps<{ id?: string, title: string, meta?: SourceMeta | null, note?: boolean }>()
</script>

<template>
  <section :id="id" v-reveal class="scroll-mt-36">
    <header class="mb-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-2"><h2 class="font-display text-xl font-bold text-ink md:text-2xl">{{ title }}</h2><ListingSourceTag v-if="meta" :meta="meta" /></header>
    <slot />
    <p v-if="note" class="fin-note mt-4">{{ $t('home.disclaimer') }}</p>
  </section>
</template>
