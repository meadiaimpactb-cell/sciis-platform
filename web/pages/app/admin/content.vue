<script setup lang="ts">
/**
 * Admin content (CMS-02..05, BRD-03): pages / FAQs / news (with author) / events, the home hero images editor,
 * cover-image uploads (POST /admin/content/media → WebP) and the contact inbox with the API status vocabulary.
 * Growth content: impact stories, partners (published only with a confirmed display approval) and knowledge resources
 * (external link or a file uploaded through POST /admin/content/files) — these three can also be deleted.
 * Validation mirrors CmsContentRequest through utils/validation.ts (slug, lengths, URLs, event dates).
 */
import { z, type ZodType } from 'zod'
import type { ContentItem, ContactMessage, ContactMessageStatus, ContentFile, ContentImage, HeroImage, Paginated } from '~/types/api'
import type { PublicPageSlug } from '~/utils/pageSections'
import { endsAfter, imageFileError, optionalNumber, optionalSlugField, optionalText, optionalUrl, RULES, vmsg } from '~/utils/validation'
import { parseApiError } from '~/utils/apiError'
import { confirmDialog, toastApiError, toastError, toastInfo, toastSuccess } from '~/utils/notify'
import { CONTENT_GROUPS, CONTENT_ICONS, CONTENT_LABEL_KEYS, EDITOR_PAGE_SLUGS, contentGroupOf, isContentTab, type ContentTab } from '~/utils/adminContent'
definePageMeta({ layout: 'portal', middleware: ['role'], roles: [] })
const { t, locale } = useI18n()
useHead({ title: t('admin.content.metaTitle') })
const api = useApi()
const { label } = useEnumLabel()
const { date } = useFormat()

// No tab: the overview of every content section (utils/adminContent.ts), grouped website / posts / inbox.
type Kind = ContentTab | 'overview'
const GROWTH: Kind[] = ['stories', 'partners', 'resources']
// the open section lives in the address (?tab=menus …): it can be linked to (sidebar, «تعديل هذه الصفحة») and
// survives a reload; a sidebar link to another section of this same page switches it in place
const route = useRoute()
const router = useRouter()
const tabOf = (q: unknown): Kind => (isContentTab(q) ? q : 'overview')
const kind = ref<Kind>(tabOf(route.query.tab))
watch(() => route.query.tab, (q) => { kind.value = tabOf(q) })
watch(kind, (k) => { if (tabOf(route.query.tab) !== k) void router.replace({ query: { ...route.query, tab: k === 'overview' ? undefined : k, page: undefined } }) })
const isGrowth = computed(() => GROWTH.includes(kind.value))
const group = computed(() => (kind.value === 'overview' ? null : contentGroupOf(kind.value)))
/** The tabs of the open section's group only (website: 4, posts: 7, inbox: none). */
const tabs = computed(() => (group.value && group.value.tabs.length > 1 ? group.value.tabs.map((k) => ({ key: k, label: t(CONTENT_LABEL_KEYS[k]) })) : []))
const isPosts = computed(() => group.value?.key === 'posts')
const contentKind = computed(() => (isPosts.value ? kind.value : 'pages'))
/** notify.entities.* key of the current content type — every outcome toast names it. */
const ENTITY: Record<string, string> = { pages: 'page', faqs: 'faq', news: 'news', events: 'event', stories: 'story', partners: 'partner', resources: 'resource' }
const entity = computed(() => t(`notify.entities.${ENTITY[contentKind.value] ?? 'page'}`))
const itemName = (c: ContentItem) => c.title_ar ?? c.title ?? c.slug ?? ''
const items = ref<ContentItem[]>([]); const messages = ref<ContactMessage[]>([]); const loading = ref(false)
// BRD-03 / UX v4 — page photos: the home hero (up to 3, rotating) and the hero photo of every other public page (1)
// only pages with a hero photo (the directory and intro pages of the council specification have none)
type PhotoPage = keyof typeof PAGE_PHOTOS
const isPhotoPage = (s: string | undefined): s is PhotoPage => !!s && s in PAGE_PHOTOS
const querySlug = publicPageDef(String(route.query.page ?? ''))?.slug
const heroSlug = ref<PhotoPage>(isPhotoPage(querySlug) ? querySlug : 'home')
const heroPage = ref<ContentItem | null>(null)
const heroMax = computed(() => (heroSlug.value === 'home' ? RULES.heroImagesMax : 1))
const heroPageOptions = PUBLIC_PAGE_SECTIONS.filter((p) => isPhotoPage(p.slug)).map((p) => ({ value: p.slug, label: p.label }))

// ---------------------------------------------------------------- home hero images form (BRD-03)
const altFields = { alt_ar: optionalText(RULES.titleMax), alt_en: optionalText(RULES.titleMax) }
const heroAliases = Object.fromEntries(Array.from({ length: RULES.heroImagesMax }, (_, i) => [[`meta.hero_images.${i}.alt_ar`, `hero_images.${i}.alt_ar`], [`meta.hero_images.${i}.alt_en`, `hero_images.${i}.alt_en`]]).flat())
const heroSchema = z.object({ hero_images: z.array(z.looseObject({ url: z.string(), ...altFields })).refine((a) => a.length <= heroMax.value, { error: () => t('admin.content.hero.maxN', { n: heroMax.value }) }) })
// typed by the API shape (HeroImage), validated by the schema
const heroForm = useZodForm(
  heroSchema as unknown as ZodType<{ hero_images: HeroImage[] }>,
  { hero_images: [] as HeroImage[] },
  { aliases: heroAliases },
)
const heroImages = computed(() => heroForm.values.hero_images)

const load = async () => {
  if (kind.value === 'overview' || kind.value === 'sections' || kind.value === 'menus' || kind.value === 'texts' || kind.value === 'filters' || kind.value === 'portfolio') return // these editors load their own data
  loading.value = true
  try {
    if (kind.value === 'messages') messages.value = (await api.get<Paginated<ContactMessage>>('/admin/contact-messages')).data
    else if (kind.value === 'home') {
      const slug = heroSlug.value
      const list = (await api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug })).data
      heroPage.value = list.find((p) => p.slug === slug) ?? null
      heroForm.reset({ hero_images: (heroPage.value?.meta?.hero_images ?? []).map((i) => ({ ...i })) })
    } else {
      const list = (await api.get<{ data: ContentItem[] }>(`/admin/content/${kind.value}`)).data
      // the pages behind the menus / texts / page-content / photo editors are kept by those editors, not listed here
      items.value = kind.value === 'pages' ? list.filter((c) => !EDITOR_PAGE_SLUGS.has(c.slug ?? '')) : list
    }
  } catch (e) { toastApiError(e) } finally { loading.value = false }
}
onMounted(load); watch(kind, load)
// the select's empty option would clear the page: fall back to the home page
watch(heroSlug, (v) => {
  if (!v) { heroSlug.value = 'home'; return }
  void router.replace({ query: { ...route.query, page: v === 'home' ? undefined : v } })
  void load()
})

// ---------------------------------------------------------------- item form (CmsContentRequest)
const open = ref(false); const editing = ref<ContentItem | null>(null)
const blank = () => ({
  slug: '', title_ar: '', title_en: '', body_ar: '', body_en: '', is_published: false, category: 'general', starts_at: '', ends_at: '', location: '', registration_url: '', author_name: '', author_title: '', author_bio: '', author_avatar_url: '', author_linkedin_url: '', cover: null as ContentImage | null,
  // growth content
  sort: 0 as number | null, link_url: '', sector_ar: '', sector_en: '', beneficiaries: null as number | null, impact_metric_ar: '', impact_metric_en: '',
  approved_for_display: false, audience: 'all' as string, listing_id: '', logo: null as ContentImage | null, file: null as ContentFile | null,
})
const titleLabel = computed(() => (contentKind.value === 'partners' ? t('admin.content.growth.nameAr') : t('admin.content.titleAr')))
const titleEnLabel = computed(() => (contentKind.value === 'partners' ? t('admin.content.growth.nameEn') : t('admin.content.titleEn')))
/** title_ar is required on every type; the message names the field as labelled for the current type (title / partner name). */
const titleArField = optionalText(RULES.titleMax).superRefine((v, ctx) => {
  if (!v?.trim()) ctx.addIssue({ code: 'custom', message: vmsg('requiredNamed', { field: titleLabel.value }) })
})
const imageMeta = z.looseObject(altFields).nullable()
const contentSchema = endsAfter(
    z.object({
      slug: optionalSlugField,
      title_ar: titleArField,
      title_en: optionalText(RULES.titleMax),
      body_ar: z.string().nullish(),
      body_en: z.string().nullish(),
      is_published: z.boolean(),
      category: z.string(),
      starts_at: z.string(),
      ends_at: z.string(),
      location: optionalText(RULES.cmsLocationMax),
      registration_url: optionalUrl(RULES.urlMax),
      author_name: optionalText(RULES.cmsAuthorNameMax),
      author_title: optionalText(RULES.cmsAuthorTitleMax),
      author_bio: optionalText(RULES.noteMax),
      author_avatar_url: optionalText(RULES.cmsUrlMax),
      author_linkedin_url: optionalUrl(RULES.cmsUrlMax),
      cover: imageMeta,
      sort: optionalNumber({ min: 0, int: true }),
      link_url: optionalUrl(RULES.cmsUrlMax),
      sector_ar: optionalText(RULES.cmsSectorMax),
      sector_en: optionalText(RULES.cmsSectorMax),
      beneficiaries: optionalNumber({ min: 0, max: RULES.beneficiariesMax, int: true }),
      impact_metric_ar: optionalText(RULES.titleMax),
      impact_metric_en: optionalText(RULES.titleMax),
      approved_for_display: z.boolean(),
      audience: z.string(),
      listing_id: z.string(),
      logo: imageMeta,
      file: z.unknown(),
    }),
    'starts_at',
    'ends_at',
  )
// typed by the form model (blank()), validated by the schema
const contentForm = useZodForm(
  contentSchema as unknown as ZodType<ReturnType<typeof blank>>,
  blank(),
  { aliases: { 'meta.cover.alt_ar': 'cover.alt_ar', 'meta.cover.alt_en': 'cover.alt_en', 'meta.logo.alt_ar': 'logo.alt_ar', 'meta.logo.alt_en': 'logo.alt_en' } },
)
const form = contentForm.values
const err = computed(() => contentForm.errors.value)
// the two time fields hold Riyadh wall time, as the event is shown everywhere (utils/platformTime)
const toLocal = momentToField
const openNew = () => { editing.value = null; contentForm.reset(); form.audience = kind.value === 'events' ? 'public' : 'all'; open.value = true }
const openEdit = (c: ContentItem) => {
  editing.value = c
  contentForm.reset({
    slug: c.slug ?? '', title_ar: c.title_ar ?? c.title ?? '', title_en: c.title_en ?? '', body_ar: c.body_ar ?? c.body ?? '', body_en: c.body_en ?? '', is_published: c.is_published, category: c.category ?? 'general',
    starts_at: toLocal(c.starts_at), ends_at: toLocal(c.ends_at), location: c.location ?? '', registration_url: c.registration_url ?? '',
    author_name: c.author_name ?? c.author?.name ?? '', author_title: c.author_title ?? c.author?.title ?? '', author_bio: c.author_bio ?? c.author?.bio ?? '', author_avatar_url: c.author_avatar_url ?? c.author?.avatar_url ?? '', author_linkedin_url: c.author_linkedin_url ?? c.author?.linkedin_url ?? '',
    cover: c.meta?.cover ? { ...c.meta.cover } : null,
    sort: c.sort ?? 0, link_url: c.link_url ?? '', sector_ar: c.sector_ar ?? c.sector ?? '', sector_en: c.sector_en ?? '', beneficiaries: c.beneficiaries ?? null,
    impact_metric_ar: c.impact_metric_ar ?? c.impact_metric ?? '', impact_metric_en: c.impact_metric_en ?? '', approved_for_display: !!c.approved_for_display,
    audience: c.audience ?? (kind.value === 'events' ? 'public' : 'all'), listing_id: c.listing?.id ?? '', logo: c.meta?.logo ? { ...c.meta.logo } : null, file: c.meta?.file ? { ...c.meta.file } : null,
  })
  open.value = true
}
const nullable = (v?: string | null) => ((v ?? '').trim() === '' ? null : (v ?? '').trim())
const payload = () => {
  const k = kind.value
  const base: Record<string, unknown> = { title_ar: form.title_ar.trim(), title_en: nullable(form.title_en), body_ar: nullable(form.body_ar), body_en: nullable(form.body_en), is_published: form.is_published }
  if (form.slug.trim()) base.slug = form.slug.trim()
  if (k === 'faqs') base.category = form.category
  if (k === 'events') Object.assign(base, { starts_at: nullable(fieldToMoment(form.starts_at)), ends_at: nullable(fieldToMoment(form.ends_at)), location: nullable(form.location), registration_url: nullable(form.registration_url) })
  if (k === 'news') Object.assign(base, { author_name: nullable(form.author_name), author_title: nullable(form.author_title), author_bio: nullable(form.author_bio), author_avatar_url: nullable(form.author_avatar_url), author_linkedin_url: nullable(form.author_linkedin_url) })
  if (k === 'events') base.audience = form.audience
  if (k === 'news' || k === 'events') base.listing_id = form.listing_id || null
  if (k === 'news' || k === 'events') base.meta = { ...(editing.value?.meta ?? {}), cover: form.cover }
  if (GROWTH.includes(k)) Object.assign(base, { link_url: nullable(form.link_url), sort: form.sort ?? 0 })
  if (k === 'stories') {
    Object.assign(base, { sector_ar: nullable(form.sector_ar), sector_en: nullable(form.sector_en), beneficiaries: form.beneficiaries ?? null, impact_metric_ar: nullable(form.impact_metric_ar), impact_metric_en: nullable(form.impact_metric_en) })
    base.meta = { cover: form.cover, logo: form.logo }
  }
  if (k === 'partners') { base.approved_for_display = form.approved_for_display; base.meta = { logo: form.logo } }
  if (k === 'resources') { base.audience = form.audience; base.meta = { file: form.file } }
  return base
}
const save = () => contentForm.submit(async () => {
  if (editing.value) await api.patch(`/admin/content/${kind.value}/${editing.value.id}`, payload())
  else await api.post(`/admin/content/${kind.value}`, payload())
  toastSuccess(t(editing.value ? 'notify.updated' : 'notify.created', { item: entity.value }))
  open.value = false
  await load()
})
const togglePublish = async (c: ContentItem) => {
  try {
    await api.patch(`/admin/content/${kind.value}/${c.id}`, { is_published: !c.is_published })
    const item = `${entity.value} «${itemName(c)}»`
    if (c.is_published) toastInfo(t('notify.unpublished', { item }))
    else toastSuccess(t('notify.published', { item }))
    await load()
  } catch (e) { toastApiError(e) }
}
/** Growth content only (stories / partners / resources): confirmation with the item name, then a named outcome. */
const remove = async (c: ContentItem) => {
  if (!isGrowth.value) return
  const name = itemName(c)
  if (!(await confirmDialog(t('notify.deleteTitle'), t('notify.deleteText', { name }), t('notify.deleteConfirm'), 'danger'))) return
  try {
    await api.del(`/admin/content/${kind.value}/${c.id}`)
    toastSuccess(t('notify.deleted', { name }))
    await load()
  } catch (e) {
    const p = parseApiError(e)
    toastError(p.status === 403 || p.status === 422 ? (Object.values(p.errors)[0] ?? p.message) : t('notify.deleteFailed', { name }))
  }
}

// ---------------------------------------------------------------- media upload (WebP server-side)
const uploading = ref(false)
const upload = async (file: File, mime: RegExp = RULES.cmsImageMime): Promise<ContentImage | null> => {
  const problem = imageFileError(file, RULES.cmsImageMaxMb, mime)
  if (problem) { toastError(problem); return null }
  uploading.value = true
  try {
    const fd = new FormData(); fd.append('file', file)
    const res = await api.post<{ data: ContentImage }>('/admin/content/media', fd)
    return res.data
  } catch (e) { const p = parseApiError(e); if (p.status === 422 || (p.status ?? 0) >= 500) toastError(Object.values(p.errors)[0] ?? t('notify.uploadFailed')); else toastApiError(e); return null } finally { uploading.value = false }
}
const coverName = () => t('admin.content.cover.legend')
const logoName = () => t('admin.content.growth.logoLegend')
const fileName = () => t('admin.content.growth.fileLegend')
const onCoverFile = async (f: File) => {
  const img = await upload(f)
  if (!img) return
  form.cover = { ...img, alt_ar: form.cover?.alt_ar ?? form.title_ar, alt_en: form.cover?.alt_en ?? form.title_en }
  toastSuccess(t('notify.uploaded', { item: coverName() }))
}
// Logos keep the partner / story name as alt text by default (never an anonymous logo).
const onLogoFile = async (f: File) => {
  const img = await upload(f, RULES.avatarMime)
  if (!img) return
  form.logo = { ...img, alt_ar: form.logo?.alt_ar || form.title_ar, alt_en: form.logo?.alt_en || form.title_en }
  toastSuccess(t('notify.uploaded', { item: logoName() }))
}
const onResourceFile = async (f: File) => {
  uploading.value = true
  try {
    const fd = new FormData(); fd.append('file', f)
    form.file = (await api.post<{ data: ContentFile }>('/admin/content/files', fd)).data
    toastSuccess(t('notify.uploaded', { item: fileName() }))
  } catch (e) { const p = parseApiError(e); if (p.status === 422 || (p.status ?? 0) >= 500) toastError(Object.values(p.errors)[0] ?? t('notify.uploadFailed')); else toastApiError(e) } finally { uploading.value = false }
}
/** Removing an attachment only changes the draft: confirm with its name, then remind that «Save» applies it. */
const removeAttachment = async (field: 'cover' | 'logo' | 'file') => {
  const name = field === 'cover' ? coverName() : field === 'logo' ? logoName() : fileName()
  if (!(await confirmDialog(t('notify.removeTitle'), t('notify.removeText', { name }), t('notify.removeConfirm'), 'danger'))) return
  form[field] = null
  toastInfo(t('admin.content.pendingSave', { name }))
}
const bodyLabel = computed(() => (isGrowth.value ? t('admin.content.growth.summaryAr') : t('admin.content.bodyAr')))
const bodyEnLabel = computed(() => (isGrowth.value ? t('admin.content.growth.summaryEn') : t('admin.content.bodyEn')))
const partnerBlocked = computed(() => contentKind.value === 'partners' && form.is_published && !form.approved_for_display)
const eventAudiences = computed(() => (['public', 'members', 'partners'] as const).map((a) => ({ value: a, label: t(`ladm.content.audience.${a}`) })))
// news / events can point to the startup or the opportunity they are about (published profiles, loaded with the form)
const listingRows = ref<{ id: string, name: string }[] | null>(null)
watch(open, async (v) => {
  if (!v || listingRows.value || !['news', 'events'].includes(kind.value)) return
  listingRows.value = await api.get<{ data: { id: string, name: string }[] }>('/admin/listings', { state: 'published', per_page: 100 }).then((r) => r.data).catch(() => [])
})
const listingOptions = computed(() => {
  const rows = [...(listingRows.value ?? [])]
  const own = editing.value?.listing
  if (own && !rows.some((r) => r.id === own.id)) rows.unshift(own)
  return rows.map((r) => ({ value: r.id, label: r.name }))
})
const audiences = computed(() => (['all', 'investor', 'entrepreneur'] as const).map((a) => ({ value: a, label: t(`resources.audience.${a}`) })))

// ---------------------------------------------------------------- home hero editor (BRD-03)
const heroAlt = (img: HeroImage) => (locale.value === 'en' && img.alt_en ? img.alt_en : img.alt_ar) || ''
const heroName = (img: HeroImage, i: number) => heroAlt(img) || `${t('admin.content.hero.image')} ${i + 1}`
const onHeroFile = async (f: File) => {
  if (heroImages.value.length >= heroMax.value) return toastError(t('admin.content.hero.maxN', { n: heroMax.value }))
  const img = await upload(f)
  if (!img) return
  heroForm.values.hero_images.push({ ...img, alt_ar: '', alt_en: '' })
  toastSuccess(t('notify.uploaded', { item: t('admin.content.hero.image') }))
}
const moveHero = (i: number, dir: -1 | 1) => { const j = i + dir; const arr = heroForm.values.hero_images; if (j < 0 || j >= arr.length) return; [arr[i], arr[j]] = [arr[j], arr[i]] }
const removeHero = async (i: number) => {
  const name = heroName(heroImages.value[i], i)
  if (!(await confirmDialog(t('notify.removeTitle'), t('notify.removeText', { name }), t('notify.removeConfirm'), 'danger'))) return
  heroForm.values.hero_images.splice(i, 1)
  heroForm.clearErrors(['hero_images'])
  toastInfo(t('admin.content.pendingSave', { name }))
}
const saveHero = () => heroForm.submit(async (v) => {
  const meta = { ...(heroPage.value?.meta ?? {}), hero_images: v.hero_images.map((i) => ({ url: i.url, path: i.path ?? null, alt_ar: nullable(i.alt_ar), alt_en: nullable(i.alt_en), width: i.width ?? null, height: i.height ?? null })) }
  if (heroPage.value) await api.patch(`/admin/content/pages/${heroPage.value.id}`, { meta })
  else await api.post('/admin/content/pages', { slug: heroSlug.value, title_ar: publicPageDef(heroSlug.value)?.label ?? heroSlug.value, title_en: heroSlug.value, is_published: true, meta })
  toastSuccess(t('notify.updated', { item: t('notify.entities.heroImages') }))
  await load()
})

// ---------------------------------------------------------------- contact inbox
const statuses: ContactMessageStatus[] = ['new', 'in_progress', 'closed']
const setStatus = async (m: ContactMessage, status: ContactMessageStatus, ev: Event) => {
  try {
    await api.patch(`/admin/contact-messages/${m.id}`, { status })
    m.status = status
    toastSuccess(t('notify.statusChangedTo', { item: `${t('notify.entities.contactMessage')} ${m.reference_no ?? ''}`.trim(), status: t(`admin.content.status.${status}`) }))
  } catch (e) {
    ;(ev.target as HTMLSelectElement).value = statuses.includes(m.status as ContactMessageStatus) ? m.status : 'new'
    toastApiError(e)
  }
}
const statusTone = (s: ContactMessage['status']) => (s === 'closed' ? 'approved' : s === 'in_progress' ? 'in_progress' : 'pending')
</script>
<template>
  <div>
    <PageHeader :title="kind === 'overview' ? $t('admin.content.title') : $t(CONTENT_LABEL_KEYS[kind])" :eyebrow="kind === 'overview' ? undefined : $t('admin.content.title')" :sub="kind === 'overview' ? $t('admin.content.sub') : $t(`admin.content.hub.desc.${kind}`)"><template #actions><AppButton v-if="isPosts" @click="openNew">{{ $t('admin.content.addItem') }}</AppButton></template></PageHeader>

    <!-- Overview: every section of the content, grouped -->
    <div v-if="kind === 'overview'" class="space-y-8">
      <InlineAlert tone="info">{{ $t('admin.content.hub.tip') }}</InlineAlert>
      <section v-for="g in CONTENT_GROUPS" :key="g.key" :aria-labelledby="`content-group-${g.key}`">
        <h2 :id="`content-group-${g.key}`" class="font-display text-lg font-bold text-ink">{{ $t(`admin.content.hub.groups.${g.key}`) }}</h2>
        <p class="mt-1 text-sm text-muted">{{ $t(`admin.content.hub.groupSub.${g.key}`) }}</p>
        <ul class="mt-4 divide-y divide-border overflow-hidden rounded-[22px] border border-border bg-surface">
          <li v-for="k in g.tabs" :key="k">
            <NuxtLink :to="{ query: { tab: k } }" class="group flex items-center gap-4 px-5 py-4 transition hover:bg-accent/[0.06] kbd-focus">
              <svg class="h-6 w-6 shrink-0 text-accent-text" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="CONTENT_ICONS[k]" /></svg>
              <span class="min-w-0 flex-1 md:grid md:grid-cols-[13rem_minmax(0,1fr)] md:items-baseline md:gap-6">
                <span class="block font-semibold text-ink">{{ $t(CONTENT_LABEL_KEYS[k]) }}</span>
                <span class="mt-1 block text-[0.9375rem] leading-7 text-muted md:mt-0">{{ $t(`admin.content.hub.desc.${k}`) }}</span>
              </span>
              <svg class="h-4 w-4 shrink-0 text-muted transition group-hover:text-accent-text rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
            </NuxtLink>
          </li>
        </ul>
      </section>
    </div>

    <template v-else>
      <NuxtLink :to="{ query: {} }" class="mb-3 inline-flex items-center gap-1.5 text-sm font-medium text-accent-text hover:underline kbd-focus rounded">
        <svg class="h-4 w-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6" /></svg>{{ $t('admin.content.hub.back') }}
      </NuxtLink>
      <Tabs v-if="tabs.length" v-model="kind" :tabs="tabs" variant="pills" class="w-fit mb-5" />
    </template>
    <div v-if="loading" class="text-muted">{{ $t('common.loading') }}</div>

    <!-- Contact inbox -->
    <div v-else-if="kind === 'messages'" class="card overflow-x-auto"><table class="table-base"><thead><tr><th>{{ $t('common.reference') }}</th><th>{{ $t('contact.category') }}</th><th>{{ $t('common.name') }}</th><th>{{ $t('contact.message') }}</th><th>{{ $t('admin.content.assignedTo') }}</th><th>{{ $t('common.status') }}</th><th>{{ $t('common.date') }}</th></tr></thead><tbody>
      <tr v-for="m in messages" :key="m.id"><td class="num">{{ m.reference_no }}</td><td>{{ m.category_label ?? label('contactCategory', m.category) }}</td><td class="font-medium">{{ m.name }}<span class="block text-xs text-muted ltr text-start">{{ m.email }}</span></td><td class="text-sm max-w-xs">{{ m.message }}</td><td class="text-sm text-muted">{{ m.assigned_to ?? '—' }}</td>
        <td><div class="flex items-center gap-2"><AppBadge kind="generic" :value="statusTone(m.status)" :label="$t(`admin.content.status.${m.status}`)" /><label class="sr-only" :for="`st-${m.id}`">{{ $t('common.status') }}</label><select :id="`st-${m.id}`" class="input h-8 py-0 text-xs w-auto" :value="statuses.includes(m.status as ContactMessageStatus) ? m.status : 'new'" @change="setStatus(m, ($event.target as HTMLSelectElement).value as ContactMessageStatus, $event)"><option v-for="s in statuses" :key="s" :value="s">{{ $t(`admin.content.status.${s}`) }}</option></select></div></td>
        <td class="text-muted num whitespace-nowrap">{{ date(m.created_at) }}</td></tr>
      <tr v-if="!messages.length"><td colspan="7" class="text-center text-muted py-6">{{ $t('common.noData') }}</td></tr>
    </tbody></table></div>

    <!-- Public pages marketing copy (pages.meta.sections) -->
    <PageSectionsEditor v-else-if="kind === 'sections'" />

    <!-- Site menus: header links and footer link groups (meta.nav on the `navigation` page) -->
    <NavigationEditor v-else-if="kind === 'menus'" />

    <!-- Any text of the platform, Arabic / English (meta.texts on the `ui-texts` page) -->
    <UiTextsEditor v-else-if="kind === 'texts'" />

    <!-- The quick search and filters of the directories, and the «request a call» form -->
    <VisitorFiltersEditor v-else-if="kind === 'filters'" />

    <!-- «مشاريعنا»: the showcase of the group's projects, ordered by dragging -->
    <PortfolioEditor v-else-if="kind === 'portfolio'" />

    <!-- Home hero images (BRD-03) -->
    <div v-else-if="kind === 'home'" class="space-y-5">
      <SectionCard :title="$t('admin.content.hero.title')" :sub="heroSlug === 'home' ? $t('admin.content.hero.sub') : $t('admin.content.hero.subPage')">
        <form novalidate @submit.prevent="saveHero">
          <FormField v-model="heroSlug" name="hero_page" type="select" :label="$t('admin.content.hero.page')" :options="heroPageOptions" :placeholder="$t('admin.content.hero.page')" class="mb-5 max-w-sm" />
          <InlineAlert v-if="!heroPage" tone="info" class="mb-4">{{ $t('admin.content.hero.noPage') }}</InlineAlert>
          <ul v-if="heroImages.length" class="space-y-4">
            <li v-for="(img, i) in heroImages" :key="img.url" class="grid sm:grid-cols-[12rem_1fr_auto] gap-4 items-start rounded-xl border border-border bg-ink/[0.03] p-3">
              <img :src="img.url" :alt="heroAlt(img)" :width="img.width ?? 400" :height="img.height ?? 300" loading="lazy" decoding="async" class="aspect-[4/3] w-full rounded-xl object-cover bg-surface">
              <div class="space-y-3 min-w-0">
                <FormField v-model="img.alt_ar" :name="`hero_images.${i}.alt_ar`" :label="$t('admin.content.hero.altAr')" :help="$t('admin.content.hero.altHelp')" :error="heroForm.errors.value[`hero_images.${i}.alt_ar`]" :maxlength="RULES.titleMax" />
                <FormField v-model="img.alt_en" :name="`hero_images.${i}.alt_en`" :label="$t('admin.content.hero.altEn')" :error="heroForm.errors.value[`hero_images.${i}.alt_en`]" :maxlength="RULES.titleMax" ltr />
                <p class="text-xs text-muted num ltr text-start">{{ img.width }}×{{ img.height }}<i class="sep" aria-hidden="true" />webp</p>
              </div>
              <div class="flex sm:flex-col gap-1">
                <AppButton size="sm" variant="ghost" icon :disabled="i === 0" :aria-label="$t('admin.content.hero.moveUp')" @click="moveHero(i, -1)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 15l-6-6-6 6" /></svg></AppButton>
                <AppButton size="sm" variant="ghost" icon :disabled="i === heroImages.length - 1" :aria-label="$t('admin.content.hero.moveDown')" @click="moveHero(i, 1)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></AppButton>
                <AppButton size="sm" variant="ghost" icon class="!text-danger hover:!bg-danger/10" :aria-label="`${$t('common.delete')}: ${heroName(img, i)}`" @click="removeHero(i)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg></AppButton>
              </div>
            </li>
          </ul>
          <!-- nothing uploaded: the page shows its default photo -->
          <div v-else class="grid sm:grid-cols-[12rem_1fr] gap-4 items-center rounded-xl border border-dashed border-border p-3">
            <div class="aspect-[4/3] overflow-hidden rounded-xl bg-surface"><SitePhoto :name="PAGE_PHOTOS[heroSlug]" sizes="192px" /></div>
            <div><p class="font-display font-bold text-ink">{{ $t('admin.content.hero.empty') }}</p><p class="mt-1 text-sm text-muted">{{ $t('admin.content.hero.emptyText') }}</p></div>
          </div>
          <p v-if="heroForm.errors.value.hero_images" class="error-text mt-2" role="alert">{{ heroForm.errors.value.hero_images }}</p>
          <FileUpload v-if="heroImages.length < heroMax" class="mt-4" :label="$t('admin.content.hero.upload')" accept=".jpg,.jpeg,.png,.webp,.gif" :max-mb="RULES.cmsImageMaxMb" :disabled="uploading" @file="onHeroFile" @error="toastError($event)" />
          <p v-else class="mt-4 text-xs text-muted">{{ $t('admin.content.hero.maxN', { n: heroMax }) }}</p>
          <FormAlert :message="heroForm.formError.value" class="mt-4" /><div class="mt-5 flex justify-end"><AppButton type="submit" :loading="heroForm.submitting.value" :disabled="uploading">{{ $t('common.save') }}</AppButton></div>
        </form>
      </SectionCard>
    </div>

    <!-- Content list (posts: news, events, stories, partners, resources, FAQs, pages & policies) -->
    <div v-else-if="isPosts" class="card overflow-x-auto"><table class="table-base"><thead><tr><th>{{ $t('admin.content.slug') }}</th><th>{{ $t('admin.content.titleAr') }}</th><th>{{ $t('common.status') }}</th><th>{{ $t('common.date') }}</th><th></th></tr></thead><tbody><tr v-for="c in items" :key="c.id"><td class="ltr text-start text-xs num">{{ c.slug }}</td><td class="font-medium">{{ c.title_ar ?? c.title }}<span v-if="c.title_en" class="block text-xs text-muted ltr text-start">{{ c.title_en }}</span><span v-if="kind === 'news' && (c.author_name ?? c.author?.name)" class="block text-xs text-teal-text">{{ $t('news.by', { name: c.author_name ?? c.author?.name }) }}</span><span v-if="kind === 'stories' && (c.sector_ar ?? c.sector)" class="block text-xs text-teal-text">{{ c.sector_ar ?? c.sector }}<template v-if="c.beneficiaries != null"><i class="sep" aria-hidden="true" />{{ $t('stories.beneficiaries') }}: <span class="num">{{ c.beneficiaries }}</span></template></span><span v-if="kind === 'partners'" class="mt-1 flex items-center gap-2"><img v-if="c.meta?.logo?.url" :src="c.meta.logo.url" :alt="c.meta.logo.alt_ar ?? c.title_ar" :width="c.meta.logo.width ?? 80" :height="c.meta.logo.height ?? 32" loading="lazy" decoding="async" data-theme="light" class="h-7 w-auto max-w-[5.5rem] object-contain rounded-md bg-surface px-1 py-0.5"><AppBadge kind="generic" :value="c.approved_for_display ? 'approved' : 'pending'" :label="c.approved_for_display ? $t('admin.content.growth.approvedBadge') : $t('admin.content.growth.notApprovedBadge')" /></span><span v-if="kind === 'resources'" class="block text-xs text-teal-text">{{ $t(`resources.audience.${c.audience ?? 'all'}`) }}<template v-if="c.meta?.file?.name"><i class="sep" aria-hidden="true" /><span class="ltr">{{ c.meta.file.name }}</span></template></span></td><td><AppBadge kind="generic" :value="c.is_published ? 'approved' : 'pending'" :label="c.is_published ? $t('admin.content.published') : $t('admin.content.draft')" /></td><td class="text-muted num whitespace-nowrap">{{ date(c.published_at ?? c.starts_at) }}</td><td class="text-end whitespace-nowrap"><AppButton size="sm" variant="outline" @click="openEdit(c)">{{ $t('common.edit') }}</AppButton> <AppButton size="sm" variant="ghost" @click="togglePublish(c)">{{ c.is_published ? $t('admin.content.unpublish') : $t('admin.content.publish') }}</AppButton><AppButton v-if="isGrowth" size="sm" variant="ghost" class="!text-danger hover:!bg-danger/10" :aria-label="`${$t('common.delete')}: ${itemName(c)}`" @click="remove(c)">{{ $t('common.delete') }}</AppButton></td></tr><tr v-if="!items.length"><td colspan="5" class="text-center text-muted py-6">{{ $t('common.noData') }}</td></tr></tbody></table></div>

    <Modal :open="open" :title="editing ? $t('common.edit') : $t('admin.content.addItem')" size="lg" @close="open = false">
      <form class="space-y-3" novalidate @submit.prevent="save">
        <div class="grid sm:grid-cols-2 gap-3">
          <FormField v-model="form.slug" name="slug" :label="$t('admin.content.slug')" :help="$t('admin.content.slugHelp')" :placeholder="$t('common.optional')" :error="err.slug" :maxlength="RULES.slugMax" ltr autocomplete="off" />
          <FormField v-if="contentKind === 'faqs'" v-model="form.category" name="category" type="select" :label="$t('contact.category')" :options="['general', 'investor', 'entrepreneur', 'membership'].map((c) => ({ value: c, label: $t(`faq.categories.${c}`) }))" :error="err.category" />
          <FormField v-model="form.is_published" name="is_published" type="checkbox" :label="$t('admin.content.publish')" class="self-end" />
        </div>
        <FormField v-model="form.title_ar" name="title_ar" :label="titleLabel" :error="err.title_ar" :maxlength="RULES.titleMax" required />
        <FormField v-model="form.title_en" name="title_en" :label="titleEnLabel" :error="err.title_en" :maxlength="RULES.titleMax" ltr />
        <FormField v-model="form.body_ar" name="body_ar" type="textarea" :label="bodyLabel" :help="isGrowth ? undefined : $t('admin.content.bodyHelp')" :error="err.body_ar" :rows="isGrowth ? 3 : 6" />
        <FormField v-model="form.body_en" name="body_en" type="textarea" :label="bodyEnLabel" :error="err.body_en" :rows="3" ltr />

        <div v-if="contentKind === 'news' || contentKind === 'events'" class="grid sm:grid-cols-2 gap-3">
          <FormField v-if="contentKind === 'events'" v-model="form.audience" name="audience" type="select" :label="$t('ladm.content.audienceLabel')" :help="$t('ladm.content.audienceHelp')" :options="eventAudiences" :error="err.audience" />
          <FormField v-model="form.listing_id" name="listing_id" type="select" :label="$t('ladm.content.listing')" :help="$t('ladm.content.listingHelp')" :options="listingOptions" :error="err.listing_id" />
        </div>

        <!-- growth content: stories / partners / resources -->
        <template v-if="isGrowth">
          <div class="grid sm:grid-cols-[1fr_8rem] gap-3">
            <FormField v-model="form.link_url" name="link_url" type="url" :label="$t('admin.content.growth.linkUrl')" :help="$t('admin.content.growth.linkHelp')" :error="err.link_url" ltr />
            <FormField v-model="form.sort" name="sort" type="number" :label="$t('admin.content.growth.sort')" :error="err.sort" :min="0" />
          </div>
          <template v-if="contentKind === 'stories'">
            <div class="grid sm:grid-cols-2 gap-3">
              <FormField v-model="form.sector_ar" name="sector_ar" :label="$t('admin.content.growth.sectorAr')" :error="err.sector_ar" :maxlength="RULES.cmsSectorMax" />
              <FormField v-model="form.sector_en" name="sector_en" :label="$t('admin.content.growth.sectorEn')" :error="err.sector_en" :maxlength="RULES.cmsSectorMax" ltr />
              <FormField v-model="form.impact_metric_ar" name="impact_metric_ar" :label="$t('admin.content.growth.impactMetricAr')" :help="$t('admin.content.growth.impactMetricHelp')" :error="err.impact_metric_ar" :maxlength="RULES.titleMax" />
              <FormField v-model="form.impact_metric_en" name="impact_metric_en" :label="$t('admin.content.growth.impactMetricEn')" :error="err.impact_metric_en" :maxlength="RULES.titleMax" ltr />
            </div>
            <FormField v-model="form.beneficiaries" name="beneficiaries" type="number" :label="$t('admin.content.growth.beneficiaries')" :error="err.beneficiaries" :min="0" :max="RULES.beneficiariesMax" class="sm:max-w-xs" />
            <InlineAlert tone="info">{{ $t('admin.content.growth.demoHint') }}</InlineAlert>
          </template>
          <template v-if="contentKind === 'partners'">
            <FormField v-model="form.approved_for_display" name="approved_for_display" type="checkbox" :label="$t('admin.content.growth.approved')" :help="$t('admin.content.growth.approvedHelp')" />
            <InlineAlert v-if="partnerBlocked" tone="warning">{{ $t('admin.content.growth.approvalRequired') }}</InlineAlert>
          </template>
          <FormField v-if="contentKind === 'resources'" v-model="form.audience" name="audience" type="select" :label="$t('admin.content.growth.audience')" :options="audiences" :error="err.audience" class="sm:max-w-xs" />

          <fieldset v-if="contentKind === 'stories' || contentKind === 'partners'" class="rounded-xl border border-border p-4 space-y-3">
            <legend class="px-1 text-sm font-semibold text-ink">{{ $t('admin.content.growth.logoLegend') }}</legend>
            <div v-if="form.logo" class="grid sm:grid-cols-[8rem_1fr] gap-4 items-start">
              <img :src="form.logo.url" :alt="form.logo.alt_ar ?? ''" :width="form.logo.width ?? 240" :height="form.logo.height ?? 96" loading="lazy" decoding="async" data-theme="light" class="h-20 w-full rounded-xl object-contain bg-surface border border-border p-2">
              <div class="space-y-3">
                <FormField v-model="form.logo.alt_ar" name="logo.alt_ar" :label="$t('admin.content.hero.altAr')" :error="err['logo.alt_ar']" :maxlength="RULES.titleMax" />
                <FormField v-model="form.logo.alt_en" name="logo.alt_en" :label="$t('admin.content.hero.altEn')" :error="err['logo.alt_en']" :maxlength="RULES.titleMax" ltr />
                <AppButton size="sm" variant="ghost" class="!text-danger hover:!bg-danger/10" @click="removeAttachment('logo')">{{ $t('admin.content.cover.remove') }}</AppButton>
              </div>
            </div>
            <FileUpload v-else :label="$t('admin.content.growth.logoUpload')" accept=".jpg,.jpeg,.png,.webp" :max-mb="RULES.cmsImageMaxMb" :disabled="uploading" @file="onLogoFile" @error="toastError($event)" />
          </fieldset>

          <fieldset v-if="contentKind === 'resources'" class="rounded-xl border border-border p-4 space-y-3">
            <legend class="px-1 text-sm font-semibold text-ink">{{ $t('admin.content.growth.fileLegend') }}</legend>
            <div v-if="form.file" class="flex flex-wrap items-center justify-between gap-3 text-sm">
              <a :href="form.file.url" target="_blank" rel="noopener" class="link ltr">{{ form.file.name ?? form.file.path }}</a>
              <AppButton size="sm" variant="ghost" class="!text-danger hover:!bg-danger/10" @click="removeAttachment('file')">{{ $t('admin.content.growth.removeFile') }}</AppButton>
            </div>
            <FileUpload v-else :label="$t('admin.content.growth.fileUpload')" accept=".pdf,.docx,.xlsx,.pptx" :max-mb="RULES.cmsFileMaxMb" :disabled="uploading" @file="onResourceFile" @error="toastError($event)" />
          </fieldset>
        </template>

        <template v-if="contentKind === 'events'">
          <div class="grid sm:grid-cols-2 gap-3">
            <FormField v-model="form.starts_at" name="starts_at" type="datetime-local" :label="$t('admin.content.event.startsAt')" :error="err.starts_at" ltr />
            <FormField v-model="form.ends_at" name="ends_at" type="datetime-local" :label="$t('admin.content.event.endsAt')" :error="err.ends_at" ltr />
          </div>
          <FormField v-model="form.location" name="location" :label="$t('events.where')" :error="err.location" :maxlength="RULES.cmsLocationMax" />
          <FormField v-model="form.registration_url" name="registration_url" type="url" :label="$t('admin.content.event.registrationUrl')" :error="err.registration_url" ltr />
        </template>

        <fieldset v-if="contentKind === 'news'" class="rounded-xl border border-border p-4 space-y-3">
          <legend class="px-1 text-sm font-semibold text-ink">{{ $t('admin.content.author.legend') }}</legend>
          <p class="text-xs text-muted -mt-1">{{ $t('admin.content.author.help') }}</p>
          <div class="grid sm:grid-cols-2 gap-3">
            <FormField v-model="form.author_name" name="author_name" :label="$t('admin.content.author.name')" :error="err.author_name" :maxlength="RULES.cmsAuthorNameMax" />
            <FormField v-model="form.author_title" name="author_title" :label="$t('admin.content.author.jobTitle')" :error="err.author_title" :maxlength="RULES.cmsAuthorTitleMax" />
          </div>
          <FormField v-model="form.author_bio" name="author_bio" type="textarea" :label="$t('admin.content.author.bio')" :error="err.author_bio" :maxlength="RULES.noteMax" :rows="3" />
          <div class="grid sm:grid-cols-2 gap-3">
            <FormField v-model="form.author_avatar_url" name="author_avatar_url" type="url" :label="$t('admin.content.author.avatarUrl')" :error="err.author_avatar_url" ltr />
            <FormField v-model="form.author_linkedin_url" name="author_linkedin_url" type="url" :label="$t('admin.content.author.linkedin')" :error="err.author_linkedin_url" ltr />
          </div>
        </fieldset>

        <fieldset v-if="contentKind === 'news' || contentKind === 'events' || contentKind === 'stories'" class="rounded-xl border border-border p-4 space-y-3">
          <legend class="px-1 text-sm font-semibold text-ink">{{ $t('admin.content.cover.legend') }}</legend>
          <div v-if="form.cover" class="grid sm:grid-cols-[10rem_1fr] gap-4 items-start">
            <img :src="form.cover.url" :alt="form.cover.alt_ar ?? ''" :width="form.cover.width ?? 400" :height="form.cover.height ?? 225" loading="lazy" decoding="async" class="aspect-video w-full rounded-xl object-cover bg-surface">
            <div class="space-y-3">
              <FormField v-model="form.cover.alt_ar" name="cover.alt_ar" :label="$t('admin.content.hero.altAr')" :error="err['cover.alt_ar']" :maxlength="RULES.titleMax" />
              <FormField v-model="form.cover.alt_en" name="cover.alt_en" :label="$t('admin.content.hero.altEn')" :error="err['cover.alt_en']" :maxlength="RULES.titleMax" ltr />
              <AppButton size="sm" variant="ghost" class="!text-danger hover:!bg-danger/10" @click="removeAttachment('cover')">{{ $t('admin.content.cover.remove') }}</AppButton>
            </div>
          </div>
          <FileUpload v-else :label="$t('admin.content.cover.upload')" accept=".jpg,.jpeg,.png,.webp,.gif" :max-mb="RULES.cmsImageMaxMb" :disabled="uploading" @file="onCoverFile" @error="toastError($event)" />
        </fieldset>
      </form>
      <template #footer><FormAlert :message="contentForm.formError.value" class="basis-full" /><AppButton variant="ghost" @click="open = false">{{ $t('common.cancel') }}</AppButton><AppButton :loading="contentForm.submitting.value" :disabled="uploading || partnerBlocked" @click="save">{{ $t('common.save') }}</AppButton></template>
    </Modal>
  </div>
</template>
