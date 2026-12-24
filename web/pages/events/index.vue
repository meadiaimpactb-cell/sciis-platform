<script setup lang="ts">
/** Public events list (CMS-02) — GET /public/events; split into upcoming / past, hidden when empty. */
import type { ContentItem } from '~/types/api'

definePageMeta({ layout: 'default' })
const { t, locale } = useI18n()
// CMS — the page header (label, title, lead) is editable in admin → content (utils/pageSections.ts).
const header = await usePageContent('events')
const api = useApi()

const { data, pending } = await useAsyncData(`events-list-${locale.value}`, () =>
  api.get<{ data: ContentItem[] }>('/public/events').then((r) => r.data).catch(() => [] as ContentItem[]),
)
const items = computed(() => data.value ?? [])
const upcoming = computed(() => items.value.filter((e) => !isPastEvent(e)))
const past = computed(() => items.value.filter(isPastEvent).sort((a, b) => new Date(b.starts_at ?? 0).getTime() - new Date(a.starts_at ?? 0).getTime()))

useSeo({ title: t('events.metaTitle'), description: header.text('lead', 'events.lead'), image: upcoming.value[0]?.meta?.cover?.url ?? undefined })
</script>

<template>
  <div>
    <PageHero :title="header.text('title', 'events.title')" :lead="header.text('lead', 'events.lead')" :image="PAGE_PHOTOS['events']" :photo="header.photo.value" />

    <section class="container-x section-y">
      <div v-if="pending && !items.length" class="text-muted">{{ $t('common.loading') }}</div>

      <template v-else-if="items.length">
        <template v-for="group in [{ key: 'upcoming', list: upcoming }, { key: 'past', list: past }]" :key="group.key">
          <div v-if="group.list.length" :class="group.key === 'past' && upcoming.length ? 'mt-14' : ''">
            <h2 class="section-label">{{ $t(`events.${group.key}`) }}</h2>
            <div class="mt-8 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
              <PostCard v-for="e in group.list" :key="e.id" :item="e" kind="events" :past="group.key === 'past'" level="h3" />
            </div>
          </div>
        </template>
      </template>

      <EmptyState v-else :title="$t('events.empty')" :text="$t('events.emptyText')" class="max-w-xl mx-auto">
        <AppButton to="/" variant="outline">{{ $t('nav.home') }}</AppButton>
      </EmptyState>
    </section>
    <SiteClosing />
  </div>
</template>
