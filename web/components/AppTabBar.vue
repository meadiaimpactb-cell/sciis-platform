<script setup lang="ts">
/** Signed-in phones: four tabs fixed to the bottom — home, opportunities, startups, requests. */
const { tabs } = useWorkspace()
const route = useRoute()
const localePath = useLocalePath()
const active = (to: string) => { const p = localePath(to); return route.path === p || route.path.startsWith(`${p}/`) }
</script>

<template>
  <ClientOnly>
    <nav v-if="tabs.length" class="tabbar" :aria-label="$t('nav.tabs.label')">
      <NuxtLink v-for="tb in tabs" :key="tb.key" :to="localePath(tb.to)" class="tabbar__item" :aria-current="active(tb.to) ? 'page' : undefined"><UiIcon :name="tb.icon" /><span>{{ $t(`nav.tabs.${tb.key}`) }}</span></NuxtLink>
    </nav>
  </ClientOnly>
</template>

<style scoped>
.tabbar { position: fixed; inset-inline: 0; bottom: 0; z-index: 34; display: grid; grid-auto-flow: column; grid-auto-columns: 1fr; padding: 6px 8px calc(6px + env(safe-area-inset-bottom)); background: rgb(var(--c-surface)); border-top: 1px solid rgb(var(--c-border)); box-shadow: 0 -10px 30px -24px rgba(16, 26, 69, 0.5); }
.tabbar__item { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; min-height: 52px; border-radius: 12px; font-size: 0.75rem; font-weight: 500; color: rgb(var(--c-muted)); }
.tabbar__item :deep(svg) { width: 22px; height: 22px; }
.tabbar__item[aria-current='page'] { color: rgb(var(--c-teal-700)); background: rgb(var(--c-teal-50)); }
@media (min-width: 768px) { .tabbar { display: none; } }
</style>
