<script setup lang="ts">
/**
 * «المركز الإعلامي» (CMS-02) — GET /public/media: everything the council publishes, company by company. The page has no
 * search and says nowhere how many articles a company has: the council's administration asked for both to go (2026-12-29).
 */
definePageMeta({ layout: 'default', stage: true })
const { t } = useI18n()
// CMS — the page header (label, title, lead) is editable in admin → content (utils/pageSections.ts).
const header = await usePageContent('news')
const list = await useMediaList()
const { items, meta, ask, narrowed, pending, error } = list

const top = useTemplateRef<HTMLElement>('top')
const toTop = () => top.value?.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
const goPage = async (p: number) => { await list.set({ page: p > 1 ? String(p) : '' }); toTop() }
const only = async (key: string) => { await list.set({ publisher: key }); toTop() }

useSeo(() => ({ title: t('news.metaTitle'), description: header.text('lead', 'news.lead'), image: items.value[0]?.meta?.cover?.url ?? undefined }))
</script>

<template>
  <div>
    <PageHero :title="header.text('title', 'news.title')" :lead="header.text('lead', 'news.lead')" :image="PAGE_PHOTOS['news']" :photo="header.photo.value" />

    <section class="container-x pb-12 pt-8 md:pb-20 md:pt-12">
      <div ref="top" class="scroll-mt-28">
        <EmptyState v-if="error" icon="alert" :title="$t('directory.error.title')" :text="$t('directory.error.text')"><AppButton @click="list.refresh()">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
        <div v-else-if="pending && !items.length" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3" aria-busy="true"><span v-for="n in 6" :key="n" class="skeleton block h-80 !rounded-3xl" /></div>
        <template v-else-if="items.length">
          <PostGroups :items="items" :meta="meta" :only="!!ask.publisher" class="transition-opacity duration-200" :class="pending && 'opacity-50'" @only="only" />
          <Pagination v-if="meta" class="mt-12" quiet :page="meta.current_page" :last-page="meta.last_page" :total="meta.total" :per-page="meta.per_page" @update:page="goPage" />
        </template>
        <EmptyState v-else-if="narrowed" icon="search" :title="$t('news.find.none')" :text="$t('news.find.noneText')" class="mx-auto max-w-xl"><AppButton variant="secondary" @click="list.clear()">{{ $t('news.find.showAll') }}</AppButton></EmptyState>
        <EmptyState v-else :title="$t('news.empty')" :text="$t('news.emptyText')" class="mx-auto max-w-xl">
          <AppButton to="/" variant="outline">{{ $t('nav.home') }}</AppButton>
        </EmptyState>
      </div>
    </section>
    <SiteClosing button="news.join" />
  </div>
</template>
