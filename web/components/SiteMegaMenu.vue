<script setup lang="ts">
/** «فرص الأثر»: the hub, then the four categories with their open count and lowest ticket, and «قدّم فرصتك». */
import type { ResolvedNavLink } from '~/composables/useSiteNavigation'
import type { OpportunitySummary } from '~/types/directory'

const props = defineProps<{ link: ResolvedNavLink, open: boolean }>()
const api = useApi()
const { callRequest } = usePlatformContact()
const summary = ref<OpportunitySummary | null>(null)
const loaded = ref(false)
watch(() => props.open, (v) => {
  if (!v || loaded.value) return
  loaded.value = true
  api.get<{ data: OpportunitySummary }>('/directory/opportunities/summary').then((r) => { summary.value = r.data }).catch(() => { loaded.value = false })
}, { immediate: true })
const cat = (to: string) => summary.value?.categories.find((c) => to.endsWith(`/${c.slug}`))
const hub = computed(() => props.link.children[0] ?? { to: props.link.to, label: props.link.label, key: null, external: false, children: [] })
const rest = computed(() => props.link.children.slice(1))
</script>

<template>
  <div class="mega">
    <NuxtLink :to="$localePath(hub.to)" class="mega__hub kbd-focus">
      <span class="mega__hub-title">{{ hub.label }}</span>
      <span class="mega__hub-text">{{ $t('directory.opportunities.lead') }}</span>
      <span v-if="summary" class="mega__hub-count num">{{ $t('directory.openCount', { n: summary.open_count }, summary.open_count) }}</span>
      <span class="mega__hub-go" aria-hidden="true">←</span>
    </NuxtLink>
    <ul class="mega__cats">
      <li v-for="c in rest" :key="c.to">
        <NuxtLink :to="$localePath(c.to)" class="mega__cat kbd-focus">
          <ListingCategoryIcon :category="cat(c.to)?.key ?? null" size="sm" />
          <span class="min-w-0">
            <span class="mega__cat-name">{{ c.label }}</span>
            <span v-if="cat(c.to)" class="mega__cat-meta num">{{ $t('directory.openCount', { n: cat(c.to)!.open_count }, cat(c.to)!.open_count) }}</span>
          </span>
        </NuxtLink>
      </li>
    </ul>
    <p class="mega__foot"><span>{{ $t('directory.opportunities.ctaTitle') }}</span> <NuxtLink :to="$localePath('/for-opportunity-owners')" class="kbd-focus">{{ $t('directory.opportunities.cta') }}</NuxtLink><NuxtLink v-if="callRequest" :to="$localePath('/request-call')" class="kbd-focus">{{ $t('nav.requestCall') }}</NuxtLink></p>
  </div>
</template>

<style scoped>
.mega { display: grid; grid-template-columns: 15rem minmax(0, 1fr); gap: 12px; padding: 12px; }
.mega__hub { grid-row: span 2; display: flex; flex-direction: column; gap: 6px; padding: 18px; border-radius: 16px; background: #1b2555; color: #e9edf9; }
.mega__hub-title { font: 700 1.0625rem/1.5 var(--fd); color: #fff; }
.mega__hub-text { font-size: 0.875rem; line-height: 1.5rem; color: #c3cbe6; }
.mega__hub-count { margin-top: auto; font-weight: 600; color: #7fd1c5; }
.mega__hub-go { font-size: 1.25rem; color: #7fd1c5; }
[dir='ltr'] .mega__hub-go { transform: scaleX(-1); }
.mega__cats { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 4px; }
.mega__cat { display: flex; align-items: center; gap: 12px; padding: 12px; border-radius: 14px; color: var(--fg); }
.mega__cat:hover { background: rgba(var(--fg-rgb), 0.06); }
.mega__cat-name { display: block; font-weight: 600; font-size: 0.9375rem; }
.mega__cat-meta { display: block; font-size: 0.8125rem; color: var(--t3); }
.mega__foot { align-self: end; display: flex; flex-wrap: wrap; gap: 2px 14px; padding: 12px; border-radius: 14px; font-size: 0.875rem; color: var(--t2); background: rgba(var(--accent-rgb), 0.1); }
.mega__foot a { color: var(--accent-text); font-weight: 600; }
.mega__foot a:hover { text-decoration: underline; text-underline-offset: 4px; }
</style>
