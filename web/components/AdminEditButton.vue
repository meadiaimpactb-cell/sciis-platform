<script setup lang="ts">
/**
 * Shown only to staff who manage the content (settings.manage) while they browse the public site: a floating
 * «تعديل هذه الصفحة» link to the editor of what they are looking at (the page's content, a news item's list, the
 * policies …) — utils/adminContent.ts maps the address. Mounted client-side by layouts/default.vue, so visitors
 * never download it.
 */
import { contentEditLink } from '~/utils/adminContent'

const route = useRoute()
const localePath = useLocalePath()
const to = computed(() => localePath(contentEditLink(route.path)))
</script>

<template>
  <NuxtLink :to="to" class="fixed bottom-4 start-4 z-40 inline-flex items-center gap-2 rounded-full bg-accent px-4 py-2.5 text-sm font-semibold text-on-accent shadow-lg ring-1 ring-black/5 transition hover:bg-accent-hi kbd-focus print:hidden">
    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9a2.8 2.8 0 00-4-4L4 16v4zM13.5 6.5l4 4" /></svg>
    {{ $t('admin.content.editThisPage') }}
  </NuxtLink>
</template>
