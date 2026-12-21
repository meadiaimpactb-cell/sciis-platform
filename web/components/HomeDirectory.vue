<script setup lang="ts">
/**
 * Home — the directory at a glance (council specification): the four opportunity categories with their open counts,
 * featured opportunities and featured startups. Loaded in the browser when the section
 * nears the screen, so counts stay current on the static site and the first paint is not delayed.
 */
import type { DirectoryHome } from '~/types/directory'

const api = useApi()
const { locale } = useI18n()
const localePath = useLocalePath()
const root = ref<HTMLElement | null>(null)
const data = ref<DirectoryHome | null>(null)
const failed = ref(false)
const lead = computed(() => data.value?.opportunities[0] ?? null)
const load = () => api.get<{ data: DirectoryHome }>('/directory/home').then((r) => { data.value = r.data; failed.value = false }).catch(() => { failed.value = true })
let io: IntersectionObserver | undefined
onMounted(() => {
  if (!root.value || !('IntersectionObserver' in window)) return void load()
  io = new IntersectionObserver((es) => { if (es.some((e) => e.isIntersecting)) { io?.disconnect(); load() } }, { rootMargin: '400px 0px' })
  io.observe(root.value)
})
onBeforeUnmount(() => io?.disconnect())
watch(locale, () => { if (data.value) load() })
</script>

<template>
  <section ref="root" class="hdir" aria-labelledby="home-dir">
    <div class="site-wrap">
      <div class="hdir__head">
        <h2 id="home-dir" class="section-title">{{ $t('homeDir.title') }}</h2>
        <p>{{ $t('homeDir.lead') }}</p>
      </div>

      <ListingSpotlight v-if="lead" :item="lead" class="mt-10" />
      <div v-else-if="!data && !failed" class="skeleton mt-10 block aspect-[2/1] w-full !rounded-[18px]" aria-hidden="true" />
      <p v-if="failed" class="mt-6 text-t2">{{ $t('homeDir.failed') }} <button type="button" class="link" @click="load">{{ $t('common.tryAgain') }}</button></p>

      <div v-if="data" class="ctiles" :class="lead ? 'mt-20' : 'mt-10'"><ListingCategoryTile v-for="c in data.summary.categories" :key="c.key" :item="c" /></div>

      <template v-if="data && data.opportunities.length > 1">
        <div class="hdir__bar"><h3>{{ $t('homeDir.featuredOpportunities') }}</h3><NuxtLink :to="localePath('/opportunities')" class="link text-sm">{{ $t('homeDir.allOpportunities') }}</NuxtLink></div>
        <div class="lgrid"><ListingOpportunityCard v-for="o in data.opportunities.slice(1, 4)" :key="o.id" :item="o" /></div>
      </template>

      <template v-if="data?.startups.length">
        <div class="hdir__bar"><h3>{{ $t('homeDir.featuredStartups') }}</h3><NuxtLink :to="localePath('/startups')" class="link text-sm">{{ $t('homeDir.allStartups') }}</NuxtLink></div>
        <div class="lgrid"><ListingStartupCard v-for="s in data.startups.slice(0, 3)" :key="s.id" :item="s" /></div>
      </template>
      <p v-if="data" class="fin-note mt-10">{{ $t('directory.illustrativeNote') }}</p>
    </div>
  </section>
</template>

<style scoped>
.hdir { padding-block: clamp(64px, 7vw, 96px); background: rgb(var(--c-bg)); }
.hdir__head { display: grid; gap: 10px 48px; align-items: end; }
.hdir__head p { max-width: 38em; font: 400 var(--fs-desc)/1.8 var(--fb); color: var(--t2); }
.hdir__bar { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 8px 24px; margin: 80px 0 24px; padding-top: 18px; border-top: 1px solid rgb(var(--c-border)); }
.hdir__bar h3 { font: 700 var(--fs-heading)/1.5 var(--fd); color: rgb(var(--c-ink)); }
@media (min-width: 1024px) { .hdir__head { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
@media (max-width: 640px) { .hdir__bar { margin-top: 56px; } }
</style>
