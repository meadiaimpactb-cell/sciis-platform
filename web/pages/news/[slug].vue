<script setup lang="ts">
/** News detail (CMS-02) — GET /public/news/{slug}; author box (E-E-A-T), Article + BreadcrumbList JSON-LD. */
import type { ContentItem } from '~/types/api'

definePageMeta({ layout: 'default' })
const { t, locale } = useI18n()
const api = useApi()
const route = useRoute()
const localePath = useLocalePath()
const { date } = useFormat()
const siteUrl = useSiteUrl()
const slug = String(route.params.slug ?? '')

// Only a real 404 from the API means "not found"; a throttled/failed request is retried once, then surfaces as 503
// (during the static build such a route is simply skipped and served by the SPA fallback instead of a false 404).
const fetchItem = () => api.get<{ data: ContentItem }>(`/public/news/${encodeURIComponent(slug)}`).then((r) => r.data)
const { data: post, error: fetchError } = await useAsyncData(`news-${slug}-${locale.value}`, () =>
  fetchItem().catch(async (e: { status?: number }) => {
    if (e?.status === 404) return null
    await new Promise((r) => setTimeout(r, 1500))
    return fetchItem()
  }),
)
if (!post.value) throw createError(fetchError.value ? { statusCode: 503, statusMessage: 'Service unavailable', fatal: true } : { statusCode: 404, statusMessage: 'Not found', fatal: true })

const title = computed(() => post.value?.title ?? post.value?.title_ar ?? '')
const body = computed(() => post.value?.body ?? post.value?.body_ar ?? '')
const html = computed(() => renderCmsBody(body.value))
// English page of an item without an English body: it shows the Arabic text, so it stays out of the index (the
// Arabic page is the original) and gets its own description instead of duplicating the Arabic one.
const untranslated = computed(() => locale.value === 'en' && /[؀-ۿ]/.test(body.value.slice(0, 400)))
const description = computed(() => (untranslated.value ? `${title.value}: ${t('news.lead')}` : post.value ? postLead(post.value, 160) : ''))
const cover = computed(() => post.value?.meta?.cover ?? null)
const coverAlt = computed(() => (locale.value === 'en' && cover.value?.alt_en ? cover.value.alt_en : cover.value?.alt_ar) || title.value)
const image = computed(() => cover.value?.url ?? firstBodyImage(body.value) ?? '/brand/og-image.jpg')
const author = computed(() => post.value?.author ?? null)
const gallery = computed(() => post.value?.meta?.gallery ?? [])
// the day of a later edit, when the council shows it and it is another day than the publishing
const updatedOn = computed(() => {
  const p = post.value
  if (!p?.updated_at || !postShows(p, 'updated')) return null
  const day = date(p.updated_at)
  return day === date(p.published_at) ? null : day
})
const abs = (u: string) => (u.startsWith('http') ? u : `${siteUrl}${u.startsWith('/') ? '' : '/'}${u}`)
const canonical = `${siteUrl}${localePath(`/news/${slug}`)}`
// the council's name as set in admin → settings
const { name: orgName } = usePlatformContact()

useSeo(() => ({
  title: title.value,
  description: description.value,
  noindex: untranslated.value,
  image: image.value,
  type: 'article',
  publishedTime: post.value?.published_at ?? undefined,
  modifiedTime: post.value?.updated_at ?? undefined,
  jsonLd: [
    {
      '@type': 'Article',
      mainEntityOfPage: canonical,
      headline: title.value,
      description: description.value,
      image: [abs(image.value)],
      datePublished: post.value?.published_at ?? undefined,
      dateModified: post.value?.updated_at ?? post.value?.published_at ?? undefined,
      inLanguage: locale.value === 'ar' ? 'ar-SA' : 'en',
      // an item brought over from a company's own account is signed by the company, not by a person
      author: author.value && post.value?.meta?.source
        ? { '@type': 'Organization', name: author.value.name }
        : author.value
        ? { '@type': 'Person', name: author.value.name, jobTitle: author.value.title ?? undefined, description: author.value.bio ?? undefined, image: author.value.avatar_url ?? undefined, sameAs: author.value.linkedin_url ? [author.value.linkedin_url] : undefined }
        : { '@type': 'Organization', name: orgName.value, url: siteUrl },
      publisher: { '@type': 'Organization', name: orgName.value, url: siteUrl, logo: { '@type': 'ImageObject', url: `${siteUrl}/brand/logo.png`, width: 900, height: 306 } },
    },
    {
      '@type': 'BreadcrumbList',
      itemListElement: [
        { '@type': 'ListItem', position: 1, name: t('nav.home'), item: `${siteUrl}${localePath('/')}` },
        { '@type': 'ListItem', position: 2, name: t('news.title'), item: `${siteUrl}${localePath('/news')}` },
        { '@type': 'ListItem', position: 3, name: title.value, item: canonical },
      ],
    },
  ],
}))
</script>

<template>
  <div v-if="post">
    <PageHead :title="title" :crumbs="[{ to: '/', label: $t('nav.home') }, { to: '/news', label: $t('news.title') }]">
      <p v-if="post.category || post.published_at || author" class="num">
        <span v-if="post.category" class="font-semibold text-accent-text">{{ post.category }}</span>
        <template v-if="post.published_at"><i v-if="post.category" class="sep" aria-hidden="true" /><time :datetime="post.published_at">{{ $t('news.publishedOn', { date: date(post.published_at) }) }}</time></template>
        <template v-if="updatedOn"><i class="sep" aria-hidden="true" />{{ $t('news.updatedOn', { date: updatedOn }) }}</template>
        <template v-if="author"><i v-if="post.category || post.published_at" class="sep" aria-hidden="true" />{{ $t('news.by', { name: author.name }) }}</template>
      </p>
    </PageHead>

    <section class="container-x max-w-3xl pb-20 pt-12 md:pb-[6.25rem]">
      <figure v-if="cover?.url" class="mb-10" :class="!tallCover(cover) && 'pframe cover-frame'">
        <img :src="cover.url" :alt="coverAlt" :width="cover.width ?? 1200" :height="cover.height ?? 675" loading="eager" fetchpriority="high" decoding="async" :class="tallCover(cover) ? 'mx-auto h-auto border border-border' : 'object-cover aspect-video'" :style="{ maxWidth: tallCover(cover) ?? undefined }" class="w-full rounded-2xl bg-surface">
      </figure>
      <p v-if="post.summary" v-bind="arabicOn(locale, post.summary)" class="mb-8 text-lg font-medium leading-9 text-ink">{{ post.summary }}</p>
      <!-- eslint-disable-next-line vue/no-v-html -- body is sanitized/escaped by renderCmsBody -->
      <article v-bind="arabicOn(locale, body)" class="prose-basic text-base" v-html="html" />

      <PostGallery :images="gallery" :title="title" />
      <PostAuthor v-if="author && postShows(post, 'author_box')" :author="author" />

      <div v-if="$btn('news.back')" class="mt-8"><AppButton to="/news" variant="outline">{{ $t('news.backToList') }}</AppButton></div>
    </section>
  </div>
</template>
