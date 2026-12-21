<script setup lang="ts">
/**
 * Profile editor: one section per tab of the public profile, each saved on its own as the owner types (autosave), a
 * visibility choice for every restricted block, a live preview as a visitor or a member, and «إرسال للمراجعة».
 * Numbers changed after publication go back to the council before they carry «متحقق منه» again.
 * With `base` it is the council's own correction form (/admin/listings/<id>): sections only, no owner actions.
 */
import type { VisibilityLevel, WsEditor, WsListing } from '~/types/directory'
import { parseApiError } from '~/utils/apiError'
import { confirmDialog, toastApiError, toastSuccess } from '~/utils/notify'
import { WS_FORM, cleanSection, shownState, factSheetFields, getPath, sectionFields, setPath } from '~/utils/wsFields'

const props = defineProps<{ listing: WsListing, base?: string }>()
const emit = defineEmits<{ saved: [] }>()
const { t } = useI18n()
const api = useApi()
const route = useRoute()
const router = useRouter()
const { date, dateTime } = useFormat()
const company = useCompany()
const path = (sub = '') => (props.base ? `${props.base}${sub}` : company.path(sub))
const patch: typeof company.patch = (row) => { if (props.base) emit('saved'); else company.patch(row) }
const { data: options } = useDirectoryOptions()
const tax = useTaxonomyStore()

const editor = ref<WsEditor | null>(null)
const doc = reactive<Record<string, Record<string, unknown>>>({})
const failed = ref(false)
const load = async () => {
  failed.value = false
  try {
    const r = await api.get<{ data: WsEditor }>(path())
    editor.value = r.data
    for (const s of r.data.sections) doc[s.key] = JSON.parse(JSON.stringify(r.data.document[s.key] ?? {}))
  } catch { failed.value = true }
}
onMounted(() => { void tax.load(); void load() })
watch(() => props.listing.id, load)

const sections = computed(() => editor.value?.sections ?? [])
const current = computed(() => {
  const q = typeof route.query.section === 'string' ? route.query.section : ''
  return sections.value.some((s) => s.key === q) ? q : sections.value[0]?.key ?? 'basics'
})
const section = computed(() => sections.value.find((s) => s.key === current.value))
const go = async (key: string) => {
  await flush(current.value)
  await router.replace({ query: { ...route.query, section: key === sections.value[0]?.key ? undefined : key } })
  if (import.meta.client) document.getElementById('ws-editor')?.scrollIntoView({ block: 'start', behavior: 'smooth' })
}
const fields = computed(() => (current.value === 'fact_sheet' ? factSheetFields(editor.value?.fact_sheet_fields ?? []) : sectionFields(props.listing.type, current.value)))
const tabs = computed(() => sections.value.map((s) => ({ key: s.key, label: s.label, count: s.missing || undefined })))

// ---------------------------------------------------------------- autosave
const errors = reactive<Record<string, Record<string, string>>>({})
const dirty = new Set<string>()
const timers: Record<string, ReturnType<typeof setTimeout>> = {}
const status = ref<'idle' | 'saving' | 'saved' | 'error'>('idle')
const savedAt = ref<string | null>(null)
const applyMeta = (r: WsEditor) => {
  if (!editor.value) return
  editor.value = { ...r, document: editor.value.document }
  patch({ id: r.id, name: r.name, logo_url: r.logo_url, completeness: r.completeness, review_state: r.review_state, status: r.status, status_label: r.status_label, is_stale: r.is_stale, is_raising: r.is_raising })
}
const save = async (key: string) => {
  if (!dirty.has(key)) return
  dirty.delete(key)
  status.value = 'saving'
  try {
    const r = await api.put<{ data: WsEditor }>(path(`/sections/${key}`), cleanSection(doc[key] ?? {}))
    applyMeta(r.data)
    errors[key] = {}
    status.value = 'saved'
    savedAt.value = new Date().toISOString()
  } catch (e) {
    const parsed = parseApiError(e)
    status.value = 'error'
    if (Object.keys(parsed.errors).length) errors[key] = parsed.errors
    else { dirty.add(key); void toastApiError(e) }
  }
}
const flush = async (key: string) => { clearTimeout(timers[key]); await save(key) }
const touch = (key: string) => {
  dirty.add(key)
  status.value = 'idle'
  clearTimeout(timers[key])
  timers[key] = setTimeout(() => void save(key), 900)
}
onBeforeUnmount(() => { for (const k of [...dirty]) void flush(k) })
onBeforeRouteLeave(async () => { for (const k of [...dirty]) await flush(k) })

const factChoices = computed(() => Object.fromEntries((editor.value?.fact_sheet_fields ?? []).map((f) => [f.key, f.choices ?? []])))
const canEdit = computed(() => !!editor.value?.can.edit)
const upload = async (file: File): Promise<string | null> => {
  const fd = new FormData()
  fd.append('image', file)
  try { return (await api.post<{ data: { path: string } }>(path('/images'), fd)).data.path } catch (e) { void toastApiError(e); return null }
}
provide(WS_FORM, {
  get: (p) => getPath(doc[current.value], p),
  set: (p, v) => { doc[current.value] ??= {}; setPath(doc[current.value]!, p, v); touch(current.value) },
  error: (p) => errors[current.value]?.[p],
  options,
  facts: factChoices,
  filesBase: computed(() => editor.value?.files_base ?? ''),
  upload,
  disabled: computed(() => !canEdit.value),
})

// ---------------------------------------------------------------- visibility
const visBusy = ref<string | null>(null)
const visRows = computed(() => (editor.value?.visibility ?? []).filter((v) => v.section === current.value))
const setLevel = async (key: string, level: VisibilityLevel) => {
  visBusy.value = key
  try {
    applyMeta((await api.put<{ data: WsEditor }>(path('/visibility'), { levels: { [key]: level } })).data)
    toastSuccess(t('ws.vis.saved'))
  } catch (e) { void toastApiError(e) } finally { visBusy.value = null }
}

// ---------------------------------------------------------------- review, round, preview
const preview = ref<'visitor' | 'affiliate' | 'partner' | null>(null)
const submitOpen = ref(false)
const consent = ref(false)
const busy = ref<string | null>(null)
const submit = async () => {
  if (!consent.value) return
  busy.value = 'submit'
  for (const k of [...dirty]) await flush(k)
  try {
    const r = await api.post<{ data: WsEditor, message?: string }>(path('/submit'), { consent: true })
    applyMeta(r.data)
    submitOpen.value = false
    toastSuccess(r.message ?? t('ws.submit.done'))
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const closeRound = async () => {
  if (!(await confirmDialog(t('ws.round.title'), t(`ws.round.text.${props.listing.type}`), t('ws.round.yes'), 'warning'))) return
  busy.value = 'round'
  try {
    const r = await api.post<{ data: WsEditor, message?: string }>(path('/close-round'))
    applyMeta(r.data)
    await load()
    toastSuccess(r.message ?? t('ws.round.done'))
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const confirmData = async () => {
  busy.value = 'confirm'
  try {
    applyMeta((await api.post<{ data: WsEditor }>(path('/confirm-data'))).data)
    toastSuccess(t('ws.confirmData.done'))
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const STATE_TONE = { none: 'off', draft: 'off', in_review: 'wait', changes_requested: 'bad', published: 'ok' } as const
const why = computed(() => {
  const e = editor.value
  if (!e || e.can.submit) return null
  if (e.review_state === 'in_review') return t('ws.submit.whyReview')
  if (e.completeness.missing.length) return t('ws.submit.whyMissing', { n: e.completeness.missing.length })
  if (!e.is_eligible) return t('ws.submit.whyEligible')
  return t('ws.submit.whyNoChange')
})
</script>

<template>
  <div v-if="failed"><EmptyState icon="alert" :title="$t('directory.error.title')" :text="$t('directory.error.text')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState></div>
  <div v-else-if="!editor" class="space-y-4" aria-busy="true"><span class="skeleton block h-12 rounded-full" /><span class="skeleton block h-96 rounded-3xl" /></div>
  <div v-else class="grid gap-6" :class="!base && 'xl:grid-cols-[minmax(0,1fr)_320px] xl:items-start'">
    <div id="ws-editor" class="min-w-0 scroll-mt-24 space-y-5">
      <Tabs :tabs="tabs" :model-value="current" variant="pills" wrap @update:model-value="go" />
      <InlineAlert v-if="base" tone="info">{{ $t('ladm.edit.note') }}</InlineAlert>
      <InlineAlert v-if="!base && editor.review_state === 'changes_requested' && editor.review_note" tone="warning" :title="$t('ws.state.changes_requested')">{{ editor.review_note }}</InlineAlert>
      <InlineAlert v-if="!canEdit" tone="info">{{ $t('ws.readOnly') }}</InlineAlert>
      <section class="card space-y-6 p-5 sm:p-7" :aria-labelledby="`sec-${current}`">
        <header class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 :id="`sec-${current}`" class="font-display text-2xl font-bold text-ink">{{ section?.label }}</h2>
            <p class="mt-1 text-sm text-muted">{{ $t(`ws.lead.${current}`) }}</p>
          </div>
          <span class="flex flex-wrap gap-2">
            <StateChip v-if="section?.verified_on" tone="ok" icon="check">{{ $t('ws.verifiedOn', { d: date(section.verified_on) }) }}</StateChip>
            <StateChip v-if="section?.changed" tone="wait" icon="clock">{{ $t('ws.changed') }}</StateChip>
          </span>
        </header>
        <InlineAlert v-if="section?.verifiable && !base" tone="info">{{ $t('ws.verifyNote') }}</InlineAlert>
        <WsVisibility v-if="!base" :rows="visRows" :busy="visBusy" :disabled="!canEdit" @change="setLevel" />
        <div class="grid gap-5 sm:grid-cols-2">
          <WsField v-for="f in fields" :key="`${current}-${f.key}`" :class="!f.half && 'sm:col-span-2'" :field="f" :path="f.key" />
        </div>
        <InlineAlert v-if="current === 'fact_sheet' && !editor.fact_sheet_fields.length" tone="warning">{{ $t('ws.factsNeedCategory') }}</InlineAlert>
        <div v-if="current === 'ask' && editor.can.close_round && !base" class="rounded-2xl border border-border p-4">
          <p class="font-semibold text-ink">{{ $t(`ws.round.head.${listing.type}`) }}</p>
          <p class="text-sm text-muted">{{ $t(`ws.round.lead.${listing.type}`) }}</p>
          <AppButton class="mt-3" size="sm" variant="outline" :loading="busy === 'round'" @click="closeRound">{{ $t(`ws.round.cta.${listing.type}`) }}</AppButton>
        </div>
        <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4 text-sm">
          <span class="text-muted" aria-live="polite">
            <template v-if="status === 'saving'">{{ $t('ws.saving') }}</template>
            <template v-else-if="status === 'error'"><span class="text-danger">{{ $t('ws.saveError') }}</span></template>
            <template v-else-if="savedAt">{{ $t('ws.savedAt', { v: dateTime(savedAt) }) }}</template>
            <template v-else>{{ $t('ws.autosave') }}</template>
          </span>
          <span class="flex gap-2">
            <AppButton v-if="sections.findIndex((s) => s.key === current) > 0" size="sm" variant="ghost" @click="go(sections[sections.findIndex((s) => s.key === current) - 1]!.key)">{{ $t('common.back') }}</AppButton>
            <AppButton v-if="sections.findIndex((s) => s.key === current) < sections.length - 1" size="sm" variant="secondary" @click="go(sections[sections.findIndex((s) => s.key === current) + 1]!.key)">{{ $t('ws.nextSection') }}</AppButton>
          </span>
        </footer>
      </section>
    </div>

    <aside v-if="!base" class="space-y-5 xl:sticky xl:top-24">
      <div class="card p-5">
        <div class="flex items-center gap-4">
          <CompletionRing :percent="editor.completeness.percent" :size="84" />
          <div class="min-w-0">
            <StateChip :tone="STATE_TONE[shownState(editor)]">{{ $t(`ws.state.${shownState(editor)}`) }}</StateChip>
            <p v-if="editor.submitted_at && editor.review_state === 'in_review'" class="mt-1 text-xs text-muted">{{ $t('ws.submittedAt', { d: date(editor.submitted_at) }) }}</p>
            <NuxtLink v-if="editor.path" :to="$localePath(editor.path)" class="link mt-1 block text-sm" target="_blank">{{ $t('ws.openPublic') }}</NuxtLink>
          </div>
        </div>
        <div v-if="editor.completeness.missing.length" class="mt-4">
          <p class="text-sm font-semibold text-ink">{{ $t('ws.missingTitle') }}</p>
          <ul class="mt-2 space-y-1.5 text-sm">
            <li v-for="m in editor.completeness.missing" :key="m.key"><button type="button" class="link text-start" @click="go(m.section)">{{ m.label }}</button></li>
          </ul>
        </div>
        <AppButton class="mt-5" block :disabled="!editor.can.submit" @click="consent = false; submitOpen = true">{{ $t('ws.submit.cta') }}</AppButton>
        <p v-if="why" class="mt-2 text-xs text-muted">{{ why }}</p>
      </div>
      <div class="card p-5">
        <p class="font-semibold text-ink">{{ $t('ws.preview.title') }}</p>
        <p class="text-sm text-muted">{{ $t('ws.preview.lead') }}</p>
        <div class="mt-3 flex flex-wrap gap-2">
          <AppButton size="sm" variant="secondary" @click="preview = 'visitor'"><UiIcon name="eye" />{{ $t('ws.preview.visitor') }}</AppButton>
          <AppButton size="sm" variant="secondary" @click="preview = 'affiliate'"><UiIcon name="eye" />{{ $t('ws.preview.member') }}</AppButton>
        </div>
      </div>
      <div v-if="editor.can.confirm_data" class="card p-5" :class="editor.is_stale && 'border-warning'">
        <p class="font-semibold text-ink">{{ $t('ws.confirmData.title') }}</p>
        <p class="text-sm text-muted">{{ editor.is_stale ? $t('ws.confirmData.stale') : $t('ws.confirmData.lead', { d: editor.data_updated_at ? date(editor.data_updated_at) : '—' }) }}</p>
        <AppButton class="mt-3" size="sm" variant="outline" :loading="busy === 'confirm'" @click="confirmData">{{ $t('ws.confirmData.cta') }}</AppButton>
      </div>
      <Disclaimer variant="box" />
    </aside>

    <Modal :open="submitOpen" :title="$t('ws.submit.title')" @close="submitOpen = false">
      <p class="text-t2">{{ $t('ws.submit.lead') }}</p>
      <ul class="mt-4 space-y-2 text-sm text-t2"><li v-for="n in 3" :key="n" class="flex gap-2"><UiIcon name="check" class="mt-0.5 text-accent-text" />{{ $t(`ws.submit.points.${n}`) }}</li></ul>
      <FormField v-model="consent" class="mt-5" type="checkbox" name="consent" :label="$t('ws.submit.consent')" required />
      <div class="mt-6 flex flex-wrap justify-end gap-2"><AppButton variant="ghost" @click="submitOpen = false">{{ $t('common.cancel') }}</AppButton><AppButton :disabled="!consent" :loading="busy === 'submit'" @click="submit">{{ $t('ws.submit.send') }}</AppButton></div>
    </Modal>
    <WsPreview v-if="preview" v-model:as="preview" :type="listing.type" @close="preview = null" />
  </div>
</template>
