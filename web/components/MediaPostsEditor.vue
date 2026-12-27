<script setup lang="ts">
/**
 * Admin → content → «المركز الإعلامي»: everything the council publishes in one list (search, published / scheduled / draft, publish, pin, delete)
 * and the form: text, dates and place, cover and photo album, author, category, and a switch for every part a visitor
 * sees. What is switched off is left out by the API itself. An article with a date and a place (`dated`, chosen when it is
 * added) is kept with the events, so people can register for it; nobody has to know the difference.
 */
import { z, type ZodType } from 'zod'
import type { ContentAuthor, ContentImage, ContentItem, Paginated } from '~/types/api'
import { displayOf, PARTS_OF, postPath, postState, type PostDisplay } from '~/utils/mediaPost'
import { imageFileError, optionalSlugField, optionalText, optionalUrl, RULES, vmsg, withProtocol } from '~/utils/validation'
import { parseApiError } from '~/utils/apiError'
import { contentLink } from '~/utils/adminContent'
import { preparePhoto } from '~/utils/photoFile'
import { confirmDialog, toastApiError, toastError, toastSuccess } from '~/utils/notify'

const { t } = useI18n()
const api = useApi()
const localePath = useLocalePath()
const { date, dateTime } = useFormat()
const k = (key: string, params: Record<string, unknown> = {}) => t(`admin.content.media.${key}`, params)

const GALLERY_MAX = 20
const SUMMARY_MAX = 400
type State = 'all' | 'published' | 'scheduled' | 'draft'
interface Meta { current_page: number; last_page: number; total: number; counts?: Record<State, number>; authors?: ContentAuthor[]; categories?: { ar: string; en: string | null }[]; publishers?: { key: string; name: string | null }[] }

// ---------------------------------------------------------------- the list
const items = ref<ContentItem[] | null>(null)
const meta = ref<Meta>({ current_page: 1, last_page: 1, total: 0 })
const failed = ref(false)
const state = ref<State>('all')
const q = ref('')
const company = ref('')
const page = ref(1)
let asked = 0
const load = async () => {
  const mine = ++asked
  failed.value = false
  try {
    const r = await api.get<{ data: ContentItem[]; meta: Paginated<ContentItem>['meta'] & Meta }>('/admin/content/media', { page: page.value, per_page: 15, state: state.value === 'all' ? undefined : state.value, q: q.value.trim() || undefined, publisher: company.value || undefined })
    if (mine !== asked) return
    items.value = r.data
    meta.value = r.meta
    if (!r.data.length && page.value > 1) page.value = Math.max(1, r.meta.last_page)
  } catch { if (mine === asked) failed.value = true }
}
onMounted(load)
watch(page, load)
const first = () => { if (page.value === 1) void load(); else page.value = 1 }
watch([state, company], first)
/** «ترتيب الجهات»: whose news comes first on the visitor's page. */
const ordering = ref(false)
let typing: ReturnType<typeof setTimeout> | undefined
watch(q, () => { clearTimeout(typing); typing = setTimeout(first, 300) })
onBeforeUnmount(() => clearTimeout(typing))
const tabs = computed(() => (['all', 'published', 'scheduled', 'draft'] as const).map((s) => ({ key: s, label: k(`state.${s}`), count: meta.value.counts?.[s] })))
const nothingYet = computed(() => !items.value?.length && state.value === 'all' && !company.value && !q.value.trim())

const TONE = { published: 'approved', scheduled: 'in_progress', draft: 'pending' } as const
const nameOf = (c: ContentItem) => c.title_ar || c.title || c.slug
const whenOf = (c: ContentItem) => (c.starts_at ? k('heldOn', { when: dateTime(c.starts_at) }) : c.published_at ? date(c.published_at) : k('noDate'))
/** Articles and dated ones are numbered apart: the address of an item needs both. */
const refOf = (c: ContentItem) => `${c.kind === 'events' ? 'events' : 'news'}/${c.id}`

const busy = ref<string | null>(null)
const patch = async (c: ContentItem, body: Record<string, unknown>, done: string) => {
  busy.value = refOf(c)
  try {
    await api.patch(`/admin/content/${refOf(c)}`, body)
    void toastSuccess(k(done, { name: nameOf(c) }))
    await load()
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
/** A scheduled item goes out at once: its publishing date becomes now. */
const publish = (c: ContentItem) => (postState(c) === 'published'
  ? patch(c, { is_published: false }, 'hiddenNow')
  : patch(c, { is_published: true, ...(postState(c) === 'scheduled' ? { published_at: new Date().toISOString() } : {}) }, 'shownNow'))
const remove = async (c: ContentItem) => {
  if (c.registrations_count) return void toastError(k('hasRegistrations', { n: c.registrations_count }))
  if (!(await confirmDialog(k('deleteTitle', { name: nameOf(c) }), k('deleteText'), k('deleteYes'), 'danger'))) return
  busy.value = refOf(c)
  try {
    await api.del(`/admin/content/${refOf(c)}`)
    void toastSuccess(k('deleted', { name: nameOf(c) }))
    await load()
  } catch (e) {
    const p = parseApiError(e)
    void toastError(Object.values(p.errors)[0] ?? p.message)
  } finally { busy.value = null }
}

// ---------------------------------------------------------------- the form
const blank = () => ({
  dated: false,
  title_ar: '', title_en: '', summary_ar: '', summary_en: '', body_ar: '', body_en: '', category_ar: '', category_en: '', slug: '',
  is_published: true, published_at: '', is_pinned: false, listing_id: '',
  starts_at: '', ends_at: '', location: '', location_en: '', location_url: '', registration_url: '', audience: 'public' as string,
  author_name: '', author_title: '', author_bio: '', author_avatar_url: '', author_linkedin_url: '',
  cover: null as ContentImage | null, gallery: [] as ContentImage[], display: displayOf() as PostDisplay,
})
type Model = ReturnType<typeof blank>
const need = (label: () => string) => (v: string | null | undefined, ctx: z.RefinementCtx) => { if (!v?.trim()) ctx.addIssue({ code: 'custom', message: vmsg('requiredNamed', { field: label() }) }) }
const image = z.looseObject({ url: z.string(), alt_ar: optionalText(RULES.titleMax), alt_en: optionalText(RULES.titleMax) })
const schema = z.object({
  dated: z.boolean(),
  title_ar: optionalText(RULES.titleMax).superRefine(need(() => k('form.title'))),
  title_en: optionalText(RULES.titleMax),
  summary_ar: optionalText(SUMMARY_MAX), summary_en: optionalText(SUMMARY_MAX),
  body_ar: z.string(), body_en: z.string(),
  category_ar: optionalText(RULES.cmsSectorMax), category_en: optionalText(RULES.cmsSectorMax),
  slug: optionalSlugField,
  is_published: z.boolean(), published_at: z.string(), is_pinned: z.boolean(), listing_id: z.string().nullish(),
  starts_at: z.string(),
  ends_at: z.string(),
  location: optionalText(RULES.cmsLocationMax), location_en: optionalText(RULES.cmsLocationMax),
  location_url: optionalUrl(RULES.cmsUrlMax, true), registration_url: optionalUrl(RULES.urlMax, true), audience: z.string().nullish(),
  author_name: optionalText(RULES.cmsAuthorNameMax), author_title: optionalText(RULES.cmsAuthorTitleMax), author_bio: optionalText(RULES.noteMax),
  author_avatar_url: optionalText(RULES.cmsUrlMax), author_linkedin_url: optionalUrl(RULES.cmsUrlMax, true),
  cover: image.nullable(), gallery: z.array(image), display: z.record(z.string(), z.boolean()),
})
  .refine((v) => !v.dated || !!v.starts_at.trim(), { path: ['starts_at'], error: () => vmsg('requiredNamed', { field: k('form.startsAt') }) })
  .refine((v) => !v.dated || !v.starts_at || !v.ends_at || v.ends_at > v.starts_at, { path: ['ends_at'], error: () => vmsg('endAfterStart') })
const pform = useZodForm(schema as unknown as ZodType<Model>, blank(), { aliases: { 'meta.cover.alt_ar': 'cover.alt_ar', 'meta.gallery': 'gallery', 'meta.display': 'display' } })
const form = pform.values
const err = computed(() => pform.errors.value)
const open = ref(false)
const editing = ref<ContentItem | null>(null)
let stored = ''
const start = (c: ContentItem | null) => {
  editing.value = c
  const empty = blank() as Record<string, unknown>
  const from = c as Record<string, unknown> | null
  pform.reset(c
    ? {
        ...Object.fromEntries(Object.keys(empty).map((key) => [key, from![key] ?? empty[key]])),
        dated: c.kind === 'events',
        // the date fields hold Riyadh wall time, as it is shown everywhere (utils/platformTime)
        published_at: momentToField(c.published_at), starts_at: momentToField(c.starts_at), ends_at: momentToField(c.ends_at),
        listing_id: c.listing?.id ?? '', cover: c.meta?.cover ?? null, gallery: c.meta?.gallery ?? [], display: displayOf(c.display),
      } as Model
    : undefined)
  stored = JSON.stringify(form)
  open.value = true
  void loadListings()
}
// «تعديل هذه الصفحة» on an article or an event opens it here: ?item=news/<slug>
const route = useRoute()
const router = useRouter()
const openAsked = async () => {
  const asked = /^(news|events)\/(.+)$/.exec(String(route.query.item ?? ''))
  if (!asked) return
  try {
    const found = (await api.get<{ data: ContentItem[] }>(`/admin/content/${asked[1]}`, { slug: asked[2] })).data.find((c) => c.slug === asked[2])
    if (found) start({ ...found, kind: asked[1] as 'news' | 'events' })
    else void toastError(k('itemGone'))
  } catch (e) { void toastApiError(e) }
}
onMounted(openAsked)
watch(() => route.query.item, (v) => { if (v) void openAsked() })
// closed: a reload of the list must not open it again
watch(open, (v) => { if (!v && route.query.item) void router.replace({ query: { ...route.query, item: undefined } }) })
let asking = false
const close = async () => {
  if (asking) return
  if (JSON.stringify(form) !== stored) {
    asking = true
    const leave = await confirmDialog(k('form.leaveTitle'), k('form.leaveText'), k('form.leaveYes'), 'warning')
    asking = false
    if (!leave) return
  }
  open.value = false
}
const text = (v?: string | null) => (v ?? '').trim() || null
const moment = (v: string) => text(fieldToMoment(v))
const payload = (v: Model): Record<string, unknown> => ({
  ...Object.fromEntries((['title_en', 'summary_ar', 'summary_en', 'body_ar', 'body_en', 'category_ar', 'category_en', 'author_name', 'author_title', 'author_bio', 'author_avatar_url'] as const).map((key) => [key, text(v[key])])),
  title_ar: v.title_ar.trim(),
  ...(text(v.slug) ? { slug: text(v.slug) } : {}),
  is_published: v.is_published, published_at: moment(v.published_at), listing_id: v.listing_id || null,
  author_linkedin_url: withProtocol(v.author_linkedin_url),
  is_pinned: v.is_pinned,
  ...(!v.dated
    ? {}
    : { starts_at: moment(v.starts_at), ends_at: moment(v.ends_at), location: text(v.location), location_en: text(v.location_en), location_url: withProtocol(v.location_url), registration_url: withProtocol(v.registration_url), audience: v.audience || 'public' }),
  meta: { cover: v.cover, gallery: v.gallery, display: v.display },
})
const save = () => pform.submit(async (v) => {
  const name = v.title_ar.trim()
  if (editing.value) await api.patch(`/admin/content/${refOf(editing.value)}`, payload(v))
  else await api.post(`/admin/content/${v.dated ? 'events' : 'news'}`, payload(v))
  void toastSuccess(k(editing.value ? 'saved' : v.is_published ? 'added' : 'addedDraft', { name }))
  open.value = false
  await load()
})
const waits = computed(() => form.is_published && !!form.published_at && new Date(fieldToMoment(form.published_at)).getTime() > Date.now())
const publishNote = computed(() => (!form.is_published ? k('form.draftNote') : waits.value ? k('form.scheduledNote', { when: dateTime(fieldToMoment(form.published_at)) }) : k('form.publishedNote')))

// ---------------------------------------------------------------- photos
const uploading = ref<{ what: 'cover' | 'gallery' | 'avatar'; n: number; of: number } | null>(null)
const send = async (picked: File): Promise<ContentImage | null> => {
  const file = RULES.cmsImageMime.test(picked.type) ? await preparePhoto(picked) : picked
  const problem = imageFileError(file, RULES.cmsImageMaxMb, RULES.cmsImageMime)
  if (problem) { void toastError(`${picked.name}: ${problem}`); return null }
  try {
    const fd = new FormData()
    fd.append('file', file)
    return (await api.post<{ data: ContentImage }>('/admin/content/media', fd)).data
  } catch (e) {
    void toastError(Object.values(parseApiError(e).errors)[0] ?? t('notify.uploadFailed'))
    return null
  }
}
const take = async (what: 'cover' | 'gallery' | 'avatar', files: File[]) => {
  if (uploading.value || !files.length) return
  const room = what === 'gallery' ? GALLERY_MAX - form.gallery.length : 1
  if (files.length > room) void toastError(k('form.galleryMax', { n: GALLERY_MAX }))
  const list = files.slice(0, room)
  for (const [i, f] of list.entries()) {
    uploading.value = { what, n: i + 1, of: list.length }
    const img = await send(f)
    if (!img) continue
    if (what === 'cover') form.cover = { ...img, alt_ar: form.cover?.alt_ar ?? '', alt_en: form.cover?.alt_en ?? '' }
    else if (what === 'avatar') form.author_avatar_url = img.url
    else form.gallery.push({ ...img, alt_ar: '', alt_en: '' })
  }
  uploading.value = null
}
const onPick = (what: 'cover' | 'gallery' | 'avatar', ev: Event) => {
  const input = ev.target as HTMLInputElement
  const files = [...(input.files ?? [])]
  input.value = ''
  void take(what, files)
}
const over = ref(false)
const onDrop = (ev: DragEvent) => { over.value = false; void take('gallery', [...(ev.dataTransfer?.files ?? [])]) }
const movePhoto = (i: number, by: -1 | 1) => { const [p] = form.gallery.splice(i, 1); form.gallery.splice(i + by, 0, p!) }
/** The photo becomes the cover; the cover it replaces takes its place in the album. */
const asCover = (i: number) => {
  const was = form.cover
  const [p] = form.gallery.splice(i, 1)
  form.cover = p!
  if (was) form.gallery.splice(i, 0, was)
}

// ---------------------------------------------------------------- author, category, listing
const uid = useId()
const authors = computed(() => meta.value.authors ?? [])
const categories = computed(() => meta.value.categories ?? [])
/** A writer the council used before: their details come with the name. */
const onAuthor = () => {
  const known = authors.value.find((a) => a.name === form.author_name.trim())
  if (!known) return
  Object.assign(form, { author_title: known.title ?? '', author_bio: known.bio ?? '', author_avatar_url: known.avatar_url ?? '', author_linkedin_url: known.linkedin_url ?? '' })
}
const onCategory = () => { const known = categories.value.find((c) => c.ar === form.category_ar.trim()); if (known?.en) form.category_en = known.en }
const listings = ref<{ id: string; name: string }[] | null>(null)
const loadListings = async () => {
  if (listings.value) return
  listings.value = await api.get<{ data: { id: string; name: string }[] }>('/admin/listings', { state: 'published', per_page: 100 }).then((r) => r.data).catch(() => [])
}
const listingOptions = computed(() => {
  const rows = [...(listings.value ?? [])]
  const mine = editing.value?.listing
  if (mine && !rows.some((r) => r.id === mine.id)) rows.unshift(mine)
  return rows.map((r) => ({ value: r.id, label: r.name }))
})
const audiences = computed(() => (['public', 'members', 'partners'] as const).map((a) => ({ value: a, label: t(`ladm.content.audience.${a}`) })))

/** What a visitor will see in the list, with the hidden parts already left out. */
const preview = computed<ContentItem>(() => {
  const d = form.display
  return {
    id: editing.value?.id ?? 0, slug: '', is_published: true, title: form.title_ar || k('form.title'), title_ar: form.title_ar,
    body: form.body_ar, summary: d.summary ? text(form.summary_ar) : null, category: d.category ? text(form.category_ar) : null,
    published_at: d.date ? (moment(form.published_at) ?? new Date().toISOString()) : null, author: d.author && text(form.author_name) ? { name: form.author_name } : null,
    starts_at: form.dated && d.date ? moment(form.starts_at) : null, location: form.dated && d.location ? text(form.location) : null,
    meta: { cover: form.cover }, display: d,
  }
})
</script>

<template>
  <div class="card card-pad">
    <div class="flex flex-wrap items-center gap-3">
      <input v-model="q" type="search" class="input max-w-sm" :placeholder="k('search')" :aria-label="k('search')">
      <select v-if="meta.publishers?.length" v-model="company" class="input !w-auto max-w-full" :aria-label="$t('news.find.company')">
        <option value="">{{ k('companies.all') }}</option>
        <option v-for="c in meta.publishers" :key="c.key" :value="c.key">{{ c.name ?? $t('news.council') }}</option>
      </select>
      <AppButton variant="secondary" @click="ordering = true"><UiIcon name="list" />{{ k('companies.title') }}</AppButton>
      <AppButton class="ms-auto" @click="start(null)"><UiIcon name="plus" />{{ k('add') }}</AppButton>
    </div>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
      <Tabs :model-value="state" :tabs="tabs" variant="pills" class="max-w-full" @update:model-value="state = $event as State" />
      <div class="flex flex-wrap gap-x-6 text-sm">
        <NuxtLink :to="localePath('/news')" target="_blank" class="link inline-flex min-h-11 items-center">{{ k('view') }}</NuxtLink>
        <NuxtLink :to="contentLink('sections', 'news')" class="link inline-flex min-h-11 items-center">{{ k('editCopy') }}</NuxtLink>
        <NuxtLink :to="localePath('/app/admin/events')" class="link inline-flex min-h-11 items-center">{{ $t('portal.nav.events') }}</NuxtLink>
      </div>
    </div>

    <EmptyState v-if="failed" icon="alert" class="mt-6" :title="$t('directory.error.title')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <div v-else-if="!items" class="mt-6 space-y-3" aria-busy="true"><span v-for="n in 4" :key="n" class="skeleton block h-20 rounded-xl" /></div>
    <EmptyState v-else-if="nothingYet" icon="file" class="mt-6" :title="k('emptyTitle')" :text="k('emptyText')"><AppButton @click="start(null)">{{ k('add') }}</AppButton></EmptyState>
    <p v-else-if="!items.length" class="py-10 text-center text-muted">{{ k('noMatch') }}</p>
    <ul v-else class="mp">
      <li v-for="c in items" :key="refOf(c)" class="mp__row" :aria-busy="busy === refOf(c)">
        <span class="mp__pic"><img v-if="c.meta?.cover?.url" :src="c.meta.cover.url" alt="" width="112" height="72" loading="lazy" decoding="async"><UiIcon v-else name="image" class="!h-6 !w-6 text-muted" /></span>
        <div class="min-w-0">
          <p class="mp__name">{{ nameOf(c) }}</p>
          <p class="mp__facts num">
            <AppBadge kind="generic" :value="TONE[postState(c)]" :label="postState(c) === 'scheduled' ? k('scheduledFor', { when: dateTime(c.published_at) }) : k(`state.${postState(c)}`)" />
            <span>{{ whenOf(c) }}</span>
            <span v-if="c.category_ar">{{ c.category_ar }}</span>
            <span v-if="c.author_name">{{ $t('news.by', { name: c.author_name }) }}</span>
            <span v-if="c.meta?.gallery?.length">{{ $t('admin.content.media.photos', c.meta.gallery.length) }}</span>
            <span v-if="c.is_pinned" class="font-semibold text-accent-text">{{ k('pinned') }}</span>
          </p>
        </div>
        <div class="mp__acts">
          <AppButton size="sm" variant="outline" :disabled="busy === refOf(c)" @click="publish(c)">{{ k(postState(c) === 'published' ? 'hide' : 'show') }}</AppButton>
          <button type="button" class="icon-btn" :class="c.is_pinned && '!text-accent-text'" :aria-pressed="!!c.is_pinned" :aria-label="k(c.is_pinned ? 'unpin' : 'pin', { name: nameOf(c) })" :disabled="busy === refOf(c)" @click="patch(c, { is_pinned: !c.is_pinned }, c.is_pinned ? 'unpinnedNow' : 'pinnedNow')"><UiIcon name="bookmark" /></button>
          <a v-if="postState(c) === 'published' && (c.kind !== 'events' || c.audience === 'public')" :href="localePath(postPath(c))" target="_blank" class="icon-btn" :aria-label="k('open', { name: nameOf(c) })"><UiIcon name="eye" /></a>
          <button type="button" class="icon-btn" :aria-label="k('edit', { name: nameOf(c) })" @click="start(c)"><UiIcon name="pencil" /></button>
          <button type="button" class="icon-btn hover:!text-danger" :aria-label="k('delete', { name: nameOf(c) })" :disabled="busy === refOf(c)" @click="remove(c)"><UiIcon name="trash" /></button>
        </div>
      </li>
    </ul>
    <Pagination v-model:page="page" class="mt-5" :last-page="meta.last_page" :total="meta.total" :per-page="15" />
    <MediaPublishersDialog :open="ordering" @close="ordering = false" @saved="load" />

    <Modal :open="open" :title="k(editing ? 'editTitle' : 'add')" size="lg" @close="close">
      <form class="mpf" novalidate @submit.prevent="save">
        <section>
          <h3>{{ k('form.text') }}</h3>
          <FormField v-model="form.title_ar" name="title_ar" :label="k('form.title')" :error="err.title_ar" :maxlength="RULES.titleMax" required data-autofocus />
          <FormField v-model="form.summary_ar" name="summary_ar" type="textarea" :rows="2" :label="k('form.summary')" :help="k('form.summaryHelp')" :error="err.summary_ar" :maxlength="SUMMARY_MAX" />
          <PostBodyField v-model="form.body_ar" name="body_ar" :label="k('form.body')" :error="err.body_ar" />
        </section>

        <section v-if="!editing || form.dated">
          <h3>{{ k('form.whenWhere') }}</h3>
          <div v-if="!editing">
            <label class="mpf__switch"><input v-model="form.dated" type="checkbox" name="dated" :aria-describedby="`${uid}-dated`">{{ k('form.dated') }}</label>
            <p :id="`${uid}-dated`" class="help !mt-0">{{ k('form.datedHelp') }}</p>
          </div>
          <div v-if="form.dated" class="grid gap-4 sm:grid-cols-2">
            <FormField v-model="form.starts_at" name="starts_at" type="datetime-local" :label="k('form.startsAt')" :help="$t('events.zone')" :error="err.starts_at" required />
            <FormField v-model="form.ends_at" name="ends_at" type="datetime-local" :label="k('form.endsAt')" :error="err.ends_at" />
            <FormField v-model="form.location" name="location" :label="k('form.location')" :help="k('form.locationHelp')" :error="err.location" :maxlength="RULES.cmsLocationMax" />
            <FormField v-model="form.location_url" name="location_url" :label="k('form.locationUrl')" :help="k('form.locationUrlHelp')" :error="err.location_url" ltr autocomplete="off" />
            <FormField v-model="form.registration_url" name="registration_url" :label="k('form.registrationUrl')" :help="k('form.registrationHelp')" :error="err.registration_url" ltr autocomplete="off" />
            <FormField v-model="form.audience" name="audience" type="select" :label="$t('ladm.content.audienceLabel')" :help="$t('ladm.content.audienceHelp')" :options="audiences" />
          </div>
        </section>

        <section>
          <h3>{{ k('form.photos') }}</h3>
          <div class="grid gap-4 sm:grid-cols-[15rem_minmax(0,1fr)]">
            <div class="mpf__cover" :aria-busy="uploading?.what === 'cover'">
              <img v-if="form.cover" :src="form.cover.url" alt="" :class="tallCover(form.cover) && 'is-whole'"><UiIcon v-else name="image" class="!h-7 !w-7 text-muted" />
              <span v-if="uploading?.what === 'cover'" class="skeleton absolute inset-0" />
            </div>
            <div class="min-w-0">
              <p class="label">{{ k('form.cover') }}</p>
              <p class="help !mt-0">{{ k('form.coverHelp') }}</p>
              <div class="mt-3 flex flex-wrap gap-2">
                <label class="btn-file" :class="uploading && 'pointer-events-none opacity-60'"><UiIcon name="upload" />{{ k(form.cover ? 'form.replace' : 'form.pick') }}<input type="file" class="sr-only" accept=".jpg,.jpeg,.png,.webp,.gif" :aria-label="k('form.cover')" :disabled="!!uploading" @change="onPick('cover', $event)"></label>
                <AppButton v-if="form.cover" size="sm" variant="ghost" @click="form.cover = null">{{ k('form.remove') }}</AppButton>
              </div>
              <FormField v-if="form.cover" v-model="form.cover.alt_ar" name="cover.alt_ar" class="mt-3" :label="k('form.alt')" :error="err['cover.alt_ar']" :maxlength="RULES.titleMax" />
            </div>
          </div>
          <div>
            <p class="label">{{ k('form.gallery') }} <span class="num font-normal text-muted">{{ form.gallery.length }} / {{ GALLERY_MAX }}</span></p>
            <p class="help !mt-0">{{ k('form.galleryHelp') }}</p>
            <ul v-if="form.gallery.length" class="mpf__album">
              <li v-for="(p, i) in form.gallery" :key="p.url">
                <img :src="p.url" alt="" loading="lazy" decoding="async">
                <input v-model="p.alt_ar" class="input !h-10 text-sm" :placeholder="k('form.caption')" :aria-label="k('form.captionOf', { n: i + 1 })" :maxlength="RULES.titleMax">
                <div class="flex justify-between">
                  <button type="button" class="icon-btn" :disabled="i === 0" :aria-label="k('form.photoUp', { n: i + 1 })" @click="movePhoto(i, -1)"><UiIcon name="M9 6l6 6-6 6" class="ltr:rotate-180" /></button>
                  <button type="button" class="icon-btn" :disabled="i === form.gallery.length - 1" :aria-label="k('form.photoDown', { n: i + 1 })" @click="movePhoto(i, 1)"><UiIcon name="M15 6l-6 6 6 6" class="ltr:rotate-180" /></button>
                  <button type="button" class="icon-btn" :aria-label="k('form.asCover', { n: i + 1 })" @click="asCover(i)"><UiIcon name="star" /></button>
                  <button type="button" class="icon-btn hover:!text-danger" :aria-label="k('form.photoRemove', { n: i + 1 })" @click="form.gallery.splice(i, 1)"><UiIcon name="trash" /></button>
                </div>
              </li>
            </ul>
            <div v-if="form.gallery.length < GALLERY_MAX" class="mpf__drop" :class="over && 'mpf__drop--over'" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="onDrop">
              <label class="btn-file" :class="uploading && 'pointer-events-none opacity-60'"><UiIcon name="upload" />{{ k('form.galleryPick') }}<input type="file" multiple class="sr-only" accept=".jpg,.jpeg,.png,.webp,.gif" :aria-label="k('form.gallery')" :disabled="!!uploading" @change="onPick('gallery', $event)"></label>
              <p class="text-sm text-muted" role="status">{{ uploading?.what === 'gallery' ? k('form.uploading', { n: uploading.n, of: uploading.of }) : k('form.galleryDrop') }}</p>
            </div>
            <p v-if="err.gallery" class="error-text" role="alert">{{ err.gallery }}</p>
          </div>
        </section>

        <section>
          <h3>{{ k('form.author') }}</h3>
          <div class="grid gap-4 sm:grid-cols-2">
            <div class="min-w-0">
              <label class="label" :for="`${uid}-author`">{{ $t('admin.content.author.name') }}</label>
              <input :id="`${uid}-author`" v-model="form.author_name" class="input" :list="`${uid}-authors`" :maxlength="RULES.cmsAuthorNameMax" autocomplete="off" :aria-describedby="`${uid}-author-help`" @change="onAuthor">
              <datalist :id="`${uid}-authors`"><option v-for="a in authors" :key="a.name" :value="a.name" /></datalist>
              <p :id="`${uid}-author-help`" class="help">{{ k('form.authorHelp') }}</p>
            </div>
            <FormField v-model="form.author_title" name="author_title" :label="$t('admin.content.author.jobTitle')" :error="err.author_title" :maxlength="RULES.cmsAuthorTitleMax" />
          </div>
          <template v-if="form.author_name.trim()">
            <div class="flex flex-wrap items-center gap-4">
              <span class="mpf__face" :aria-busy="uploading?.what === 'avatar'"><img v-if="form.author_avatar_url" :src="form.author_avatar_url" alt=""><UiIcon v-else name="user" class="!h-6 !w-6 text-muted" /></span>
              <label class="btn-file" :class="uploading && 'pointer-events-none opacity-60'"><UiIcon name="upload" />{{ k('form.avatar') }}<input type="file" class="sr-only" accept=".jpg,.jpeg,.png,.webp" :disabled="!!uploading" @change="onPick('avatar', $event)"></label>
              <AppButton v-if="form.author_avatar_url" size="sm" variant="ghost" @click="form.author_avatar_url = ''">{{ k('form.remove') }}</AppButton>
            </div>
            <FormField v-model="form.author_bio" name="author_bio" type="textarea" :rows="2" :label="$t('admin.content.author.bio')" :error="err.author_bio" :maxlength="RULES.noteMax" />
            <FormField v-model="form.author_linkedin_url" name="author_linkedin_url" :label="$t('admin.content.author.linkedin')" :error="err.author_linkedin_url" ltr autocomplete="off" />
          </template>
        </section>

        <section>
          <h3>{{ k('form.sorting') }}</h3>
          <div class="grid gap-4 sm:grid-cols-2">
            <div class="min-w-0">
              <label class="label" :for="`${uid}-cat`">{{ k('form.category') }}</label>
              <input :id="`${uid}-cat`" v-model="form.category_ar" class="input" :list="`${uid}-cats`" :maxlength="RULES.cmsSectorMax" autocomplete="off" :aria-describedby="`${uid}-cat-help`" @change="onCategory">
              <datalist :id="`${uid}-cats`"><option v-for="c in categories" :key="c.ar" :value="c.ar" /></datalist>
              <p :id="`${uid}-cat-help`" class="help">{{ k('form.categoryHelp') }}</p>
            </div>
            <FormField v-model="form.listing_id" name="listing_id" type="select" :label="$t('ladm.content.listing')" :help="$t('ladm.content.listingHelp')" :options="listingOptions" />
          </div>
        </section>

        <section>
          <h3>{{ k('form.display') }}</h3>
          <p class="help !mt-0">{{ k('form.displayHelp') }}</p>
          <div class="grid gap-x-6 sm:grid-cols-2">
            <label v-for="p in PARTS_OF[form.dated ? 'events' : 'news']" :key="p" class="mpf__switch"><input v-model="form.display[p]" type="checkbox" :name="`display.${p}`">{{ k(`parts.${p === 'date' && form.dated ? 'dateHeld' : p}`) }}</label>
          </div>
        </section>

        <section>
          <h3>{{ k('form.publishing') }}</h3>
          <div class="grid gap-x-6 sm:grid-cols-2">
            <label class="mpf__switch"><input v-model="form.is_published" type="checkbox" name="is_published">{{ k('form.published') }}</label>
            <label class="mpf__switch"><input v-model="form.is_pinned" type="checkbox" name="is_pinned">{{ k('form.pin') }}</label>
          </div>
          <FormField v-model="form.published_at" name="published_at" type="datetime-local" class="sm:max-w-xs" :label="k('form.publishedAt')" :help="k('form.publishedAtHelp')" :error="err.published_at" />
          <p class="text-sm font-medium text-ink" role="status">{{ publishNote }}</p>
        </section>

        <details class="rounded-xl border border-border px-4">
          <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-3 font-semibold text-ink kbd-focus">{{ k('form.english') }}<UiIcon name="chevron-down" class="mpf__chev" /></summary>
          <div class="space-y-4 pb-4 pt-2">
            <p class="help !mt-0">{{ k('form.englishHelp') }}</p>
            <FormField v-model="form.title_en" name="title_en" :label="$t('admin.content.titleEn')" :error="err.title_en" :maxlength="RULES.titleMax" ltr />
            <FormField v-model="form.summary_en" name="summary_en" type="textarea" :rows="2" :label="k('form.summaryEn')" :error="err.summary_en" :maxlength="SUMMARY_MAX" ltr />
            <PostBodyField v-model="form.body_en" name="body_en" :label="$t('admin.content.bodyEn')" :rows="6" ltr />
            <FormField v-model="form.category_en" name="category_en" :label="k('form.categoryEn')" :error="err.category_en" :maxlength="RULES.cmsSectorMax" ltr />
            <FormField v-if="form.dated" v-model="form.location_en" name="location_en" :label="k('form.locationEn')" :error="err.location_en" :maxlength="RULES.cmsLocationMax" ltr />
            <FormField v-model="form.slug" name="slug" :label="k('form.slug')" :help="k('form.slugHelp')" :error="err.slug" :maxlength="RULES.slugMax" ltr autocomplete="off" />
          </div>
        </details>

        <section :aria-label="k('form.preview')">
          <h3>{{ k('form.preview') }}</h3>
          <div class="mpf__preview"><PostCard :item="preview" still level="h3" /></div>
        </section>
      </form>
      <template #footer><FormAlert :message="pform.formError.value" class="basis-full" /><AppButton variant="ghost" @click="close">{{ $t('common.cancel') }}</AppButton><AppButton :loading="pform.submitting.value" :disabled="!!uploading" @click="save">{{ k(form.is_published ? (waits ? 'form.saveScheduled' : 'form.savePublish') : 'form.saveDraft') }}</AppButton></template>
    </Modal>
  </div>
</template>

<style scoped>
.mp { margin-top: 16px; border-top: 1px solid rgb(var(--c-border)); }
.mp__row { display: grid; grid-template-columns: 112px minmax(0, 1fr) auto; align-items: center; gap: 8px 18px; padding-block: 12px; border-bottom: 1px solid rgb(var(--c-border)); }
.mp__pic { display: grid; place-items: center; width: 112px; height: 72px; overflow: hidden; border-radius: 10px; background: rgb(var(--c-ink) / 0.05); }
.mp__pic img { width: 100%; height: 100%; object-fit: cover; }
.mp__name { font-weight: 600; line-height: 1.7; color: rgb(var(--c-ink)); overflow-wrap: anywhere; }
.mp__facts { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; margin-top: 4px; font-size: 13px; line-height: 1.7; color: rgb(var(--c-muted)); }
.mp__acts { display: flex; align-items: center; }
.mpf { position: relative; display: grid; gap: 28px; }
.mpf > section { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; }
.mpf > section + section { padding-top: 24px; border-top: 1px solid rgb(var(--c-border)); }
.mpf h3 { font: 700 17px/1.5 var(--fd); color: rgb(var(--c-ink)); }
.mpf__cover { position: relative; display: grid; place-items: center; overflow: hidden; aspect-ratio: 16 / 9; border: 1px solid rgb(var(--c-border)); border-radius: 14px; background: rgb(var(--c-ink) / 0.04); }
.mpf__cover img { width: 100%; height: 100%; object-fit: cover; }
.mpf__cover img.is-whole { object-fit: contain; }
.mpf__album { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 16px; margin-top: 12px; }
.mpf__album li { display: grid; gap: 6px; min-width: 0; }
.mpf__album img { width: 100%; aspect-ratio: 4 / 3; border-radius: 12px; object-fit: cover; background: rgb(var(--c-ink) / 0.05); }
.mpf__drop { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; margin-top: 12px; padding: 16px; border: 1px dashed rgb(var(--c-ink) / 0.28); border-radius: 14px; }
.mpf__drop--over { border-color: rgb(var(--c-accent)); background: rgb(var(--c-accent) / 0.1); }
.mpf__face { display: grid; place-items: center; width: 64px; height: 64px; overflow: hidden; border-radius: 16px; background: rgb(var(--c-ink) / 0.06); }
.mpf__face img { width: 100%; height: 100%; object-fit: cover; }
.mpf__switch { display: flex; min-height: 44px; align-items: center; gap: 12px; font-size: 15px; color: rgb(var(--c-ink)); cursor: pointer; }
.mpf__switch input { flex: none; width: 20px; height: 20px; accent-color: rgb(var(--c-navy, 36 48 108)); cursor: pointer; }
.mpf__chev { transition: transform 200ms; }
details[open] .mpf__chev { transform: rotate(180deg); }
.mpf__preview { max-width: 380px; }
@media (max-width: 767px) {
  .mp__row { grid-template-columns: 84px minmax(0, 1fr); align-items: start; }
  .mp__pic { width: 84px; height: 60px; }
  .mp__acts { grid-column: 1 / -1; justify-content: flex-end; }
}
</style>
