<script setup lang="ts">
/**
 * Admin → content → «محتوى الصفحات»: one public page on one screen, as «تعديل هذه الصفحة» opens it. The photo at its
 * top and every text a visitor meets on it, section by section in the page's own order, in Arabic and English, each
 * field already holding what the page shows now; one button saves all of it.
 *
 * Which texts a page has is read from the page itself when the site is built (build/pageTexts.ts). They are kept in
 * three places, which the person never has to know: copy of the page (pages.meta.sections, utils/pageSections.ts), any
 * other text (an override of the locale text or of a name the API gives, useUiTextsAdmin) and, for a legal page, its document. Only what differs
 * from the platform's own wording is stored, so the rest keeps following it. Things shown on the page but kept
 * elsewhere (the questions, the news, the fees) are linked at the top.
 *
 * A field left empty takes its text off the page: it is stored as `off` in that language, and the page prints nothing
 * there. The platform's wording comes back only with «إرجاع النص الأصلي». Names of statuses, questions of a test,
 * labels of form fields, words for screen readers and search engines cannot be taken off: empty, they go back to the original.
 */
import { z, type ZodType } from 'zod'
import type { PageTextGroup } from '~/build/pageTexts'
import type { ContentItem } from '~/types/api'
import { LEGAL_DOCUMENTS, PAGE_EXTRA_ICONS, buttonsPageOf, pageExtraLink } from '~/utils/adminContent'
import type { PageTextRow } from '~/utils/pageRows'
import { PUBLIC_PAGE_AREAS, PUBLIC_PAGE_SECTIONS, SECTION_LIMITS, publicPageDef, sectionOff, type PageSectionDef, type PageSections, type PublicPageSlug, type SectionItem } from '~/utils/pageSections'
import { SITE_BUTTON_PAGES } from '~/utils/siteButtons'
import { foldText, fromMessage, uiTextOff, uiTextRemovable, type UiTextEntry } from '~/utils/uiTexts'
import { vmsg } from '~/utils/validation'
import { confirmDialog, toastApiError, toastError, toastSuccess } from '~/utils/notify'

type Loc = 'ar' | 'en'
type Value = string | string[] | SectionItem[]
type Pair = Record<Loc, Value>
type Item = { type: 'section'; def: PageSectionDef } | { type: 'text'; key: string }
interface Part { id: string; title: string; heading: string | null; items: Item[] }

const { t, locale } = useI18n()
const api = useApi()
const route = useRoute()
const router = useRouter()
const localePath = useLocalePath()
const auth = useAuthStore()
const texts = useUiTextsAdmin()
const LOCALES: Loc[] = ['ar', 'en']
const lang = computed<Loc>(() => (locale.value === 'en' ? 'en' : 'ar'))

// ---------------------------------------------------------------- which page
const asked = () => publicPageDef(String(route.query.page ?? ''))?.slug ?? 'home'
const slug = ref<PublicPageSlug>(asked())
const def = computed(() => publicPageDef(slug.value) ?? PUBLIC_PAGE_SECTIONS[0])
const areas = PUBLIC_PAGE_AREAS.map((a) => ({ key: a, pages: PUBLIC_PAGE_SECTIONS.filter((p) => p.area === a) }))
const photoSlug = computed(() => (slug.value in PAGE_PHOTOS ? slug.value as keyof typeof PAGE_PHOTOS : null))
const buttonsPage = computed(() => { const key = buttonsPageOf(def.value); return SITE_BUTTON_PAGES.some((p) => p.key === key) ? key : null })
const documentSlug = computed(() => LEGAL_DOCUMENTS[slug.value] ?? null)
// the questions of the call form are edited by those who work on the call desk
const extras = computed(() => (def.value.also ?? []).filter((x) => x !== 'documents' && (x !== 'questions' || auth.canAny('calls.manage'))))
const labelOf = (s: string) => publicPageDef(s)?.label ?? s

// ---------------------------------------------------------------- copy of the page (validated on save)
const tooLong = (x: unknown) => typeof x === 'string' && x.trim().length > SECTION_LIMITS.maxString
const sectionValue = z.unknown().superRefine((v, ctx) => {
  const long = () => vmsg('maxLength', { n: SECTION_LIMITS.maxString })
  if (typeof v === 'string') return void (tooLong(v) && ctx.addIssue({ code: 'custom', message: long() }))
  if (!Array.isArray(v)) return
  if (v.length > SECTION_LIMITS.maxItems) ctx.addIssue({ code: 'custom', message: t('admin.content.sections.maxItems', { n: SECTION_LIMITS.maxItems }) })
  v.forEach((item, i) => {
    if (tooLong(item)) ctx.addIssue({ code: 'custom', path: [i], message: long() })
    else if (item && typeof item === 'object') for (const [k, x] of Object.entries(item)) if (tooLong(x)) ctx.addIssue({ code: 'custom', path: [i, k], message: long() })
  })
})
const docText = z.string().nullish()
const schema = z.object({
  sections: z.record(z.string(), z.object({ ar: sectionValue, en: sectionValue })),
  document: z.object({ title_ar: z.string(), title_en: docText, body_ar: docText, body_en: docText }).superRefine((d, ctx) => { if (documentSlug.value && !d.title_ar.trim()) ctx.addIssue({ code: 'custom', path: ['title_ar'], message: vmsg('requiredNamed', { field: t('admin.content.titleAr') }) }) }),
})
interface Model extends Record<string, unknown> { sections: Record<string, Pair>; document: { title_ar: string; title_en: string; body_ar: string; body_en: string } }
const blankDocument = () => ({ title_ar: '', title_en: '', body_ar: '', body_en: '' })
const aliases = Object.fromEntries(PUBLIC_PAGE_SECTIONS.flatMap((p) => p.sections.flatMap((x) => LOCALES.map((loc) => [`meta.sections.${x.key}.${loc}`, `sections.${x.key}.${loc}`]))))
const form = useZodForm(schema as unknown as ZodType<Model>, { sections: {}, document: blankDocument() } as Model, { aliases: { ...aliases, ...Object.fromEntries(Object.keys(blankDocument()).map((k) => [k, `document.${k}`])) } })
const draft = computed(() => form.values.sections)
const originals = shallowRef<Record<string, Pair>>({})

const blankItem = (s: PageSectionDef): SectionItem => Object.fromEntries((s.fields ?? []).map((f) => [f.key, f.type === 'boolean' ? false : '']))
const itemOf = (s: PageSectionDef, from: Record<string, unknown>): SectionItem => Object.fromEntries((s.fields ?? []).map((f) => [f.key, f.type === 'boolean' ? from[f.key] === true || from[f.key] === 'true' || from[f.key] === '1' : typeof from[f.key] === 'string' ? from[f.key] as string : '']))
/** The platform's wording of a section: its locale text, as a visitor reads it when nothing was written here. */
const wording = (s: PageSectionDef, loc: Loc): Value => {
  if (s.type === 'text' || s.type === 'textarea') return texts.current(s.i18nKey)[loc]
  const node = texts.node(loc, s.i18nKey)
  const entries = node && typeof node === 'object' ? Object.entries(node) : []
  const text = (path: string, v: unknown) => (typeof v === 'string' ? texts.current(path)[loc] || fromMessage(v) : v)
  if (s.type === 'list') return entries.map(([k, v]) => text(`${s.i18nKey}.${k}`, v)).filter((x): x is string => typeof x === 'string' && x !== '')
  return entries.map(([k, v]) => itemOf(s, Object.fromEntries(Object.entries((v ?? {}) as Record<string, unknown>).map(([f, x]) => [f, text(`${s.i18nKey}.${k}.${f}`, x)]))))
}
/** What the CMS keeps for a section, or null when it is empty and the platform's wording shows. */
const written = (s: PageSectionDef, v: unknown): Value | null => {
  if (s.type === 'text' || s.type === 'textarea') return typeof v === 'string' && v.trim() ? v : null
  if (!Array.isArray(v)) return null
  const rows = s.type === 'list' ? v.filter((x): x is string => typeof x === 'string' && x.trim() !== '') : v.filter((x) => x && typeof x === 'object' && !Array.isArray(x)).map((x) => ({ ...blankItem(s), ...itemOf(s, x as SectionItem) }))
  return rows.length ? rows as Value : null
}
const clean = (s: PageSectionDef, v: Value): Value => {
  if (typeof v === 'string') return v.trim()
  if (s.type === 'list') return (v as string[]).map((x) => x.trim()).filter(Boolean)
  return (v as SectionItem[]).map((item) => Object.fromEntries(Object.entries(item).map(([k, x]) => [k, typeof x === 'string' ? x.trim() : x])) as SectionItem).filter((item) => Object.values(item).some((x) => typeof x === 'string' && x !== ''))
}
/** What a field shows for a section the person emptied. */
const blank = (s: PageSectionDef): Value => (s.type === 'text' || s.type === 'textarea' ? '' : [])
/**
 * What is stored: a section only in the languages that say something other than the platform's wording, and in `off`
 * the languages the person emptied, where the page shows nothing.
 */
const sectionsToStore = (): PageSections => {
  const out: PageSections = {}
  for (const s of def.value.sections) {
    const pair = draft.value[s.key]
    if (!pair) continue
    const off: Loc[] = []
    const own = Object.fromEntries(LOCALES.map((loc) => {
      const v = clean(s, pair[loc])
      const was = clean(s, originals.value[s.key][loc])
      if (!v.length) { if (was.length) off.push(loc); return [loc, null] }
      return [loc, JSON.stringify(v) === JSON.stringify(was) ? null : v]
    })) as Record<Loc, Value | null>
    if (own.ar !== null || own.en !== null || off.length) out[s.key] = { ...own, ...(off.length ? { off } : {}) }
  }
  return out
}

// ---------------------------------------------------------------- every other text of the page
const rows = reactive<Record<string, PageTextRow>>({})
const pageTexts = shallowRef<Record<string, PageTextGroup[]>>({})
const parts = shallowRef<{ id: string; title: string | null; items: Item[] }[]>([])

/** The questions of a readiness test live outside the locale files (utils/assessments.ts): one part for each question. */
const quizGroups = (id: string): PageTextGroup[] => {
  const groups = new Map<string, PageTextGroup>()
  for (const { key } of assessmentTexts()) {
    if (!key.startsWith(`quiz.${id}.`)) continue
    const [what, which, field] = key.split('.').slice(2)
    const at = what === 'questions' ? `q-${which}` : what
    let g = groups.get(at)
    if (!g) groups.set(at, g = { title: what === 'questions' ? `quiz.${id}.questions.${which}.prompt` : `@quiz_${what}`, items: [] })
    g.items.push([key, field === 'prompt' || field === 'q' || field === 'label' && what === 'axes' ? 'title' : field === 'options' ? 'button' : 'text'])
  }
  return [...groups.values()]
}

/** Names of statuses and types the page gets from the API: `names.deal_status.open` (App\Support\PlatformNames). */
const apiNames = (groups: string[] = []) => groups.flatMap((g) => Object.keys(texts.originals.ar).filter((k) => k.startsWith(`names.${g}.`)))
/** What such a name is the name of: «حالة الفرصة». */
const nameOf = (key: string): string | undefined => { const m = /^(?:names|enums)\.(\w+)\./.exec(key); return m ? t(`admin.content.page.names.${m[1]}`) : undefined }

/** Which other pages show a text: whoever changes it knows where else it changes. */
const shownOn = computed(() => {
  const map = new Map<string, string[]>()
  const add = (key: string, page: string) => { if (!key.startsWith('#')) map.set(key, [...(map.get(key) ?? []), page]) }
  for (const [page, groups] of Object.entries(pageTexts.value)) {
    for (const g of groups) for (const [key] of g.items) add(key, page)
    for (const key of apiNames(publicPageDef(page)?.names)) add(key, page)
  }
  return map
})
const elsewhere = (key: string): string => {
  const others = (shownOn.value.get(key) ?? []).filter((s) => s !== slug.value)
  if (!others.length) return ''
  const names = others.slice(0, 3).map(labelOf).join(t('common.listSep'))
  return others.length > 3 ? t('admin.content.page.andMore', { pages: names, n: others.length - 3 }, others.length - 3) : names
}

const page = ref<ContentItem | null>(null)
const doc = ref<ContentItem | null>(null)
const loading = ref(true)
const failed = ref(false)
const photos = ref<{ dirty: boolean; uploading: boolean; save: () => Promise<boolean> } | null>(null)
const baseline = ref({ sections: '{}', document: '' })

const fill = () => {
  const cms = (page.value?.meta?.sections ?? {}) as PageSections
  originals.value = Object.fromEntries(def.value.sections.map((s) => [s.key, { ar: wording(s, 'ar'), en: wording(s, 'en') }]))
  const sections = Object.fromEntries(def.value.sections.map((s) => [s.key, Object.fromEntries(LOCALES.map((loc) => [loc, sectionOff(cms, s.key, loc) ? blank(s) : written(s, cms[s.key]?.[loc]) ?? structuredClone(originals.value[s.key][loc])])) as Pair]))
  const d = doc.value
  form.reset({ sections, document: d ? { title_ar: d.title_ar ?? d.title ?? '', title_en: d.title_en ?? '', body_ar: d.body_ar ?? d.body ?? '', body_en: d.body_en ?? '' } : blankDocument() } as Model)
  baseline.value = { sections: JSON.stringify(sectionsToStore()), document: JSON.stringify(form.values.document) }

  const groups = [...(pageTexts.value[slug.value] ?? [])]
  if (def.value.quiz) groups.splice(Math.max(0, groups.findIndex((g) => g.title === '@quiz')) + 1, 0, ...quizGroups(def.value.quiz))
  const named = apiNames(def.value.names).map((key): PageTextGroup['items'][number] => [key, 'other'])
  if (named.length) {
    const at = groups.findIndex((g) => g.title === '@names')
    if (at >= 0) groups[at] = { title: '@names', items: [...groups[at].items, ...named] }
    else groups.splice(groups.findIndex((g) => g.title === '@seo' || g.title === '@common') >>> 0, 0, { title: '@names', items: named })
  }
  for (const key of Object.keys(rows)) Reflect.deleteProperty(rows, key)
  parts.value = groups.map((g, i) => ({
    id: `part-${i}`,
    title: g.title,
    items: g.items.map(([key, kind]): Item | null => {
      if (key.startsWith('#')) { const s = def.value.sections.find((x) => x.key === key.slice(1)); return s ? { type: 'section', def: s } : null }
      const was = texts.original(key)
      rows[key] = { key, kind, of: nameOf(key), ...texts.current(key), was, plural: texts.isPlural(key) }
      return { type: 'text', key }
    }).filter((x): x is Item => !!x),
  })).filter((p) => p.items.length)
}

const load = async (quiet = false) => {
  const wanted = slug.value
  if (!quiet) loading.value = true
  failed.value = false
  try {
    const find = (s: string) => api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug: s }).then((r) => r.data.find((p) => p.slug === s) ?? null)
    const [map, , p, d] = await Promise.all([
      import('#build/page-texts.mjs').then((m) => m.default),
      texts.load(),
      def.value.sections.length ? find(wanted) : null,
      documentSlug.value ? find(documentSlug.value) : null,
    ])
    if (wanted !== slug.value) return
    pageTexts.value = map
    page.value = p
    doc.value = d
    fill()
    if (!quiet) opened.value = new Set(startOpen())
  } catch (e) { failed.value = true; void toastApiError(e) } finally { if (wanted === slug.value) loading.value = false }
}
onMounted(load)

// ---------------------------------------------------------------- what is changed
/** A text that may be taken off the page; the others go back to their original when left empty. */
const removable = (r: PageTextRow) => uiTextRemovable(r.key) && !r.plural && ((!r.of && r.kind !== 'field' && r.kind !== 'aria' && r.kind !== 'seo') || !!texts.saved.value.get(r.key)?.off?.length)
/** The person emptied this text in this language: the page shows nothing there. */
const gone = (r: PageTextRow, l: Loc) => removable(r) && !r[l].trim() && !!r.was[l].trim()
const changedTexts = computed<UiTextEntry[]>(() => Object.values(rows).flatMap((r) => {
  const now = texts.current(r.key)
  // spaces at the ends are no change
  const val = (l: Loc) => (gone(r, l) ? '' : [now[l], r.was[l]].find((x) => x.trim() === r[l].trim()) ?? (r[l].trim() || r.was[l]))
  if (LOCALES.every((l) => val(l) === now[l])) return []
  const off = LOCALES.filter((l) => gone(r, l))
  return [{ key: r.key, ar: !val('ar') || val('ar') === r.was.ar ? null : val('ar'), en: !val('en') || val('en') === r.was.en ? null : val('en'), ...(off.length ? { off } : {}) }]
}))
/** What this save takes off the page and was on it until now, by the words a person knows it by. */
const leaving = (): string[] => {
  const before = JSON.parse(baseline.value.sections) as PageSections
  const now = sectionsToStore()
  const short = (s: string) => (s.length > 60 ? `${s.slice(0, 60).trim()}…` : s)
  return [
    ...def.value.sections.filter((s) => LOCALES.some((l) => sectionOff(now, s.key, l) && !sectionOff(before, s.key, l))).map((s) => s.label),
    ...changedTexts.value.filter((e) => e.off?.some((l) => !uiTextOff(texts.saved.value.get(e.key), l))).map((e) => short((rows[e.key].was[lang.value] || rows[e.key].was.ar).split('|')[0].trim())),
  ]
}
const sectionsChanged = computed(() => !loading.value && JSON.stringify(sectionsToStore()) !== baseline.value.sections)
const documentChanged = computed(() => !!documentSlug.value && !loading.value && JSON.stringify(form.values.document) !== baseline.value.document)
// while another page loads, what is still here belongs to the page just left
const dirty = computed(() => !loading.value && !failed.value && (sectionsChanged.value || documentChanged.value || changedTexts.value.length > 0 || !!photos.value?.dirty))

const mayLeave = async () => !dirty.value || confirmDialog(t('admin.content.page.leaveTitle'), t('admin.content.page.leaveText', { page: def.value.label }), t('admin.content.page.leaveYes'), 'warning')
onBeforeRouteLeave(mayLeave)
onBeforeRouteUpdate(async (to) => (to.query.tab === route.query.tab && (to.query.page ?? 'home') === (route.query.page ?? 'home')) || mayLeave())
useEventListener('beforeunload', (e: BeforeUnloadEvent) => { if (dirty.value) e.preventDefault() })
/** The address decides the page, so every page of the editor has a link of its own. */
const pick = (e: Event) => {
  const el = e.target as HTMLSelectElement
  void router.push({ query: { ...route.query, page: el.value === 'home' ? undefined : el.value } }).then(() => { el.value = slug.value })
}
watch(() => route.query.page, () => {
  if (route.query.tab !== 'sections' || asked() === slug.value) return
  slug.value = asked()
  q.value = ''
  void load()
})

// ---------------------------------------------------------------- finding a text
const q = ref('')
const inLang = (s: PageSectionDef) => { const v = draft.value[s.key]?.[lang.value]; return typeof v === 'string' ? v : '' }
const heading = (title: string | null, items: Item[]): string => {
  if (title?.startsWith('@')) return t(`admin.content.page.parts.${title.slice(1)}`)
  const first = items[0]
  const text = title?.startsWith('#')
    ? inLang(def.value.sections.find((s) => s.key === title.slice(1))!)
    : rows[title ?? '']?.[lang.value] ?? (first.type === 'text' ? rows[first.key]?.[lang.value] : first.def.label) ?? ''
  return (text.split('|')[0].trim() || t('admin.content.page.parts.more')).replace(/\{\w+\}/g, '…')
}
const wordsOf = (x: Item): string => (x.type === 'text' ? `${rows[x.key]?.ar} ${rows[x.key]?.en}` : `${x.def.label} ${JSON.stringify(draft.value[x.def.key] ?? '')}`)
const shown = computed<Part[]>(() => {
  const term = foldText(q.value.trim())
  return parts.value.map((p) => ({ id: p.id, title: heading(p.title, p.items), heading: p.title, items: term ? p.items.filter((x) => foldText(wordsOf(x)).includes(term)) : p.items })).filter((p) => p.items.length)
})
const total = computed(() => parts.value.reduce((n, p) => n + p.items.length, 0))

const opened = ref(new Set<string>())
/** A short page opens whole; a long one opens its first parts. Words shared by the whole site wait at the end, closed. */
const startOpen = () => {
  const own = parts.value.filter((p) => !['@common', '@seo', '@names'].includes(p.title ?? ''))
  return (own.reduce((n, p) => n + p.items.length, 0) <= 70 ? own : own.slice(0, 2)).map((p) => p.id)
}
const isOpen = (id: string) => !!q.value.trim() || opened.value.has(id)
const toggle = (id: string) => {
  const next = new Set(opened.value)
  if (!next.delete(id)) next.add(id)
  opened.value = next
}
const allOpen = computed(() => parts.value.every((p) => opened.value.has(p.id)))
const toggleAll = () => { opened.value = new Set(allOpen.value ? [] : parts.value.map((p) => p.id)) }
const go = (id: string) => {
  opened.value = new Set([...opened.value, id])
  void nextTick(() => {
    const el = document.getElementById(id)
    if (!el) return
    // a glide over a few screens shows where one went; a long page would keep the person waiting
    const far = Math.abs(el.getBoundingClientRect().top) > innerHeight * 3
    el.scrollIntoView({ block: 'start', behavior: far || matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
  })
}

// ---------------------------------------------------------------- save
const saving = ref(false)
const save = async () => {
  if (changedTexts.value.some((e) => LOCALES.some((l) => (e[l]?.length ?? 0) > UI_TEXT_LIMITS.value))) return void toastError(t('admin.content.texts.tooLong', { n: UI_TEXT_LIMITS.value }))
  // a text left empty leaves the page: said once, with the names, before visitors stop seeing it
  const out = leaving()
  if (out.length) {
    const names = out.slice(0, 5).map((n) => `«${n}»`).join(t('common.listSep'))
    const list = out.length > 5 ? t('admin.content.page.goneMore', { names, n: out.length - 5 }, out.length - 5) : names
    if (!(await confirmDialog(t('admin.content.page.goneTitle', { n: out.length }, out.length), t('admin.content.page.goneText', { page: def.value.label, names: list }), t('admin.content.page.goneYes'), 'warning'))) return
  }
  saving.value = true
  try {
    if (photos.value?.dirty && !(await photos.value.save())) return
    const done = await form.submit(async (v) => {
      // the CMS page may have been made a moment ago by the photo above
      if (sectionsChanged.value) {
        const found = (await api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug: slug.value })).data.find((p) => p.slug === slug.value)
        const meta = { sections: sectionsToStore() }
        if (found) await api.patch(`/admin/content/pages/${found.id}`, { meta })
        else await api.post('/admin/content/pages', { slug: slug.value, title_ar: def.value.label, title_en: slug.value, is_published: true, meta })
      }
      if (documentChanged.value) {
        const d = { title_ar: v.document.title_ar.trim(), title_en: v.document.title_en.trim() || null, body_ar: v.document.body_ar.trim() || null, body_en: v.document.body_en.trim() || null }
        if (doc.value) await api.patch(`/admin/content/pages/${doc.value.id}`, d)
        else await api.post('/admin/content/pages', { slug: documentSlug.value, is_published: true, ...d })
      }
      if (changedTexts.value.length) await texts.save(changedTexts.value)
    })
    if (!done) return
    void toastSuccess(t('admin.content.page.saved', { page: def.value.label }))
    await load(true)
  } finally { saving.value = false }
}
</script>

<template>
  <div class="pce">
    <SectionCard>
      <div class="pce__top">
        <div class="min-w-0">
          <h2 class="pce__name">{{ def.label }}</h2>
          <p v-if="!def.perItem && def.area !== 'shared'" class="ltr text-start text-sm text-muted">{{ localePath(def.path) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
          <AppButton v-if="!def.perItem" :href="localePath(def.path)" variant="outline">{{ $t('admin.content.page.view') }}</AppButton>
          <AppButton v-if="buttonsPage" :to="{ query: { tab: 'buttons', page: buttonsPage } }" variant="secondary">{{ $t('admin.content.buttons.ofPage') }}</AppButton>
        </div>
      </div>
      <p v-if="def.perItem" class="mt-3 max-w-3xl text-sm leading-7 text-t2">{{ $t('admin.content.page.perItem') }}</p>
      <div class="pce__tools">
        <label class="block"><span class="label">{{ $t('admin.content.page.pick') }}</span>
          <select class="input" name="section_page" :value="slug" @change="pick"><optgroup v-for="a in areas" :key="a.key" :label="$t(`admin.content.page.areas.${a.key}`)"><option v-for="p in a.pages" :key="p.slug" :value="p.slug">{{ p.label }}</option></optgroup></select>
        </label>
        <label class="block"><span class="label">{{ $t('admin.content.page.find') }}</span><input v-model="q" type="search" class="input" :placeholder="$t('admin.content.page.findHint')"></label>
      </div>
      <div v-if="extras.length" class="mt-5 border-t border-border pt-4">
        <h3 class="text-sm font-semibold text-ink">{{ $t('admin.content.page.alsoTitle') }}</h3>
        <ul class="pce__also">
          <li v-for="x in extras" :key="x"><NuxtLink :to="localePath(pageExtraLink(x))" class="kbd-focus"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="PAGE_EXTRA_ICONS[x]" /></svg>{{ $t(`admin.content.page.also.${x}`) }}</NuxtLink></li>
        </ul>
      </div>
    </SectionCard>

    <p v-if="loading" class="mt-5 text-muted" role="status">{{ $t('common.loading') }}</p>
    <EmptyState v-else-if="failed" class="mt-5" icon="alert" :title="$t('admin.content.page.failed')"><AppButton @click="load()">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <div v-else class="pce__body">
      <nav v-if="parts.length > 2 && !q.trim()" class="pce__index" :aria-label="$t('admin.content.page.index')">
        <p class="text-xs font-semibold text-muted">{{ $t('admin.content.page.index') }}</p>
        <ul><li v-for="p in shown" :key="p.id"><button type="button" class="kbd-focus" @click="go(p.id)">{{ p.title }}</button></li></ul>
      </nav>

      <div class="min-w-0 space-y-4">
        <section v-if="photoSlug && !q.trim()" class="card pce__part" :inert="saving">
          <h2 class="pce__h">{{ $t('admin.content.page.photo') }}</h2>
          <div class="pce__in pt-4"><PagePhotosEditor ref="photos" :key="photoSlug" :slug="photoSlug" embedded /></div>
        </section>

        <section v-if="documentSlug && !q.trim()" class="card pce__part" :inert="saving">
          <h2 class="pce__h">{{ $t('admin.content.page.document') }}</h2>
          <div class="pce__in grid gap-4 pt-4 lg:grid-cols-2">
            <FormField v-model="form.values.document.title_ar" name="document.title_ar" :label="$t('admin.content.titleAr')" :error="form.errors.value['document.title_ar']" :maxlength="RULES.titleMax" required />
            <FormField v-model="form.values.document.title_en" name="document.title_en" :label="$t('admin.content.titleEn')" :error="form.errors.value['document.title_en']" :maxlength="RULES.titleMax" ltr />
            <FormField v-model="form.values.document.body_ar" name="document.body_ar" type="textarea" :label="$t('admin.content.bodyAr')" :help="$t('admin.content.bodyHelp')" :error="form.errors.value['document.body_ar']" :rows="16" />
            <FormField v-model="form.values.document.body_en" name="document.body_en" type="textarea" :label="$t('admin.content.bodyEn')" :error="form.errors.value['document.body_en']" :rows="16" ltr />
          </div>
        </section>

        <div class="flex flex-wrap items-center justify-between gap-3 px-1">
          <p class="num text-sm text-muted" aria-live="polite">{{ q.trim() ? $t('admin.content.page.found', { n: shown.reduce((n, p) => n + p.items.length, 0) }, shown.reduce((n, p) => n + p.items.length, 0)) : $t('admin.content.page.count', { n: total }, total) }}</p>
          <AppButton v-if="!q.trim() && parts.length > 1" size="sm" variant="ghost" @click="toggleAll">{{ $t(allOpen ? 'admin.content.page.closeAll' : 'admin.content.page.openAll') }}</AppButton>
        </div>

        <section v-for="p in shown" :id="p.id" :key="`${slug}-${p.id}`" class="card pce__part" :inert="saving" :aria-labelledby="`${p.id}-h`">
          <h2 :id="`${p.id}-h`" class="pce__h">
            <button type="button" class="kbd-focus" :aria-expanded="isOpen(p.id)" @click="toggle(p.id)">
              <span class="min-w-0 flex-1">{{ p.title }}</span><span class="num text-sm font-normal text-muted">{{ p.items.length }}</span>
              <svg :class="isOpen(p.id) && 'rotate-180'" class="h-4 w-4 shrink-0 text-muted transition" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
            </button>
          </h2>
          <div v-if="isOpen(p.id)" class="pce__in">
            <p v-if="p.heading === '@common' || p.heading === '@seo' || p.heading === '@names'" class="pt-3 text-sm leading-7 text-muted">{{ $t(`admin.content.page.${p.heading.slice(1)}Note`) }}</p>
            <div class="pce__cols" aria-hidden="true"><span>{{ $t('admin.content.sections.ar') }}</span><span>{{ $t('admin.content.sections.en') }}</span></div>
            <div class="divide-y divide-border">
              <template v-for="x in p.items" :key="x.type === 'text' ? x.key : `#${x.def.key}`">
                <PageSectionField v-if="x.type === 'section'" v-model="form.values.sections[x.def.key]" :def="x.def" :original="originals[x.def.key]" :errors="form.errors.value" @clear="form.clearErrors([$event])" />
                <PageTextField v-else v-model="rows[x.key]" :removable="removable(rows[x.key])" :elsewhere="elsewhere(x.key)" />
              </template>
            </div>
          </div>
        </section>
        <EmptyState v-if="q.trim() && !shown.length" compact :title="$t('admin.content.page.none')" :text="$t('admin.content.page.noneText')" />

        <FormAlert :message="form.formError.value" />
        <div class="pce__save">
          <p class="text-sm" :class="dirty ? 'font-medium text-warning' : 'text-muted'" role="status">{{ $t(dirty ? 'admin.content.page.unsaved' : 'admin.content.page.allSaved') }}</p>
          <AppButton :loading="saving" :disabled="!dirty || !!photos?.uploading" @click="save">{{ $t('admin.content.page.save') }}</AppButton>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.pce__top { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 14px 24px; }
.pce__name { font: 700 1.375rem/1.5 var(--fd); color: var(--fg); }
.pce__tools { display: grid; gap: 14px; margin-top: 18px; }
.pce__also { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
.pce__also a { display: inline-flex; min-height: 44px; align-items: center; gap: 9px; border: 1px solid var(--border); border-radius: 999px; padding: 6px 16px; font-size: 0.875rem; font-weight: 600; color: var(--fg); transition: border-color 0.15s, background-color 0.15s; }
.pce__also a:hover { border-color: var(--accent-text); background: rgba(var(--accent-rgb), 0.08); }
.pce__also svg { width: 18px; height: 18px; flex: none; color: var(--accent-text); }
.pce__body { margin-top: 20px; }
.pce__index { display: none; }
.pce__part { scroll-margin-top: 90px; transition: opacity 0.15s; }
/* while a save is on its way the fields are read again: what is typed in that second would be lost, so they wait */
.pce__part[inert] { opacity: 0.6; }
.pce__h { font: 700 1.0625rem/1.6 var(--fd); color: var(--fg); padding: 16px 20px 0; }
.pce__h:has(button) { padding: 0; }
.pce__h button { display: flex; width: 100%; min-height: 56px; align-items: center; gap: 14px; border-radius: inherit; padding: 12px 20px; text-align: start; }
.pce__in { padding: 0 20px 18px; }
.pce__cols { display: none; }
.pce__save { position: sticky; bottom: 14px; z-index: 10; display: flex; align-items: center; justify-content: space-between; gap: 12px; border: 1px solid var(--border); border-radius: 999px; background: var(--surface, var(--bg1)); padding: 8px 8px 8px 8px; padding-inline-start: 20px; box-shadow: 0 10px 28px rgba(20, 28, 64, 0.14); }
@media (min-width: 768px) { .pce__tools { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
@media (min-width: 1024px) { .pce__cols { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 16px; padding-top: 12px; font-size: 0.8125rem; color: var(--t3); } }
@media (min-width: 1360px) {
  .pce__body:has(.pce__index) { display: grid; grid-template-columns: 210px minmax(0, 1fr); gap: 28px; align-items: start; }
  .pce__index { display: block; position: sticky; top: 88px; max-height: calc(100vh - 120px); overflow-y: auto; }
  .pce__index ul { margin-top: 6px; margin-inline-start: -12px; }
  .pce__index button { display: block; width: 100%; border-radius: 10px; padding: 7px 12px; text-align: start; font-size: 0.875rem; line-height: 1.7; color: var(--t2); }
  .pce__index button:hover { background: rgba(var(--accent-rgb), 0.1); color: var(--fg); }
}
</style>
