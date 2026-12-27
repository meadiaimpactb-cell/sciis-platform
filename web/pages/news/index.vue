<script setup lang="ts">
/** «المركز الإعلامي» (CMS-02) — GET /public/media: everything the council publishes in one list, pinned first, then the newest. */
import type { ContentItem, Paginated } from '~/types/api'

definePageMeta({ layout: 'default' })
const { t, locale } = useI18n()
// CMS — the page header (label, title, lead) is editable in admin → content (utils/pageSections.ts).
const header = await usePageContent('news')
const api = useApi()
const route = useRoute()
const router = useRouter()

const page = computed(() => Math.max(1, Number(route.query.page ?? 1) || 1))
/** The leading article takes a row of its own; 18 more fill whole rows of two and of three. */
const PER_PAGE = 19
type NewsResponse = { data: ContentItem[]; meta?: Paginated<ContentItem>['meta'] }
const { data, pending } = await useAsyncData<NewsResponse>(
  () => `news-list-${locale.value}-${page.value}`,
  () => api.get<NewsResponse>('/public/media', { page: page.value, per_page: PER_PAGE }).catch((): NewsResponse => ({ data: [] })),
  { watch: [page] },
)
const items = computed(() => data.value?.data ?? [])
const meta = computed(() => data.value?.meta)
const list = useTemplateRef<HTMLElement>('list')
const goPage = async (p: number) => {
  await router.push({ query: { ...route.query, page: p > 1 ? String(p) : undefined } })
  list.value?.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
}

useSeo(() => ({ title: t('news.metaTitle'), description: header.text('lead', 'news.lead'), image: items.value[0]?.meta?.cover?.url ?? undefined }))
</script>

<template>
  <div>
    <PageHero :title="header.text('title', 'news.title')" :lead="header.text('lead', 'news.lead')" :image="PAGE_PHOTOS['news']" :photo="header.photo.value" />

    <section ref="list" class="container-x section-y scroll-mt-8">
      <div v-if="pending && !items.length" class="text-muted">{{ $t('common.loading') }}</div>

      <template v-else-if="items.length">
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
          <PostCard v-for="(n, i) in items" :key="`${n.kind}-${n.id}`" :item="n" :wide="i === 0" :class="i === 0 && postShows(n, 'cover') && 'sm:col-span-2 lg:col-span-3'" />
        </div>
        <Pagination v-if="meta" class="mt-8" :page="meta.current_page" :last-page="meta.last_page" :total="meta.total" @update:page="goPage" />
      </template>

      <EmptyState v-else :title="$t('news.empty')" :text="$t('news.emptyText')" class="max-w-xl mx-auto">
        <AppButton to="/" variant="outline">{{ $t('nav.home') }}</AppButton>
      </EmptyState>
    </section>
    <SiteClosing button="news.join" />
  </div>
</template>
