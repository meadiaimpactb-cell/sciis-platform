<script setup lang="ts">
/**
 * One input of the profile editor, drawn from its definition (utils/wsFields.ts). Reads and writes the section being
 * edited through the editor's context, so lists can nest their own fields; `compact` is a cell of a table row.
 */
import type { Option } from '~/types/directory'
import { WS_FORM, emptyRow, type WsField } from '~/utils/wsFields'

const props = withDefaults(defineProps<{ field: WsField, path: string, compact?: boolean }>(), { compact: false })
const ctx = inject(WS_FORM)!
const { t, locale } = useI18n()
const tax = useTaxonomyStore()
const { moneyText } = useMoney()
const name = computed(() => props.field.label ?? props.field.key)
const label = computed(() => props.field.text ?? t(`ws.f.${name.value}`))
const hint = computed(() => (props.field.hint ? t(`ws.h.${name.value}`) : undefined))
const value = computed(() => ctx.get(props.path))
const set = (v: unknown) => ctx.set(props.path, v)
const NUMERIC = ['number', 'money', 'percent', 'year']
const isNum = computed(() => NUMERIC.includes(props.field.kind))
const setNum = (v: unknown) => set(v === '' || v == null || Number.isNaN(Number(v)) ? null : Number(v))
const err = computed(() => ctx.error(props.path) ?? (props.field.kind === 'bi' ? ctx.error(`${props.path}_ar`) : undefined))
const termLabel = (x: { label_ar: string, label_en?: string | null }) => (locale.value === 'ar' ? x.label_ar : x.label_en || x.label_ar)
const options = computed<{ value: string, label: string }[]>(() => {
  const f = props.field
  if (f.kind === 'term' || f.kind === 'terms') return tax.list(f.group!).map((x) => ({ value: x.key, label: termLabel(x) }))
  if (f.options === 'categories') return (ctx.options.value?.categories ?? []).map((c) => ({ value: c.key, label: c.label }))
  if (f.options === 'member_groups') return ['founder', 'board', 'advisor'].map((k) => ({ value: k, label: t(`ws.groups.${k}`) }))
  if (f.options) return ((ctx.options.value?.[f.options] ?? []) as Option[]).map((o) => ({ value: o.key, label: o.label }))
  return (ctx.facts.value[f.key] ?? []).map((o) => ({ value: o.key, label: o.label }))
})
const inputType = computed(() => ({ email: 'email', tel: 'tel', url: 'url', date: 'date' } as Record<string, string>)[props.field.kind] ?? (isNum.value ? 'number' : 'text'))
const numHelp = computed(() => {
  if (props.field.kind === 'money' && typeof value.value === 'number') return moneyText(value.value, false)
  return hint.value
})
const step = computed(() => (props.field.kind === 'percent' ? 0.1 : props.field.kind === 'year' ? 1 : props.field.kind === 'money' ? 1000 : 1))
const max = computed(() => (props.field.kind === 'percent' ? 100 : props.field.kind === 'year' ? new Date().getFullYear() + 1 : undefined))

// tags: «أ، ب، ج»
const tagsText = computed(() => (Array.isArray(value.value) ? (value.value as string[]).join('، ') : ''))
const setTags = (v: unknown) => set(String(v ?? '').split(/[,،]/).map((s) => s.trim()).filter(Boolean).slice(0, 30))

// lists
const rows = computed(() => (Array.isArray(value.value) ? value.value : []) as Record<string, unknown>[])
const full = computed(() => rows.value.length >= (props.field.max ?? 50))
const add = () => { if (!full.value) set([...rows.value, emptyRow(props.field)]) }
const remove = (i: number) => set(rows.value.filter((_, j) => j !== i))
const move = (i: number, d: -1 | 1) => {
  const next = [...rows.value]
  const j = i + d
  if (j < 0 || j >= next.length) return
  ;[next[i], next[j]] = [next[j]!, next[i]!]
  set(next)
}

// images
const uploading = ref(false)
const pick = async (e: Event) => {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) return
  uploading.value = true
  const path = await ctx.upload(file)
  uploading.value = false
  if (path) set(path)
}
const showEn = ref(false)
const enOpen = computed(() => showEn.value || !!ctx.get(`${props.path}_en`))
</script>

<template>
  <!-- a cell of a table row -->
  <div v-if="compact" class="min-w-0">
    <label v-if="field.kind === 'bool'" class="flex h-11 items-center justify-center"><input type="checkbox" class="h-4 w-4 accent-navy" :checked="!!value" :disabled="ctx.disabled.value" :aria-label="label" @change="set(($event.target as HTMLInputElement).checked)"></label>
    <select v-else-if="field.kind === 'select'" class="input !h-11" :value="value ?? ''" :disabled="ctx.disabled.value" :aria-label="label" :aria-invalid="!!err" @change="set(($event.target as HTMLSelectElement).value || null)"><option value="">—</option><option v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</option></select>
    <input v-else class="input !h-11" :class="isNum && 'num'" :type="inputType" :value="value ?? ''" :step="isNum ? step : undefined" :min="isNum ? 0 : undefined" :max="max" :dir="['url', 'email'].includes(field.kind) ? 'ltr' : undefined" :disabled="ctx.disabled.value" :aria-label="label" :aria-invalid="!!err" @change="isNum ? setNum(($event.target as HTMLInputElement).value) : set(($event.target as HTMLInputElement).value)">
    <p v-if="err" class="mt-1 text-xs text-danger">{{ err }}</p>
  </div>

  <!-- Arabic + English -->
  <div v-else-if="field.kind === 'bi'">
    <FormField :model-value="ctx.get(`${path}_ar`) ?? ''" :name="`${path}_ar`" :label="label" :type="field.long ? 'textarea' : 'text'" :rows="field.long ? 5 : undefined" :maxlength="field.max" :help="hint" :error="err" :disabled="ctx.disabled.value" @update:model-value="(v) => ctx.set(`${path}_ar`, v)" />
    <button v-if="!enOpen" type="button" class="link mt-1.5 text-sm" @click="showEn = true">+ {{ $t('ws.addEnglish') }}</button>
    <FormField v-else class="mt-3" :model-value="ctx.get(`${path}_en`) ?? ''" :name="`${path}_en`" :label="`${label} (${$t('ws.english')})`" :type="field.long ? 'textarea' : 'text'" :rows="field.long ? 4 : undefined" :maxlength="field.max" ltr :error="ctx.error(`${path}_en`)" :disabled="ctx.disabled.value" @update:model-value="(v) => ctx.set(`${path}_en`, v)" />
  </div>

  <FormField v-else-if="field.kind === 'bool'" type="checkbox" :model-value="!!value" :name="path" :label="label" :help="hint" :error="err" :disabled="ctx.disabled.value" @update:model-value="set" />

  <FormField v-else-if="field.kind === 'select' || field.kind === 'term'" type="select" :model-value="value ?? ''" :name="path" :label="label" :help="hint" :error="err" :options="options" :disabled="ctx.disabled.value" @update:model-value="(v) => set(v || null)" />

  <FormField v-else-if="field.kind === 'terms' || field.kind === 'choices'" type="chips" :model-value="Array.isArray(value) ? value : []" :name="path" :label="label" :help="hint ?? (field.max ? $t('ws.upTo', { n: field.max }) : undefined)" :error="err" :options="options" :disabled="ctx.disabled.value" @update:model-value="(v) => set((v as string[]).slice(0, field.max ?? 50))" />

  <FormField v-else-if="field.kind === 'tags'" :model-value="tagsText" :name="path" :label="label" :help="hint" :error="err" :disabled="ctx.disabled.value" @update:model-value="setTags" />

  <div v-else-if="field.kind === 'image'">
    <p class="label">{{ label }}</p>
    <div class="flex flex-wrap items-center gap-3">
      <img v-if="value" :src="ctx.filesBase.value + String(value)" alt="" class="h-16 w-16 rounded-2xl border border-border bg-white object-contain">
      <span v-else class="grid h-16 w-16 place-items-center rounded-2xl border border-dashed border-border text-muted"><UiIcon name="image" /></span>
      <label class="btn-file" :class="(uploading || ctx.disabled.value) && 'pointer-events-none opacity-60'"><input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" :disabled="ctx.disabled.value" @change="pick">{{ uploading ? $t('common.loading') : value ? $t('ws.replace') : $t('ws.upload') }}</label>
      <button v-if="value" type="button" class="link text-sm" :disabled="ctx.disabled.value" @click="set(null)">{{ $t('ws.remove') }}</button>
    </div>
    <p v-if="err" class="mt-1 text-sm text-danger">{{ err }}</p>
  </div>

  <!-- repeatable rows -->
  <fieldset v-else-if="field.kind === 'list'" class="min-w-0">
    <legend class="label">{{ label }} <span class="num text-xs font-normal text-muted">({{ rows.length }}/{{ field.max ?? 50 }})</span></legend>
    <p v-if="hint" class="-mt-1 mb-3 text-sm text-muted">{{ hint }}</p>
    <div v-if="field.table && rows.length" class="overflow-x-auto rounded-2xl border border-border">
      <table class="ws-table">
        <thead><tr><th v-for="s in field.fields" :key="s.key" scope="col">{{ $t(`ws.f.${s.label ?? s.key}`) }}</th><th scope="col"><span class="sr-only">{{ $t('common.actions') }}</span></th></tr></thead>
        <tbody>
          <tr v-for="(_, i) in rows" :key="i">
            <td v-for="s in field.fields" :key="s.key" :class="['text', 'url'].includes(s.kind) ? 'min-w-[180px]' : 'min-w-[110px]'"><WsField :field="s" :path="`${path}.${i}.${s.key}`" compact /></td>
            <td class="w-12"><button type="button" class="icon-btn" :aria-label="$t('ws.removeRow', { n: i + 1 })" :disabled="ctx.disabled.value" @click="remove(i)"><UiIcon name="trash" /></button></td>
          </tr>
        </tbody>
      </table>
    </div>
    <div v-else-if="rows.length" class="space-y-4">
      <div v-for="(_, i) in rows" :key="i" class="rounded-2xl border border-border bg-field/40 p-4">
        <div class="mb-3 flex items-center justify-between gap-2"><span class="num text-sm font-semibold text-muted">{{ i + 1 }}</span>
          <span class="flex gap-1">
            <button type="button" class="icon-btn" :aria-label="$t('ws.up')" :disabled="!i || ctx.disabled.value" @click="move(i, -1)"><UiIcon name="chevron-up" /></button>
            <button type="button" class="icon-btn" :aria-label="$t('ws.down')" :disabled="i === rows.length - 1 || ctx.disabled.value" @click="move(i, 1)"><UiIcon name="chevron-down" /></button>
            <button type="button" class="icon-btn" :aria-label="$t('ws.removeRow', { n: i + 1 })" :disabled="ctx.disabled.value" @click="remove(i)"><UiIcon name="trash" /></button>
          </span>
        </div>
        <div class="grid gap-4 sm:grid-cols-2"><WsField v-for="s in field.fields" :key="s.key" :class="!s.half && 'sm:col-span-2'" :field="s" :path="`${path}.${i}.${s.key}`" /></div>
      </div>
    </div>
    <p v-if="err" class="mt-2 text-sm text-danger">{{ err }}</p>
    <AppButton class="mt-3" size="sm" variant="secondary" :disabled="full || ctx.disabled.value" @click="add">+ {{ $t('ws.addRow') }}</AppButton>
  </fieldset>

  <FormField
    v-else :model-value="value ?? ''" :name="path" :label="label" :type="inputType as never" :help="isNum ? numHelp : hint" :error="err" :disabled="ctx.disabled.value"
    :min="isNum ? 0 : undefined" :max="max" :step="isNum ? step : undefined" :ltr="['url', 'email', 'tel'].includes(field.kind)" :maxlength="isNum ? undefined : 190"
    @update:model-value="(v) => (isNum ? setNum(v) : set(v))"
  />
</template>

<style scoped>
.ws-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
.ws-table th { padding: 10px 10px; text-align: start; font-weight: 600; color: rgb(var(--c-muted)); background: rgb(var(--c-field)); white-space: nowrap; }
.ws-table td { padding: 8px 6px; border-top: 1px solid rgb(var(--c-border)); vertical-align: top; }
</style>
