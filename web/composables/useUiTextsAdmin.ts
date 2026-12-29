import type { ContentItem } from '~/types/api'
import { fromMessage, uiTextOff, uiTextRemovable, type UiTextEntry } from '~/utils/uiTexts'

type Lang = 'ar' | 'en'
type Messages = Record<string, unknown>
export interface EditableText { ar: string; en: string }

/** Leaves of a locale file; lists printed as a whole are left out (they are edited as lists on their page). */
const flatten = (o: Messages, prefix = '', out: Record<string, string> = {}) => {
  for (const [k, v] of Object.entries(o)) {
    if (typeof v === 'string') out[prefix + k] = v
    else if (v && typeof v === 'object' && !Array.isArray(v)) flatten(v as Messages, `${prefix}${k}.`, out)
  }
  return out
}

/**
 * The platform's texts as the admin edits them: the originals of both languages, straight from the locale files and
 * the readiness tests (utils/assessments.ts), with the names of statuses and types that come from the API
 * (`names.deal_status.open`), and what the council wrote over them (the `ui-texts` page, meta.texts).
 * Used by «نصوص المنصة» (all of them) and by the page editor (those of one page).
 */
export function useUiTextsAdmin() {
  const api = useApi()
  const { t } = useI18n()
  const { $uiTexts } = useNuxtApp()
  const messages: Record<Lang, Messages> = { ar: {}, en: {} }
  const originals: Record<Lang, Record<string, string>> = { ar: {}, en: {} }
  const saved = ref(new Map<string, UiTextEntry>())
  const page = ref<ContentItem | null>(null)

  const loadSaved = async () => {
    const list = (await api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug: 'ui-texts' })).data
    page.value = list.find((p) => p.slug === 'ui-texts') ?? null
    saved.value = new Map(((page.value?.meta?.texts ?? []) as UiTextEntry[]).map((e) => [e.key, e]))
  }
  const load = async () => {
    const [ar, en, names] = await Promise.all([
      import('~/locales/ar.json?raw'), import('~/locales/en.json?raw'),
      api.get<{ data: Record<string, Record<string, EditableText>> }>('/admin/content/names').then((r) => r.data),
      loadSaved(),
    ])
    Object.assign(messages, { ar: JSON.parse(ar.default) as Messages, en: JSON.parse(en.default) as Messages })
    Object.assign(originals, { ar: flatten(messages.ar), en: flatten(messages.en) })
    for (const { key, value } of assessmentTexts()) { originals.ar[key] = value.ar; originals.en[key] = value.en }
    for (const [group, values] of Object.entries(names)) for (const [value, name] of Object.entries(values)) { originals.ar[`names.${group}.${value}`] = name.ar; originals.en[`names.${group}.${value}`] = name.en }
  }

  const original = (key: string): EditableText => ({ ar: fromMessage(originals.ar[key] ?? ''), en: fromMessage(originals.en[key] ?? '') })
  /** What a visitor reads now: the council's text, or the original; nothing where the council emptied it. */
  const current = (key: string): EditableText => {
    const was = original(key)
    const own = saved.value.get(key)
    return { ar: uiTextOff(own, 'ar') ? '' : own?.ar?.trim() || was.ar, en: uiTextOff(own, 'en') ? '' : own?.en?.trim() || was.en }
  }
  /** A text whose wording follows a number: its forms are kept apart by `|`. */
  const isPlural = (key: string) => !!originals.ar[key]?.includes('|') && !!originals.en[key]?.includes('|')
  /** The part of a locale file at `path` (a list, a group). */
  const node = (lang: Lang, path: string): unknown => path.split('.').reduce<unknown>((o, k) => (o && typeof o === 'object' ? (o as Messages)[k] : undefined), messages[lang])

  /**
   * Stores the changed texts beside those already kept, whoever saved them; an entry with neither language goes back to
   * the original. `off` names the languages in which the text was emptied and shows nothing.
   */
  const save = async (changed: UiTextEntry[]) => {
    await loadSaved()
    const all = new Map(saved.value)
    for (const e of changed) {
      const off = uiTextRemovable(e.key) ? (['ar', 'en'] as const).filter((l) => e.off?.includes(l)) : []
      const own = { ar: off.includes('ar') ? null : e.ar || null, en: off.includes('en') ? null : e.en || null }
      if (own.ar || own.en || off.length) all.set(e.key, { key: e.key, ...own, ...(isPlural(e.key) ? { plural: true } : {}), ...(off.length ? { off } : {}) })
      else all.delete(e.key)
    }
    const texts = [...all.values()]
    if (texts.length > UI_TEXT_LIMITS.entries) throw new Error(t('admin.content.texts.tooMany', { n: UI_TEXT_LIMITS.entries }))
    if (page.value) await api.patch(`/admin/content/pages/${page.value.id}`, { meta: { texts } })
    else await api.post('/admin/content/pages', { slug: 'ui-texts', title_ar: t('admin.content.texts.title'), title_en: 'Platform texts', is_published: true, meta: { texts } })
    saved.value = all
    await $uiTexts.refresh()
  }
  return { load, save, saved, originals, original, current, isPlural, node }
}
