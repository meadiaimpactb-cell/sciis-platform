<script setup lang="ts">
/**
 * Admin → content → «المركز الإعلامي»: everything the council publishes in one list (search, published / scheduled / draft, publish, pin, delete),
 * in the order visitors see: company by company, each article dragged by its handle, moved with the two arrows or given the number of its place (saved by itself),
 * and the form: text, dates and place, cover and photo album, author, category, and a switch for every part a visitor
 * sees. What is switched off is left out by the API itself. An article with a date and a place (`dated`, chosen when it is
 * added) is kept with the events, so people can register for it; nobody has to know the difference.
 */
import { z, type ZodType } from 'zod'
import type { ContentAuthor, ContentImage, ContentItem, Paginated } from '~/types/api'
import { displayOf, PARTS_OF, postPath, postState, type PostDisplay } from '~/utils/mediaPost'
import type { MediaSection } from '~/composables/useMediaOrder'
import { imageFileError, optionalSlugField, optionalText, optionalUrl, RULES, toLatinDigits, vmsg, withProtocol } from '~/utils/validation'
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
interface Meta { current_page: number; last_page: number; total: number; counts?: Record<State, number>; authors?: ContentAuthor[]; categories?: { ar: string; en: string | null }[]; publishers?: { key: string; name: string | null }[]; sections?: MediaSection[] }

// ---------------------------------------------------------------- the list
const items = ref<ContentItem[] | null>(null)
const meta = ref<Meta>({ current_page: 1, last_page: 1, total: 0 })
const failed = ref(false)
const state = ref<State>('all')
const q = ref('')
const company = ref('')
const page = ref(1)
/** As the visitor sees it (company by company, movable), or the newest first. */
const sort = ref<'grouped' | 'newest'>('grouped')
const perPage = computed(() => (sort.value === 'grouped' ? 30 : 15))
const listEl = ref<HTMLElement | null>(null)
/** What gets the focus back once the list was read again: the handle or the number of an article that moved. */
let focusOn: { ref: string; part: string } | null = null
let asked = 0
const load = async () => {
  const mine = ++asked
  failed.value = false
  await settle()
  if (mine !== asked) return
  try {
    const r = await api.get<{ data: ContentItem[]; meta: Paginated<ContentItem>['meta'] & Meta }>('/admin/content/media', { page: page.value, per_page: perPage.value, sort: sort.value === 'grouped' ? 'grouped' : undefined, state: state.value === 'all' ? undefined : state.value, q: q.value.trim() || undefined, publisher: company.value || undefined })
    if (mine !== asked) return
    end(false)
    items.value = r.data
    meta.value = r.meta
    if (!r.data.length && page.value > 1) page.value = Math.max(1, r.meta.last_page)
    await refocus()
  } catch { if (mine === asked) failed.value = true }
}
/** The article that moved gets the focus back, on what moved it. It waits while the article's controls are locked. */
const refocus = async () => {
  if (!focusOn || busy.value) return
  const { ref: at, part } = focusOn
  focusOn = null
  await nextTick()
  const row = listEl.value?.querySelector<HTMLElement>(`[data-ref="${at}"]`)
  const el = row?.querySelector<HTMLElement>(`${part}:not(:disabled)`) ?? row?.querySelector<HTMLElement>('.row-grip')
  el?.focus({ preventScroll: true })
  row?.scrollIntoView({ block: 'nearest' })
}
const first = () => { if (page.value === 1) void load(); else page.value = 1 }
onMounted(load)
watch(page, load)
watch([state, company, sort], first)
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

const busy = ref<string | null>(null)
const patch = async (c: ContentItem, body: Record<string, unknown>, done: string) => {
  busy.value = mediaRef(c)
  try {
    await api.patch(`/admin/content/${mediaRef(c)}`, body)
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
  busy.value = mediaRef(c)
  try {
    await api.del(`/admin/content/${mediaRef(c)}`)
    void toastSuccess(k('deleted', { name: nameOf(c) }))
    await load()
  } catch (e) {
    const p = parseApiError(e)
    void toastError(Object.values(p.errors)[0] ?? p.message)
  } finally { busy.value = null }
}

// ---------------------------------------------------------------- the order visitors see
interface Group { key: string; section: MediaSection | null; rows: ContentItem[] }
const groups = computed<Group[]>(() => {
  const sections = meta.value.sections
  if (!sections) return [{ key: '', section: null, rows: items.value ?? [] }]
  return sections.map((s) => ({ key: s.key, section: s, rows: (items.value ?? []).filter((c) => c.section === s.key) })).filter((g) => g.rows.length)
})
const sectionName = (s: MediaSection) => (s.key === 'pinned' ? k('order.pinned') : s.name ?? t('news.council'))
/** Drafts and scheduled articles take their place in the whole list, where their neighbours are. */
const placed = (g: Group) => (g.section?.total ?? 0) > 1 && (state.value === 'all' || state.value === 'published')
const canDrag = (g: Group) => placed(g) && !q.value.trim() && !(g.key === 'pinned' && company.value)
const said = ref('')
const { step, toPlace, settle } = useMediaOrder({
  items,
  sections: () => meta.value.sections ?? [],
  state: () => (state.value === 'all' ? undefined : state.value),
  done: (ref, moved) => {
    const c = items.value?.find((x) => mediaRef(x) === ref)
    void toastSuccess(c ? k('order.saved', { name: nameOf(c), n: moved.place, total: moved.total }) : k('order.savedShort'))
  },
  failed: (e) => { void toastApiError(e); void load() },
})
const { drag, down, move, end, shift, held } = useRowDrag((from, to, section) => { step(section, from, to) })
/** One place up or down, from the arrow keys on the handle or from the two buttons. `part` is what keeps the focus. */
const nudge = async (g: Group, i: number, to: number, part: string) => {
  const c = g.rows[i]!
  const by = to < i ? -1 : 1
  if (to < 0 || to >= g.rows.length) {
    // the section goes on, on the page before or after: the article crosses over, and the list follows it
    const place = c.place! + by
    if (busy.value || place < 1 || place > g.section!.total || page.value + by < 1 || page.value + by > meta.value.last_page) return
    busy.value = mediaRef(c)
    focusOn = { ref: mediaRef(c), part }
    await toPlace(c, place)
    busy.value = null
    page.value += by
    return
  }
  const moved = step(g.key, i, to, 700)
  if (!moved) return
  said.value = k('order.moved', { name: nameOf(moved), n: moved.place, total: g.section!.total })
  await nextTick()
  const row = listEl.value?.querySelector<HTMLElement>(`[data-ref="${mediaRef(moved)}"]`)
  const el = row?.querySelector<HTMLElement>(`${part}:not(:disabled)`) ?? row?.querySelector<HTMLElement>('.row-grip')
  el?.focus({ preventScroll: true })
  row?.scrollIntoView({ block: 'nearest' })
}
const onGripKey = (e: KeyboardEvent, g: Group, i: number) => {
  if (drag.value) { if (e.key === 'Escape') { e.preventDefault(); end(false) } return }
  const to = { ArrowUp: i - 1, ArrowDown: i + 1, Home: 0, End: g.rows.length - 1 }[e.key]
  if (to === undefined) return
  e.preventDefault()
  void nudge(g, i, to, '.row-grip')
}
/** The number beside an article: typing another one moves it there, from any page. */
const typePlace = async (g: Group, c: ContentItem, box: HTMLInputElement) => {
  const n = Math.min(Number(toLatinDigits(box.value).replace(/\D/g, '')), g.section!.total)
  if (!n || n === c.place) { box.value = String(c.place); return }
  busy.value = mediaRef(c)
  await toPlace(c, n)
  await load()
  busy.value = null
  await refocus()
}
const enterPlace = (c: ContentItem, box: HTMLInputElement) => {
  if (box.value !== String(c.place)) focusOn = { ref: mediaRef(c), part: '.mp__no' }
  box.blur()
}
const resetOrder = async (s: MediaSection) => {
  if (!(await confirmDialog(k('order.resetTitle', { name: sectionName(s) }), k('order.resetText'), k('order.resetYes'), 'warning'))) return
  try {
    await settle()
    await api.del(`/admin/content/media/order/${s.key}`)
    void toastSuccess(k('order.resetDone', { name: sectionName(s) }))
  } catch (e) { void toastApiError(e) }
  await load()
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
  if (editing.value) await api.patch(`/admin/content/${mediaRef(editing.value)}`, payload(v))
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
      <input v-model="q" type="search" class="input min-w-[13rem] max-w-sm flex-1" :placeholder="k('search')" :aria-label="k('search')">
      <select v-if="meta.publishers?.length" v-model="company" class="input !w-auto max-w-full" :aria-label="$t('news.find.company')">
        <option value="">{{ k('companies.all') }}</option>
        <option v-for="c in meta.publishers" :key="c.key" :value="c.key">{{ c.name ?? $t('news.council') }}</option>
      </select>
      <select v-model="sort" class="input !w-auto max-w-full" :aria-label="$t('news.find.sort')">
        <option value="grouped">{{ k('order.grouped') }}</option>
        <option value="newest">{{ $t('news.find.newest') }}</option>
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
    <div v-else ref="listEl">
      <p v-if="groups.some(canDrag)" class="mt-5 max-w-4xl text-sm leading-7 text-muted">{{ k('order.hint') }}</p>
      <section v-for="g in groups" :key="g.key" class="mp" :aria-labelledby="g.section ? `${uid}-${g.key}` : undefined">
        <header v-if="g.section" class="ord-head">
          <h3 :id="`${uid}-${g.key}`" class="ord__title">{{ sectionName(g.section) }}</h3>
          <p class="ord__note num">{{ $t('news.count', { n: g.section.total }, g.section.total) }}</p>
          <button v-if="g.section.manual" type="button" class="link kbd-focus mp__reset" @click="resetOrder(g.section)">{{ k('order.reset') }}</button>
        </header>
        <ol class="ord row-drag" :class="drag?.list === g.key && 'row-drag--live'">
          <li v-for="(c, i) in g.rows" :key="mediaRef(c)" class="ord__row mp__row" :class="[held(i, g.key) && 'row-drag__held', canDrag(g) && 'mp__row--moves']" :style="shift(i, g.key)" :data-ref="mediaRef(c)" :aria-busy="busy === mediaRef(c)">
            <RowGrip v-if="canDrag(g)" :aria-label="k('order.drag', { name: nameOf(c) })" @pointerdown="down($event, i, g.key)" @pointermove="move" @pointerup="end(true)" @pointercancel="end(false)" @keydown="onGripKey($event, g, i)" />
            <span class="mp__pic"><img v-if="c.meta?.cover?.url" :src="c.meta.cover.url" alt="" width="112" height="72" loading="lazy" decoding="async"><UiIcon v-else name="image" class="!h-6 !w-6 text-muted" /></span>
            <div class="mp__text">
              <p class="ord__label">{{ nameOf(c) }}</p>
              <p class="mp__facts num">
                <AppBadge kind="generic" :value="TONE[postState(c)]" :label="postState(c) === 'scheduled' ? k('scheduledFor', { when: dateTime(c.published_at) }) : k(`state.${postState(c)}`)" />
                <span>{{ whenOf(c) }}</span>
                <span v-if="c.category_ar">{{ c.category_ar }}</span>
                <span v-if="c.author_name && (!g.section || g.key === 'pinned' || g.key === 'council')">{{ $t('news.by', { name: c.author_name }) }}</span>
                <span v-if="c.meta?.gallery?.length">{{ $t('admin.content.media.photos', c.meta.gallery.length) }}</span>
                <span v-if="c.is_pinned && !g.section" class="font-semibold text-accent-text">{{ k('pinned') }}</span>
              </p>
            </div>
            <div class="mp__bar">
              <div v-if="placed(g)" class="ord__tools mp__order">
                <RowArrows v-if="canDrag(g)" :first="c.place === 1" :last="c.place === g.section!.total" :disabled="busy === mediaRef(c)" :up="k('order.up', { name: nameOf(c) })" :down="k('order.down', { name: nameOf(c) })" @move="nudge(g, i, i + $event, `[data-act='${$event < 0 ? 'up' : 'down'}']`)" />
                <label class="ord__to"><span>{{ k('order.rank') }}</span><input class="mp__no num" type="text" inputmode="numeric" autocomplete="off" maxlength="4" :value="c.place" :disabled="busy === mediaRef(c)" :aria-label="k('order.place', { name: nameOf(c), total: g.section!.total })" @focus="($event.target as HTMLInputElement).select()" @keydown.enter.prevent="enterPlace(c, $event.target as HTMLInputElement)" @change="typePlace(g, c, $event.target as HTMLInputElement)"></label>
              </div>
              <div class="ord__tools mp__acts">
                <AppButton variant="secondary" :disabled="busy === mediaRef(c)" @click="publish(c)">{{ k(postState(c) === 'published' ? 'hide' : 'show') }}</AppButton>
                <button type="button" class="ord__btn kbd-focus" :class="c.is_pinned && 'mp__pinned'" :aria-pressed="!!c.is_pinned" :aria-label="k(c.is_pinned ? 'unpin' : 'pin', { name: nameOf(c) })" :disabled="busy === mediaRef(c)" @click="patch(c, { is_pinned: !c.is_pinned }, c.is_pinned ? 'unpinnedNow' : 'pinnedNow')"><UiIcon name="bookmark" /></button>
                <a v-if="postState(c) === 'published' && (c.kind !== 'events' || c.audience === 'public')" :href="localePath(postPath(c))" target="_blank" class="ord__btn kbd-focus" :aria-label="k('open', { name: nameOf(c) })"><UiIcon name="eye" /></a>
                <button type="button" class="ord__btn kbd-focus" :aria-label="k('edit', { name: nameOf(c) })" @click="start(c)"><UiIcon name="pencil" /></button>
                <button type="button" class="ord__btn ord__btn--danger kbd-focus" :aria-label="k('delete', { name: nameOf(c) })" :disabled="busy === mediaRef(c)" @click="remove(c)"><UiIcon name="trash" /></button>
              </div>
            </div>
          </li>
        </ol>
      </section>
    </div>
    <Pagination v-model:page="page" class="mt-5" :last-page="meta.last_page" :total="meta.total" :per-page="perPage" />
    <p class="sr-only" role="status">{{ said }}</p>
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
.mp { margin-top: 20px; }
.mp + .mp { margin-top: 28px; }
.mp__reset { display: inline-flex; align-items: center; min-height: 44px; margin-inline-start: auto; font-size: 14px; }
/* an article of the list: the shared row (assets/css/main.css, `ord`). Its picture stands beside its title, and under
   the title the bar that moves it (the arrows, its place) and acts on it (publish, pin, open, edit, delete). */
.mp__row { display: grid; grid-template-columns: 112px minmax(0, 1fr); grid-template-areas: 'pic text' 'pic bar'; align-items: start; gap: 2px 14px; padding: 10px 12px; }
.mp__row--moves { grid-template-columns: 40px 112px minmax(0, 1fr); grid-template-areas: 'grip pic text' 'grip pic bar'; padding-inline-start: 6px; }
.mp__row > .row-grip { grid-area: grip; align-self: center; }
.mp__pic { grid-area: pic; display: grid; place-items: center; width: 112px; height: 72px; overflow: hidden; border-radius: 10px; background: rgb(var(--c-ink) / 0.05); }
.mp__pic img { width: 100%; height: 100%; object-fit: cover; }
.mp__text { grid-area: text; min-width: 0; padding-top: 2px; font-size: 0.9375rem; font-weight: 600; color: rgb(var(--c-ink)); }
.mp__facts { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; margin-top: 4px; font-size: 13px; font-weight: 400; line-height: 1.7; color: rgb(var(--c-muted)); }
.mp__bar { grid-area: bar; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 2px 12px; min-width: 0; margin-inline-start: -10px; }
.mp__bar > .ord__tools { margin-inline-start: 0; }
.mp__bar > .mp__acts { margin-inline-start: auto; }
.mp__no { width: 52px; height: 40px; border: 1px solid rgb(var(--c-border)); border-radius: 12px; background: transparent; text-align: center; font-size: 15px; font-weight: 600; color: rgb(var(--c-ink)); }
.mp__no:hover { border-color: rgb(var(--c-ink) / 0.35); }
.mp__no:focus { outline: 2px solid rgb(var(--c-accent)); outline-offset: 1px; }
.mp__pinned { color: rgb(var(--c-teal-700)); }
/* a wide list holds the whole article on one line */
@container (min-width: 1180px) {
  .mp__row { grid-template-columns: 112px minmax(0, 1fr) auto; grid-template-areas: 'pic text bar'; align-items: center; }
  .mp__row--moves { grid-template-columns: 40px 112px minmax(0, 1fr) auto; grid-template-areas: 'grip pic text bar'; }
  .mp__bar { flex-wrap: nowrap; margin-inline-start: 0; }
}
/* a phone: the bar takes the whole width under the picture and the title */
@container (max-width: 599px) {
  .mp__row { grid-template-columns: 64px minmax(0, 1fr); grid-template-areas: 'pic text' 'bar bar'; gap: 6px 10px; }
  .mp__row--moves { grid-template-columns: 36px 64px minmax(0, 1fr); grid-template-areas: 'grip pic text' 'bar bar bar'; }
  .mp__row > .row-grip { align-self: start; width: 36px; height: 64px; }
  .mp__pic { width: 64px; height: 64px; }
  .mp__bar { gap: 2px 8px; margin-inline-start: 0; }
  .mp__bar .ord__btn { width: 40px; }
  /* what is done to the article takes a line of its own: publishing at the start edge, the rest at the far edge.
     Should the words of a language be too long for the line, the icons go under the button and nothing leaves the row. */
  .mp__bar > .mp__acts { flex: 1 1 100%; flex-wrap: wrap; justify-content: flex-end; }
  .mp__acts > :first-child { margin-inline-end: auto; }
}
@container (max-width: 419px) {
  .mp__row { padding-inline: 8px; }
  .mp__row--moves { padding-inline-start: 4px; }
  .mp__bar .ord__btn { width: 38px; }
  .mp__acts > :first-child { padding-inline: 16px; }
}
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
</style>
