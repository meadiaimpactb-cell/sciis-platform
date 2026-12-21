<script setup lang="ts">
/** Dated news of a company: its own updates, press, awards and the council's media centre. */
import type { NewsItem } from '~/types/directory'

defineProps<{ items: NewsItem[] }>()
const { date } = useFormat()
</script>

<template>
  <ul class="divide-y divide-border rounded-3xl border border-border bg-surface">
    <li v-for="n in items" :key="n.id" class="p-5">
      <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted"><span class="font-medium text-accent-text">{{ n.type_label }}</span><time v-if="n.published_on" :datetime="n.published_on" class="num">{{ date(n.published_on) }}</time><span v-if="n.outlet">{{ n.outlet }}</span></p>
      <p class="mt-1 font-semibold text-ink">
        <a v-if="n.url && n.external" :href="n.url" target="_blank" rel="noopener nofollow" class="hover:text-accent-text">{{ n.title }} <span class="sr-only">({{ $t('directory.news.external') }})</span><UiIcon name="M14 4h6v6M20 4l-9 9M18 14v6H4V6h6" class="inline !h-4 !w-4" /></a>
        <NuxtLink v-else-if="n.url" :to="$localePath(n.url)" class="hover:text-accent-text">{{ n.title }}</NuxtLink>
        <template v-else>{{ n.title }}</template>
      </p>
      <p v-if="n.summary" class="mt-1 text-text">{{ n.summary }}</p>
    </li>
  </ul>
</template>
