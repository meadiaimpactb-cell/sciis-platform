<script setup lang="ts">
/**
 * Admin → content → «النصوص»: replace any text of the platform in Arabic and/or English — headings, buttons, messages,
 * the footer, quiz questions, glossary terms… The originals come from the locale files (loaded raw, on this tab only)
 * and from the readiness-test question banks (utils/assessments.ts);
 * the overrides are saved on the `ui-texts` page as meta.texts and applied by plugins/ui-texts.ts. Search by text or
 * key, filter by area, show only edited texts; an empty field keeps the original.
 */
import type { ContentItem } from '~/types/api'
import { UI_TEXT_AREAS, UI_TEXT_LIMITS, placeholdersOf, uiTextArea, type UiTextArea, type UiTextEntry } from '~/utils/uiTexts'
import { toastApiError, toastError, toastSuccess } from '~/utils/notify'

type Row = { key: string; area: UiTextArea; ar: string; en: string; plural: boolean; newAr: string; newEn: string; savedAr: string; savedEn: string }

const { t } = useI18n()
const api = useApi()
const { $uiTexts } = useNuxtApp()

const PER_PAGE = 25
const rows = ref<Row[]>([])
const page = ref<ContentItem | null>(null)
const loading = ref(true)
const saving = ref(false)
const q = ref('')
const area = ref<UiTextArea | 'all'>('all')
const onlyEdited = ref(false)
const current = ref(1)

/** Leaves of a locale file (lists rendered as a whole are left out: they are edited in «محتوى الصفحات العامة»). */
const flatten = (o: Record<string, unknown>, prefix = '', out: Record<string, string> = {}) => {
  for (const [k, v] of Object.entries(o)) {
    if (typeof v === 'string') out[prefix + k] = v
    else if (v && typeof v === 'object' && !Array.isArray(v)) flatten(v as Record<string, unknown>, `${prefix}${k}.`, out)
  }
  return out
}

const load = async () => {
  loading.value = true
  try {
    const [ar, en, list] = await Promise.all([
      import('~/locales/ar.json?raw').then((m) => flatten(JSON.parse(m.default))),
      import('~/locales/en.json?raw').then((m) => flatten(JSON.parse(m.default))),
      api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug: 'ui-texts' }).then((r) => r.data),
    ])
    page.value = list.find((p) => p.slug === 'ui-texts') ?? null
    const saved = new Map(((page.value?.meta?.texts ?? []) as UiTextEntry[]).map((e) => [e.key, e]))
    // the readiness-test questions live in utils/assessments.ts, not in the locale files
    for (const { key, value } of assessmentTexts()) { ar[key] = value.ar; en[key] = value.en }
    rows.value = Object.keys(ar).map((key) => {
      const s = saved.get(key)
      const enText = en[key] ?? ''
      return {
        key, area: uiTextArea(key), ar: ar[key], en: enText, plural: ar[key].includes('|') && enText.includes('|'),
        newAr: s?.ar ?? '', newEn: s?.en ?? '', savedAr: s?.ar ?? '', savedEn: s?.en ?? '',
      }
    })
  } catch (e) { toastApiError(e) } finally { loading.value = false }
}
onMounted(load)

// ---------------------------------------------------------------- filtering
// Arabic search ignores diacritics and the hamza / taa-marbuta / alif-maqsura spelling variants.
const fold = (s: string) => s.toLowerCase().replace(/[ً-ْـ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
const isEdited = (r: Row) => !!(r.newAr.trim() || r.newEn.trim())
const filtered = computed(() => {
  const needle = fold(q.value.trim())
  return rows.value.filter((r) => {
    if (area.value !== 'all' && r.area !== area.value) return false
    if (onlyEdited.value && !isEdited(r)) return false
    return !needle || fold(`${r.key} ${r.ar} ${r.en} ${r.newAr} ${r.newEn}`).includes(needle)
  })
})
watch([q, area, onlyEdited], () => { current.value = 1 })
const lastPage = computed(() => Math.max(1, Math.ceil(filtered.value.length / PER_PAGE)))
const shown = computed(() => filtered.value.slice((current.value - 1) * PER_PAGE, current.value * PER_PAGE))
const editedCount = computed(() => rows.value.filter(isEdited).length)
const dirty = computed(() => rows.value.some((r) => r.newAr !== r.savedAr || r.newEn !== r.savedEn))
const areas = computed(() => (['all', ...Object.keys(UI_TEXT_AREAS), 'general'] as const).map((a) => ({ value: a, label: t(`admin.content.texts.areas.${a}`) })))

/** Placeholders of the original that the new text dropped (the value would then not show). */
const missing = (original: string, value: string) => (value.trim() ? placeholdersOf(original).filter((p) => !value.includes(`{${p}}`)) : [])
/** Figures from the settings (`[[days:sla_review]]`, utils/settingTokens.ts) the new text dropped: it would stop following the setting. */
const tokensOf = (text: string) => text.match(/\[\[[a-z_]+:[a-z_]+\]\]/g) ?? []
const lostTokens = (original: string, value: string) => (value.trim() ? tokensOf(original).filter((token) => !value.includes(token)) : [])
const rowWarning = (r: Row) => {
  const names = [...new Set([...missing(r.ar, r.newAr), ...missing(r.en, r.newEn)].map((n) => `{${n}}`).concat(lostTokens(r.ar, r.newAr), lostTokens(r.en, r.newEn)))]
  // the names go in after the translation: a figure token inside them must stay as written, not be filled in (plugins/setting-tokens.ts)
  return names.length ? t('admin.content.texts.placeholderWarn', { names: '%names%' }).replace('%names%', names.join('، ')) : ''
}
const resetRow = (r: Row) => { r.newAr = ''; r.newEn = '' }

// ---------------------------------------------------------------- save
const save = async () => {
  const entries: UiTextEntry[] = rows.value.filter(isEdited).map((r) => ({
    key: r.key, ar: r.newAr.trim() || null, en: r.newEn.trim() || null, ...(r.plural ? { plural: true } : {}),
  }))
  if (entries.length > UI_TEXT_LIMITS.entries) return toastError(t('admin.content.texts.tooMany', { n: UI_TEXT_LIMITS.entries }))
  if (rows.value.some((r) => r.newAr.length > UI_TEXT_LIMITS.value || r.newEn.length > UI_TEXT_LIMITS.value)) return toastError(t('admin.content.texts.tooLong', { n: UI_TEXT_LIMITS.value }))
  saving.value = true
  try {
    const meta = { ...(page.value?.meta ?? {}), texts: entries }
    if (page.value) await api.patch(`/admin/content/pages/${page.value.id}`, { meta })
    else await api.post('/admin/content/pages', { slug: 'ui-texts', title_ar: t('admin.content.texts.title'), title_en: 'Platform texts', is_published: true, meta })
    for (const r of rows.value) { r.savedAr = r.newAr; r.savedEn = r.newEn }
    const list = (await api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug: 'ui-texts' })).data
    page.value = list.find((p) => p.slug === 'ui-texts') ?? page.value
    await $uiTexts.refresh()
    toastSuccess(t('notify.updated', { item: t('notify.entities.uiTexts') }))
  } catch (e) { toastApiError(e) } finally { saving.value = false }
}
onBeforeRouteLeave(() => (dirty.value ? window.confirm(t('admin.content.texts.leave')) : true))
</script>

<template>
  <SectionCard :title="$t('admin.content.texts.title')" :sub="$t('admin.content.texts.sub')">
    <div v-if="loading" class="text-muted">{{ $t('common.loading') }}</div>
    <template v-else>
      <div class="flex flex-wrap items-end gap-3">
        <label class="min-w-[14rem] flex-[2]"><span class="label">{{ $t('admin.content.texts.search') }}</span><input v-model="q" type="search" class="input" :placeholder="$t('admin.content.texts.searchPlaceholder')"></label>
        <label class="min-w-[12rem] flex-1"><span class="label">{{ $t('admin.content.texts.area') }}</span>
          <select v-model="area" class="input"><option v-for="a in areas" :key="a.value" :value="a.value">{{ a.label }}</option></select>
        </label>
        <label class="flex items-center gap-2 pb-3 text-sm text-ink"><input v-model="onlyEdited" type="checkbox" class="h-4 w-4 rounded accent-accent">{{ $t('admin.content.texts.onlyEdited') }}</label>
      </div>
      <p class="mt-3 text-sm text-muted num" aria-live="polite">{{ $t('admin.content.texts.count', { n: filtered.length }) }}<i class="sep" aria-hidden="true" />{{ $t('admin.content.texts.editedCount', { n: editedCount }) }}</p>

      <ul v-if="shown.length" class="mt-4 space-y-3">
        <li v-for="r in shown" :key="r.key" class="rounded-xl border p-4" :class="isEdited(r) ? 'border-accent/50 bg-accent/[0.06]' : 'border-border bg-ink/[0.02]'">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <code class="ltr text-xs text-muted break-all">{{ r.key }}</code>
            <div class="flex items-center gap-2">
              <span v-if="isEdited(r)" class="rounded-full bg-accent/15 px-2.5 py-0.5 text-xs font-medium text-accent-text">{{ $t('admin.content.texts.edited') }}</span>
              <AppButton v-if="isEdited(r)" size="sm" variant="ghost" @click="resetRow(r)">{{ $t('admin.content.texts.reset') }}</AppButton>
            </div>
          </div>
          <div class="mt-3 grid gap-3 lg:grid-cols-2">
            <div class="min-w-0" dir="rtl">
              <p class="text-xs text-muted">{{ $t('admin.content.texts.originalAr') }}</p>
              <p class="mt-1 text-sm text-ink whitespace-pre-line">{{ r.ar }}</p>
              <textarea v-model="r.newAr" rows="2" class="input mt-2 resize-y" :aria-label="`${$t('admin.content.texts.newAr')}: ${r.key}`" :placeholder="$t('admin.content.texts.newAr')" />
            </div>
            <div class="min-w-0" dir="ltr">
              <p class="text-xs text-muted text-start">{{ $t('admin.content.texts.originalEn') }}</p>
              <p class="mt-1 text-sm text-ink whitespace-pre-line text-start">{{ r.en || '—' }}</p>
              <textarea v-model="r.newEn" rows="2" class="input mt-2 resize-y text-start" :aria-label="`${$t('admin.content.texts.newEn')}: ${r.key}`" :placeholder="$t('admin.content.texts.newEn')" />
            </div>
          </div>
          <p v-if="r.plural" class="help">{{ $t('admin.content.texts.pluralNote') }}</p>
          <p v-if="tokensOf(r.ar).length || tokensOf(r.en).length" class="mt-2 text-xs text-muted">{{ $t('admin.content.texts.tokenNote') }}</p>
          <p v-if="rowWarning(r)" class="mt-2 text-xs text-warning" role="status">{{ rowWarning(r) }}</p>
        </li>
      </ul>
      <EmptyState v-else compact class="mt-4" :title="$t('admin.content.texts.empty')" />
      <Pagination v-if="lastPage > 1" class="mt-5" :page="current" :last-page="lastPage" :total="filtered.length" @update:page="current = $event" />

      <div class="sticky bottom-0 mt-5 -mx-1 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-surface/95 px-4 py-3 backdrop-blur">
        <p class="text-sm" :class="dirty ? 'text-warning font-medium' : 'text-muted'">{{ dirty ? $t('admin.content.texts.unsaved') : $t('admin.content.texts.hint') }}</p>
        <AppButton :loading="saving" :disabled="!dirty" @click="save">{{ $t('common.save') }}</AppButton>
      </div>
    </template>
  </SectionCard>
</template>
