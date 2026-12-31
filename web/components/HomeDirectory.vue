<script setup lang="ts">
/**
 * Home — the directory at a glance (council specification): the leading opportunity, the four categories as doors with
 * their open counts, featured opportunities as a register (one a line) and featured startups as photo cards. Loaded in the browser, so
 * counts stay current on the static site and the first paint is not delayed.
 */
import type { DirectoryHome } from '~/types/directory'

const api = useApi()
const { locale } = useI18n()
const localePath = useLocalePath()
// The directories the council keeps open (admin → settings → «أقسام الموقع»): with both closed the section is not shown.
const { moduleOpen } = usePlatformContact()
const shows = computed(() => ({ opportunities: moduleOpen('/opportunities'), startups: moduleOpen('/startups') }))
const data = ref<DirectoryHome | null>(null)
const failed = ref(false)
const lead = computed(() => (shows.value.opportunities ? data.value?.opportunities[0] ?? null : null))
const load = () => api.get<{ data: DirectoryHome }>('/directory/home').then((r) => { data.value = r.data; failed.value = false }).catch(() => { failed.value = true })
// This component wakes up with the rest of the page below the banner (HomeBelowFold hydrates when its first section
// shows), a full section before the directory itself: loading at once fills it before the visitor arrives, so nothing
// under it moves while they read.
onMounted(load)
useContentRefresh(load)
watch(locale, () => { if (data.value) load() })
</script>

<template>
  <section v-if="shows.opportunities || shows.startups" class="hdir" aria-labelledby="home-dir">
    <div class="site-wrap">
      <div class="hdir__head">
        <RiseTitle id="home-dir" class="section-title" :text="$t('homeDir.title')" />
        <p v-reveal>{{ $t('homeDir.lead') }}</p>
      </div>

      <ListingSpotlight v-if="lead" v-reveal :item="lead" class="mt-10" />
      <div v-else-if="!data && !failed" class="skeleton mt-10 block aspect-[2/1] w-full !rounded-[18px]" aria-hidden="true" />
      <p v-if="failed" class="mt-6 text-t2">{{ $t('homeDir.failed') }} <button type="button" class="link" @click="load">{{ $t('common.tryAgain') }}</button></p>

      <div v-if="data && shows.opportunities" v-reveal.group class="ctiles hdir__doors" :class="lead ? 'mt-20' : 'mt-10'"><ListingCategoryTile v-for="c in data.summary.categories" :key="c.key" :item="c" door /></div>

      <template v-if="data && shows.opportunities && data.opportunities.length > 1">
        <div v-reveal class="hdir__bar"><h3>{{ $t('homeDir.featuredOpportunities') }}</h3><NuxtLink v-if="$btn('home.all_opportunities')" :to="localePath('/opportunities')" class="link text-sm">{{ $t('homeDir.allOpportunities') }}</NuxtLink></div>
        <div v-reveal.group class="ledger-list"><ListingOpportunityCard v-for="o in data.opportunities.slice(1, 4)" :key="o.id" :item="o" variant="ledger" /></div>
      </template>

      <template v-if="shows.startups && data?.startups.length">
        <div v-reveal class="hdir__bar"><h3>{{ $t('homeDir.featuredStartups') }}</h3><NuxtLink v-if="$btn('home.all_startups')" :to="localePath('/startups')" class="link text-sm">{{ $t('homeDir.allStartups') }}</NuxtLink></div>
        <div v-reveal.group class="lgrid"><ListingStartupCard v-for="s in data.startups.slice(0, 3)" :key="s.id" :item="s" /></div>
      </template>
      <p v-if="data" class="fin-note mt-10">{{ $t('directory.illustrativeNote') }}</p>
    </div>
  </section>
</template>

<style scoped>
.hdir { padding-block: clamp(64px, 7vw, 96px); background: rgb(var(--c-bg)); }
.hdir__head { display: grid; gap: 10px 48px; align-items: end; }
.hdir__head p { max-width: 38em; font: 400 var(--fs-desc)/1.8 var(--fb); color: var(--t2); }
/* the four fields stand as doorways, every second one a step lower */
.hdir__doors > :nth-child(even) { margin-top: clamp(24px, 3.6vw, 48px); }
.hdir__bar { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 8px 24px; margin: 80px 0 24px; padding-top: 18px; border-top: 1px solid rgb(var(--c-border)); }
.hdir__bar h3 { font: 700 var(--fs-heading)/1.5 var(--fd); color: rgb(var(--c-ink)); }
@media (min-width: 1024px) { .hdir__head { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
@media (max-width: 640px) { .hdir__bar { margin-top: 56px; } }
</style>
