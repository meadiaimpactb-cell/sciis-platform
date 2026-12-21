<script setup lang="ts">
/** What a reviewer checks: every field of the changed sections, as published now and as sent by the owner. */
import type { AdminListingDetail } from '~/types/directory'
import { factSheetFields, sectionFields, type WsField } from '~/utils/wsFields'

const props = defineProps<{ item: AdminListingDetail }>()
const { t, locale } = useI18n()
const { date, number } = useFormat()
const { moneyText } = useMoney()
const { data: options } = useDirectoryOptions()
const tax = useTaxonomyStore()
onMounted(() => { void tax.load() })
type Bag = Record<string, unknown>
interface Row { key: string, label: string, before: string, after: string, image: boolean, changed: boolean }
const onlyChanged = ref(true)

const optionLabel = (f: WsField, v: string): string => {
  if (f.kind === 'term' || f.kind === 'terms') {
    const x = tax.list(f.group!).find((i) => i.key === v)
    return x ? (locale.value === 'ar' ? x.label_ar : x.label_en || x.label_ar) : v
  }
  if (f.options === 'categories') return options.value?.categories.find((c) => c.key === v)?.label ?? v
  if (f.options === 'member_groups') return t(`ws.groups.${v}`)
  if (f.options) return (options.value?.[f.options] as { key: string, label: string }[] | undefined)?.find((o) => o.key === v)?.label ?? v
  return props.item.fact_sheet_fields.find((x) => x.key === f.key)?.choices?.find((c) => c.key === v)?.label ?? v
}
const text = (f: WsField, v: unknown): string => {
  if (v == null || v === '') return ''
  if (f.kind === 'bool') return v ? t('common.yes') : t('common.no')
  if (f.kind === 'date') return date(String(v))
  if (f.kind === 'money') return moneyText(Number(v), false)
  if (f.kind === 'percent') return `${v}%`
  if (f.kind === 'year') return String(v)
  if (f.kind === 'number') return number(Number(v))
  if (f.kind === 'tags') return (v as string[]).join('، ')
  if (f.kind === 'terms' || f.kind === 'choices') return (v as string[]).map((x) => optionLabel(f, x)).join('، ')
  if (f.kind === 'term' || f.kind === 'select') return optionLabel(f, String(v))
  if (f.kind === 'list') {
    return (v as Bag[]).map((row) => (f.fields ?? []).map((s) => (s.kind === 'image' ? '' : s.kind === 'bool' ? (row[s.key] ? `${t(`ws.f.${s.label ?? s.key}`)} ✓` : '') : text(s, row[s.key]))).filter(Boolean).join(' | ')).join('\n')
  }
  return String(v)
}
const rowsOf = (key: string): Row[] => {
  const fields = key === 'fact_sheet' ? factSheetFields(props.item.fact_sheet_fields) : sectionFields(props.item.type, key)
  const old = (props.item.published_document?.[key] ?? {}) as Bag
  const now = (props.item.document[key] ?? {}) as Bag
  return fields.flatMap((f) => {
    const label = f.text ?? t(`ws.f.${f.label ?? f.key}`)
    const parts = f.kind === 'bi' ? [{ k: `${f.key}_ar`, l: label }, { k: `${f.key}_en`, l: `${label} (${t('ws.english')})` }] : [{ k: f.key, l: label }]
    const plain: WsField = f.kind === 'bi' ? { key: f.key, kind: 'text' } : f
    return parts.map((p) => {
      const before = text(plain, old[p.k])
      const after = text(plain, now[p.k])
      return { key: p.k, label: p.l, before, after, image: f.kind === 'image', changed: JSON.stringify(old[p.k] ?? null) !== JSON.stringify(now[p.k] ?? null) }
    })
  }).filter((r) => (r.before || r.after) && (!onlyChanged.value || r.changed))
}
const first = computed(() => !props.item.published_document)
const sections = computed(() => props.item.sections.filter((s) => !onlyChanged.value || s.changed).map((s) => ({ ...s, rows: rowsOf(s.key) })).filter((s) => s.rows.length))
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <p class="text-t2">{{ first ? $t('ladm.changes.first') : $t('ladm.changes.lead') }}</p>
      <label class="flex min-h-11 items-center gap-2 text-sm"><input v-model="onlyChanged" type="checkbox" class="h-4 w-4 accent-navy">{{ $t('ladm.changes.only') }}</label>
    </div>
    <EmptyState v-if="!sections.length" compact icon="check" :title="$t('ladm.changes.none')" :text="$t('ladm.changes.noneText')" />
    <SectionCard v-for="s in sections" :key="s.key" :title="s.label" flush>
      <template #actions>
        <StateChip v-if="s.changed" tone="wait" icon="clock">{{ $t('ws.changed') }}</StateChip>
        <StateChip v-if="s.verified_on" tone="ok" icon="check">{{ $t('ws.verifiedOn', { d: date(s.verified_on) }) }}</StateChip>
      </template>
      <dl class="divide-y divide-border">
        <div v-for="r in s.rows" :key="r.key" class="grid gap-2 px-5 py-4 md:grid-cols-[180px_minmax(0,1fr)] md:gap-5">
          <dt class="text-sm font-semibold text-ink">{{ r.label }}</dt>
          <dd class="grid gap-3" :class="!first && r.changed && 'sm:grid-cols-2'">
            <div v-if="!first && r.changed" class="min-w-0 rounded-2xl bg-ink/[0.04] p-3 text-sm text-muted">
              <span class="block text-xs font-medium">{{ $t('ladm.changes.before') }}</span>
              <img v-if="r.image && r.before" :src="item.files_base + r.before" alt="" class="mt-1 h-16 rounded-xl bg-white object-contain">
              <span v-else class="mt-1 block whitespace-pre-line break-words">{{ r.before || '—' }}</span>
            </div>
            <div class="min-w-0 text-sm text-ink" :class="r.changed && !first && 'rounded-2xl bg-teal-50 p-3'">
              <span v-if="r.changed && !first" class="block text-xs font-medium text-accent-text">{{ $t('ladm.changes.after') }}</span>
              <img v-if="r.image && r.after" :src="item.files_base + r.after" alt="" class="mt-1 h-16 rounded-xl bg-white object-contain">
              <span v-else class="block whitespace-pre-line break-words" :class="r.changed && !first && 'mt-1'">{{ r.after || $t('ladm.changes.removed') }}</span>
            </div>
          </dd>
        </div>
      </dl>
    </SectionCard>
  </div>
</template>
