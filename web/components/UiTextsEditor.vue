<script setup lang="ts">
/**
 * Admin → content → «النصوص»: replace any text of the platform in Arabic and/or English — headings, buttons, messages,
 * the footer, quiz questions, glossary terms… The originals come from the locale files (loaded raw, on this tab only)
 * and from the readiness-test question banks (utils/assessments.ts);
 * the overrides are saved on the `ui-texts` page as meta.texts and applied by plugins/ui-texts.ts. Search by text or
 * key, filter by area, show only edited texts; an empty field keeps the original. A text can also be taken off the site
 * in one language or both («لا يظهر في الموقع»): the page editor does the same when a field is left empty there.
 */
import { UI_TEXT_AREAS, UI_TEXT_LIMITS, figuresOf, foldText, lostIn, uiTextArea, uiTextOff, uiTextRemovable, type UiTextArea, type UiTextEntry } from '~/utils/uiTexts'
import { toastApiError, toastError, toastSuccess } from '~/utils/notify'

type Row = { key: string; area: UiTextArea; ar: string; en: string; plural: boolean; removable: boolean; newAr: string; newEn: string; savedAr: string; savedEn: string; offAr: boolean; offEn: boolean; savedOffAr: boolean; savedOffEn: boolean }

const { t } = useI18n()
const store = useUiTextsAdmin()

const PER_PAGE = 25
const rows = ref<Row[]>([])
const loading = ref(true)
const saving = ref(false)
const q = ref('')
const area = ref<UiTextArea | 'all'>('all')
const onlyEdited = ref(false)
const current = ref(1)

const load = async () => {
  loading.value = true
  try {
    await store.load()
    rows.value = Object.keys(store.originals.ar).map((key) => {
      const s = store.saved.value.get(key)
      const { ar, en } = store.original(key)
      const off = { ar: uiTextOff(s, 'ar'), en: uiTextOff(s, 'en') }
      return { key, area: uiTextArea(key), ar, en, plural: store.isPlural(key), removable: uiTextRemovable(key) && !store.isPlural(key), newAr: s?.ar ?? '', newEn: s?.en ?? '', savedAr: s?.ar ?? '', savedEn: s?.en ?? '', offAr: off.ar, offEn: off.en, savedOffAr: off.ar, savedOffEn: off.en }
    })
  } catch (e) { toastApiError(e) } finally { loading.value = false }
}
onMounted(load)

// ---------------------------------------------------------------- filtering
const isEdited = (r: Row) => !!(r.newAr.trim() || r.newEn.trim() || r.offAr || r.offEn)
const changed = (r: Row) => r.newAr !== r.savedAr || r.newEn !== r.savedEn || r.offAr !== r.savedOffAr || r.offEn !== r.savedOffEn
const filtered = computed(() => {
  const needle = foldText(q.value.trim())
  return rows.value.filter((r) => {
    if (area.value !== 'all' && r.area !== area.value) return false
    if (onlyEdited.value && !isEdited(r)) return false
    return !needle || foldText(`${r.key} ${r.ar} ${r.en} ${r.newAr} ${r.newEn}`).includes(needle)
  })
})
watch([q, area, onlyEdited], () => { current.value = 1 })
const lastPage = computed(() => Math.max(1, Math.ceil(filtered.value.length / PER_PAGE)))
const shown = computed(() => filtered.value.slice((current.value - 1) * PER_PAGE, current.value * PER_PAGE))
const editedCount = computed(() => rows.value.filter(isEdited).length)
const dirty = computed(() => rows.value.some(changed))
const areas = computed(() => (['all', ...Object.keys(UI_TEXT_AREAS), 'general'] as const).map((a) => ({ value: a, label: t(`admin.content.texts.areas.${a}`) })))

const rowWarning = (r: Row) => {
  const names = [...new Set([...lostIn(r.ar, r.newAr), ...lostIn(r.en, r.newEn)])]
  // the names go in after the translation: a figure token inside them must stay as written, not be filled in (plugins/setting-tokens.ts)
  return names.length ? t('admin.content.texts.placeholderWarn', { names: '%names%' }).replace('%names%', names.join('، ')) : ''
}
const resetRow = (r: Row) => { r.newAr = ''; r.newEn = ''; r.offAr = false; r.offEn = false }

// ---------------------------------------------------------------- save
const save = async () => {
  const entries: UiTextEntry[] = rows.value.filter(changed).map((r) => ({ key: r.key, ar: r.newAr.trim() || null, en: r.newEn.trim() || null, off: [...(r.offAr ? ['ar' as const] : []), ...(r.offEn ? ['en' as const] : [])] }))
  if (rows.value.some((r) => r.newAr.length > UI_TEXT_LIMITS.value || r.newEn.length > UI_TEXT_LIMITS.value)) return toastError(t('admin.content.texts.tooLong', { n: UI_TEXT_LIMITS.value }))
  saving.value = true
  try {
    await store.save(entries)
    for (const r of rows.value) { r.savedAr = r.newAr; r.savedEn = r.newEn; r.savedOffAr = r.offAr; r.savedOffEn = r.offEn }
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
              <textarea v-model="r.newAr" rows="2" class="input mt-2 resize-y" :disabled="r.offAr" :aria-label="`${$t('admin.content.texts.newAr')}: ${r.key}`" :placeholder="$t('admin.content.texts.newAr')" />
              <label v-if="r.removable && r.ar" class="mt-2 flex min-h-11 items-center gap-2 text-sm text-ink"><input v-model="r.offAr" type="checkbox" class="h-4 w-4 rounded accent-accent">{{ $t('admin.content.texts.off') }}</label>
            </div>
            <div class="min-w-0" dir="ltr">
              <p class="text-xs text-muted text-start">{{ $t('admin.content.texts.originalEn') }}</p>
              <p class="mt-1 text-sm text-ink whitespace-pre-line text-start">{{ r.en || '—' }}</p>
              <textarea v-model="r.newEn" rows="2" class="input mt-2 resize-y text-start" :disabled="r.offEn" :aria-label="`${$t('admin.content.texts.newEn')}: ${r.key}`" :placeholder="$t('admin.content.texts.newEn')" />
              <label v-if="r.removable && r.en" class="mt-2 flex min-h-11 items-center gap-2 text-sm text-ink"><input v-model="r.offEn" type="checkbox" class="h-4 w-4 rounded accent-accent">{{ $t('admin.content.texts.off') }}</label>
            </div>
          </div>
          <p v-if="r.plural" class="help">{{ $t('admin.content.texts.pluralNote') }}</p>
          <p v-if="figuresOf(r.ar).length || figuresOf(r.en).length" class="mt-2 text-xs text-muted">{{ $t('admin.content.texts.tokenNote') }}</p>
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
