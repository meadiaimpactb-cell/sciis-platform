<script setup lang="ts">
/** «عن الكاتب» at the end of an article or an event. */
import type { ContentAuthor } from '~/types/api'
defineProps<{ author: ContentAuthor }>()
</script>

<template>
  <aside class="card card-pad mt-10 flex flex-col gap-5 sm:flex-row" :aria-label="$t('news.aboutAuthor')">
    <img v-if="author.avatar_url" :src="author.avatar_url" :alt="author.name" width="96" height="96" loading="lazy" decoding="async" class="h-20 w-20 shrink-0 rounded-2xl object-cover">
    <span v-else class="flex h-20 w-20 shrink-0 items-center justify-center rounded-2xl bg-navy text-2xl font-semibold text-white" aria-hidden="true">{{ author.name.trim().charAt(0) }}</span>
    <div class="min-w-0">
      <p class="text-sm text-muted">{{ $t('news.aboutAuthor') }}</p>
      <h2 class="card-title mt-1">{{ author.name }}</h2>
      <p v-if="author.title" class="text-sm font-medium text-accent-text">{{ author.title }}</p>
      <p v-if="author.bio" class="mt-2 text-sm leading-7 text-muted">{{ author.bio }}</p>
      <a v-if="author.linkedin_url" :href="author.linkedin_url" target="_blank" rel="noopener noreferrer me" class="link tap mt-3 inline-block text-sm font-medium">{{ $t('news.linkedin') }}</a>
    </div>
  </aside>
</template>
