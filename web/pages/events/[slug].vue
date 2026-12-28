<script setup lang="ts">
/** An article of the media centre that has a date and a place (CMS-02) — GET /public/events/{slug}; Event + BreadcrumbList JSON-LD. */
import type { ContentItem } from '~/types/api'
import type { PostPart } from '~/utils/mediaPost'

definePageMeta({ layout: 'default' })
const { t, locale } = useI18n()
const api = useApi()
const route = useRoute()
const localePath = useLocalePath()
const { date, dateTime } = useFormat()
const siteUrl = useSiteUrl()
const slug = String(route.params.slug ?? '')

// Only a real 404 from the API means "not found"; a throttled/failed request is retried once, then surfaces as 503
// (during the static build such a route is simply skipped and served by the SPA fallback instead of a false 404).
const fetchItem = () => api.get<{ data: ContentItem }>(`/public/events/${encodeURIComponent(slug)}`).then((r) => r.data)
const { data: event, error: fetchError } = await useAsyncData(`event-${slug}-${locale.value}`, () =>
  fetchItem().catch(async (e: { status?: number }) => {
    if (e?.status === 404) return null
    await new Promise((r) => setTimeout(r, 1500))
    return fetchItem()
  }),
)
if (!event.value) throw createError(fetchError.value ? { statusCode: 503, statusMessage: 'Service unavailable', fatal: true } : { statusCode: 404, statusMessage: 'Not found', fatal: true })

const title = computed(() => event.value?.title ?? event.value?.title_ar ?? '')
const body = computed(() => event.value?.body ?? event.value?.body_ar ?? '')
const html = computed(() => renderCmsBody(body.value))
// English page of an item without an English body: it shows the Arabic text, so it stays out of the index (the
// Arabic page is the original) and gets its own description instead of duplicating the Arabic one.
const untranslated = computed(() => locale.value === 'en' && /[؀-ۿ]/.test(body.value.slice(0, 400)))
const description = computed(() => (untranslated.value ? `${title.value}: ${t('news.lead')}` : event.value ? postLead(event.value, 160) : ''))
const cover = computed(() => event.value?.meta?.cover ?? null)
const coverAlt = computed(() => (locale.value === 'en' && cover.value?.alt_en ? cover.value.alt_en : cover.value?.alt_ar) || title.value)
const image = computed(() => cover.value?.url ?? firstBodyImage(body.value) ?? '/brand/og-image.jpg')
const isPast = computed(() => !!event.value && isPastEvent(event.value))
const shows = (part: PostPart) => !!event.value && postShows(event.value, part)
const when = (iso?: string | null) => (shows('time') ? dateTime(iso) : date(iso))
// an event that ends the same day repeats only the hour
const until = computed(() => {
  const { starts_at: a, ends_at: b } = event.value ?? {}
  if (!a || !b) return ''
  if (date(a) !== date(b)) return when(b)
  return shows('time') ? date(b, { hour: '2-digit', minute: '2-digit' }) : ''
})
const author = computed(() => event.value?.author ?? null)
const gallery = computed(() => event.value?.meta?.gallery ?? [])
// MTG-04 — on-platform registration (lazy form, status fetched client-side); MTG-05 — add to Google / Outlook / .ics.
const registrationEnabled = computed(() => !!(event.value as { registration_enabled?: boolean } | null)?.registration_enabled)
const hasFacts = computed(() => !!(event.value?.starts_at || event.value?.location || event.value?.location_url || event.value?.registration_url || registrationEnabled.value))
const calendarItem = computed(() => (event.value?.starts_at && shows('time') ? { title: title.value, starts_at: event.value.starts_at, ends_at: event.value.ends_at, location: event.value.location } : null))
const icsHref = `${useApiBase().baseURL}/public/events/${encodeURIComponent(slug)}/calendar.ics`
const abs = (u: string) => (u.startsWith('http') ? u : `${siteUrl}${u.startsWith('/') ? '' : '/'}${u}`)
const canonical = `${siteUrl}${localePath(`/events/${slug}`)}`
// the council's name as set in admin → settings
const { name: orgName } = usePlatformContact()

useSeo(() => ({
  title: title.value,
  description: description.value,
  noindex: untranslated.value,
  image: image.value,
  jsonLd: [
    // an event whose date is not announced has nothing to put in a search engine's calendar
    ...(event.value?.starts_at ? [{
      '@type': 'Event',
      name: title.value,
      description: description.value,
      image: [abs(image.value)],
      startDate: event.value?.starts_at ?? undefined,
      endDate: event.value?.ends_at ?? undefined,
      eventStatus: 'https://schema.org/EventScheduled',
      ...(shows('location') ? {
        eventAttendanceMode: event.value?.location ? 'https://schema.org/OfflineEventAttendanceMode' : 'https://schema.org/OnlineEventAttendanceMode',
        location: event.value?.location ? { '@type': 'Place', name: event.value.location, address: event.value.location } : { '@type': 'VirtualLocation', url: event.value?.location_url ?? event.value?.registration_url ?? canonical },
      } : {}),
      organizer: { '@type': 'Organization', name: orgName.value, url: siteUrl },
      ...(event.value?.registration_url ? { offers: { '@type': 'Offer', url: event.value.registration_url, availability: 'https://schema.org/InStock' } } : {}),
    }] : []),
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
  <div v-if="event">
    <PageHead :title="title" :crumbs="[{ to: '/', label: $t('nav.home') }, { to: '/news', label: $t('news.title') }]">
      <p v-if="event.category || event.starts_at || author" class="num">
        <span v-if="event.category" class="font-semibold text-accent-text">{{ event.category }}</span>
        <template v-if="event.starts_at"><i v-if="event.category" class="sep" aria-hidden="true" /><time class="font-semibold text-ink" :datetime="event.starts_at">{{ when(event.starts_at) }}</time></template>
        <template v-if="author"><i v-if="event.category || event.starts_at" class="sep" aria-hidden="true" />{{ $t('news.by', { name: author.name }) }}</template>
      </p>
    </PageHead>

    <section class="container-x section-y" :class="hasFacts ? 'grid items-start gap-10 lg:grid-cols-[1fr_20rem]' : '!max-w-3xl'">
      <div class="min-w-0">
        <figure v-if="cover?.url" class="mb-10" :class="!tallCover(cover) && 'pframe cover-frame'">
          <img :src="cover.url" :alt="coverAlt" :width="cover.width ?? 1200" :height="cover.height ?? 675" loading="eager" fetchpriority="high" decoding="async" :class="tallCover(cover) ? 'mx-auto h-auto' : 'object-cover aspect-video'" :style="{ maxWidth: tallCover(cover) ?? undefined }" class="w-full rounded-2xl border border-border bg-surface">
        </figure>
        <p v-if="event.summary" v-bind="arabicOn(locale, event.summary)" class="mb-8 text-lg font-medium leading-9 text-ink">{{ event.summary }}</p>
        <!-- eslint-disable-next-line vue/no-v-html -- body is sanitized/escaped by renderCmsBody -->
        <article v-if="html" v-bind="arabicOn(locale, body)" class="prose-basic text-base" v-html="html" />
        <PostGallery :images="gallery" :title="title" />
        <PostAuthor v-if="author && shows('author_box')" :author="author" />
        <div v-if="$btn('news.back')" class="mt-8"><AppButton to="/news" variant="outline">{{ $t('news.backToList') }}</AppButton></div>
      </div>

      <aside v-if="hasFacts" class="card card-pad lg:sticky lg:top-24">
        <dl class="space-y-5 text-base">
          <div v-if="event.starts_at"><dt class="text-sm text-muted">{{ $t('events.when') }}</dt><dd class="mt-1 font-bold num"><time :datetime="event.starts_at">{{ when(event.starts_at) }}</time><template v-if="until"> – <time :datetime="event.ends_at ?? undefined">{{ until }}</time></template></dd><dd v-if="shows('time')" class="mt-1 text-xs text-muted">{{ $t('events.zone') }}</dd></div>
          <div v-if="event.location || event.location_url"><dt class="text-sm text-muted">{{ $t('events.where') }}</dt><dd v-if="event.location" class="mt-1 font-bold">{{ event.location }}</dd><dd v-if="event.location_url" class="mt-1 text-sm"><a :href="event.location_url" target="_blank" rel="noopener noreferrer" class="link tap">{{ $t(event.location ? 'events.map' : 'events.online') }}</a></dd></div>
        </dl>
        <AppButton v-if="event.registration_url && !isPast && $btn('news.register')" :href="event.registration_url" target="_blank" rel="noopener noreferrer" variant="accent" block class="mt-6">{{ $t('events.register') }}</AppButton>
        <p v-else-if="isPast" class="mt-6 text-xs text-muted">{{ $t('events.ended') }}</p>
        <LazyEventRegistrationForm v-if="registrationEnabled && !isPast" :slug="slug" />
        <LazyAddToCalendar v-if="$btn('news.calendar') && calendarItem && !isPast" :item="calendarItem" :ics-href="icsHref" class="mt-6 pt-6 border-t border-border" />
      </aside>
    </section>
  </div>
</template>
