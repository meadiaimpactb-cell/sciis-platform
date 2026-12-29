<script setup lang="ts">
/**
 * Copy a public page keeps in the CMS (pages.meta.sections), in Arabic and English: a text, a list of lines, or a list
 * of items with their own fields. Rows are added, removed and reordered; the parent validates and saves.
 * A language left with nothing in it takes the text off that page: the note under the fields says so.
 */
import { SECTION_LIMITS, sectionBlank, type PageSectionDef, type SectionItem } from '~/utils/pageSections'
import { confirmDialog, toastError, toastInfo } from '~/utils/notify'

type Loc = 'ar' | 'en'
type Value = string | string[] | SectionItem[]
const value = defineModel<Record<Loc, Value>>({ required: true })
const props = defineProps<{ def: PageSectionDef; original: Record<Loc, Value>; errors: Record<string, string | undefined>; elsewhere?: string }>()
const emit = defineEmits<{ clear: [path: string] }>()
const { t } = useI18n()

const LOCALES: Loc[] = ['ar', 'en']
const same = (l: Loc) => JSON.stringify(value.value[l]) === JSON.stringify(props.original[l])
/** Left empty where the platform has words: the page shows nothing there. */
const emptied = (l: Loc) => sectionBlank(value.value[l]) && !sectionBlank(props.original[l])
const gone = computed(() => LOCALES.filter(emptied))
const edited = computed(() => LOCALES.some((l) => !same(l) && (emptied(l) || !sectionBlank(value.value[l]))))
const other = (l: Loc): Loc => (l === 'ar' ? 'en' : 'ar')
const empty = (l: Loc) => {
  value.value[l] = props.def.type === 'text' || props.def.type === 'textarea' ? '' : []
  emit('clear', path(l))
}
const path = (l: Loc, ...rest: (string | number)[]) => ['sections', props.def.key, l, ...rest].join('.')
const list = (l: Loc) => value.value[l] as string[]
const items = (l: Loc) => value.value[l] as SectionItem[]

const move = (l: Loc, i: number, by: -1 | 1) => {
  const a = value.value[l] as unknown[]
  const j = i + by
  if (j < 0 || j >= a.length) return
  ;[a[i], a[j]] = [a[j], a[i]]
}
const nameOf = (l: Loc, i: number) => {
  const row = (value.value[l] as (string | SectionItem)[])[i]
  const text = typeof row === 'string' ? row : Object.values(row ?? {}).find((x) => typeof x === 'string' && x.trim())
  return typeof text === 'string' && text.trim() ? text.trim().slice(0, 60) : `${props.def.label} ${i + 1}`
}
const remove = async (l: Loc, i: number) => {
  const name = nameOf(l, i)
  if (!(await confirmDialog(t('notify.removeTitle'), t('notify.removeText', { name }), t('notify.removeConfirm'), 'danger'))) return
  ;(value.value[l] as unknown[]).splice(i, 1)
  emit('clear', path(l))
  void toastInfo(t('admin.content.pendingSave', { name }))
}
const add = (l: Loc) => {
  const a = value.value[l] as unknown[]
  if (a.length >= SECTION_LIMITS.maxItems) return void toastError(t('admin.content.sections.maxItems', { n: SECTION_LIMITS.maxItems }))
  a.push(props.def.type === 'list' ? '' : Object.fromEntries((props.def.fields ?? []).map((f) => [f.key, f.type === 'boolean' ? false : f.options?.[0]?.value ?? ''])))
}
const restore = async () => {
  if (!(await confirmDialog(t('admin.content.sections.resetTitle'), t('admin.content.sections.resetText', { name: props.def.label }), t('admin.content.sections.reset'), 'warning'))) return
  for (const l of LOCALES) value.value[l] = structuredClone(toRaw(props.original[l]))
  emit('clear', `sections.${props.def.key}`)
}
const rowsOf = (v: Value) => (typeof v === 'string' ? Math.min(8, Math.max(props.def.type === 'textarea' ? 2 : 1, Math.ceil(v.length / 58), v.split('\n').length)) : 1)
</script>

<template>
  <div class="psf" :data-section="def.key">
    <div class="psf__head">
      <h3 class="psf__label">{{ def.label }}</h3>
      <span v-if="edited" class="psf__tag" :class="gone.length > 0 && 'psf__tag--gone'">{{ $t(gone.length ? 'admin.content.page.removed' : 'admin.content.page.edited') }}</span>
      <AppButton v-if="edited" size="sm" variant="ghost" class="ms-auto" @click="restore">{{ $t('admin.content.page.toOriginal') }}</AppButton>
    </div>
    <div class="psf__pair">
      <div v-for="l in LOCALES" :key="l" :dir="l === 'en' ? 'ltr' : 'rtl'" class="min-w-0">
        <FormField
          v-if="def.type === 'text' || def.type === 'textarea'"
          v-model="value[l]" :name="path(l)" :label="`${def.label}, ${$t(`admin.content.sections.${l}`)}`" type="textarea" :rows="rowsOf(value[l])"
          :error="errors[path(l)]" :maxlength="SECTION_LIMITS.maxString" :ltr="l === 'en'" class="[&_label]:sr-only"
        />
        <div v-else class="space-y-2">
          <template v-if="def.type === 'list'">
            <div v-for="(_, i) in list(l)" :key="i" class="flex items-start gap-1">
              <FormField v-model="list(l)[i]" :name="path(l, i)" :label="`${def.label} ${i + 1}`" :error="errors[path(l, i)]" :maxlength="SECTION_LIMITS.maxString" :ltr="l === 'en'" class="flex-1 [&_label]:sr-only" />
              <RowTools :index="i" :count="list(l).length" class="pt-1" @move="move(l, i, $event)" @remove="remove(l, i)" />
            </div>
          </template>
          <template v-else>
            <div v-for="(item, i) in items(l)" :key="i" class="rounded-xl border border-border p-3">
              <div class="mb-1 flex items-center justify-between gap-2"><span class="num text-xs font-semibold text-muted">{{ i + 1 }}</span><RowTools :index="i" :count="items(l).length" @move="move(l, i, $event)" @remove="remove(l, i)" /></div>
              <div class="space-y-2">
                <FormField
                  v-for="f in def.fields" :key="f.key" v-model="item[f.key]" :name="path(l, i, f.key)" :label="f.label" :error="errors[path(l, i, f.key)]"
                  :type="f.type === 'boolean' ? 'checkbox' : f.type" :options="f.options" :rows="f.type === 'textarea' ? 2 : undefined" :maxlength="f.type === 'boolean' || f.type === 'select' ? undefined : SECTION_LIMITS.maxString" :ltr="l === 'en'" :dir="f.type !== 'select' ? undefined : $i18n.locale === 'en' ? 'ltr' : 'rtl'"
                />
              </div>
            </div>
          </template>
          <p v-if="errors[path(l)]" class="error-text" role="alert">{{ errors[path(l)] }}</p>
          <AppButton size="sm" variant="secondary" :disabled="value[l].length >= SECTION_LIMITS.maxItems" @click="add(l)">{{ $t('admin.content.sections.addItem') }}</AppButton>
        </div>
      </div>
    </div>
    <p v-if="gone.length" class="psf__gone" role="status">
      <span>{{ $t(`admin.content.page.gone.${gone.length === 2 ? 'both' : gone[0]}`) }}</span>
      <AppButton v-if="gone.length === 1 && !sectionBlank(original[other(gone[0])])" size="sm" variant="ghost" @click="empty(other(gone[0]))">{{ $t(`admin.content.page.goneAlso.${other(gone[0])}`) }}</AppButton>
    </p>
    <p v-if="elsewhere" class="mt-2 text-[0.8125rem] leading-7 text-muted">{{ $t('admin.content.page.elsewhere', { pages: elsewhere }) }}</p>
  </div>
</template>

<style scoped>
.psf { padding-block: 16px; }
.psf__head { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; min-height: 36px; }
.psf__label { font: 600 0.875rem/1.6 var(--fb); color: var(--fg); }
.psf__tag { border-radius: 999px; background: rgba(var(--accent-rgb), 0.14); color: var(--accent-text); padding: 1px 10px; font-size: 0.75rem; font-weight: 600; white-space: nowrap; }
.psf__tag--gone { background: color-mix(in srgb, var(--warning) 16%, transparent); color: var(--warning); }
.psf__gone { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; margin-top: 8px; font-size: 0.8125rem; line-height: 1.8; color: var(--warning); }
.psf__pair { display: grid; gap: 16px; margin-top: 4px; }
@media (min-width: 1024px) { .psf__pair { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
</style>
