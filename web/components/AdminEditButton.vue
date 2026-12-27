<script setup lang="ts">
/**
 * The council team's own bar on the public site. The site itself looks to them exactly as it does to a visitor (no name,
 * no account menu), so this is their way back to the control panel and, for those who manage the content
 * (settings.manage), to the editor of the very page they are looking at: utils/adminContent.ts maps the address, and a
 * company or an opportunity opens as its own profile. Mounted client-side by layouts/default.vue, so visitors never
 * download it.
 */
import type { ListingProfile } from '~/types/directory'
import { contentEditLink } from '~/utils/adminContent'

defineProps<{ edit?: boolean }>()
const auth = useAuthStore()
const route = useRoute()
const localePath = useLocalePath()
const { locale } = useI18n()
/** The profile on this page (useListingProfile keeps it under this name). */
const listing = computed(() => {
  const kind = /^\/(?:en\/)?(startups|opportunities)\//.exec(route.path)?.[1]
  if (!kind || !route.params.slug || !auth.canAny('teasers.approve')) return null
  return useNuxtData<ListingProfile>(`profile-${kind}-${String(route.params.slug)}-${locale.value}`).data.value?.id ?? null
})
const to = computed(() => localePath(contentEditLink(route.path, listing.value)))
</script>

<template>
  <div class="fixed bottom-4 start-4 z-40 flex items-center gap-1 rounded-full border border-border bg-surface p-1 text-sm font-semibold shadow-lg print:hidden">
    <NuxtLink v-if="edit" :to="to" class="inline-flex min-h-[40px] items-center gap-2 rounded-full bg-accent px-4 text-on-accent transition hover:bg-accent-hi kbd-focus">
      <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9a2.8 2.8 0 00-4-4L4 16v4zM13.5 6.5l4 4" /></svg>
      {{ $t('admin.content.editThisPage') }}
    </NuxtLink>
    <NuxtLink :to="localePath(auth.homePath)" class="inline-flex min-h-[40px] items-center rounded-full px-4 text-ink transition hover:bg-bg kbd-focus">{{ $t('common.dashboard') }}</NuxtLink>
  </div>
</template>
