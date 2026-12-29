<script setup lang="ts">
/**
 * One text of a public page in the page editor: what the visitor reads now, in Arabic and English, ready to be changed.
 * A text whose wording follows a number has a field for each case. Notes under the fields say what fills itself in.
 * A field left empty takes the text off the page in that language (`removable`); a text the page cannot do without
 * goes back to its original instead, and the note says which of the two happens.
 */
import type { PageTextRow } from '~/utils/pageRows'
import { figuresOf, lostIn, placeholdersOf } from '~/utils/uiTexts'

const row = defineModel<PageTextRow>({ required: true })
const props = defineProps<{ /** left empty, the text leaves the page */ removable?: boolean; /** the other pages that show the same text */ elsewhere?: string }>()
const { t, locale } = useI18n()
const { $figures } = useNuxtApp()

const LANGS = ['ar', 'en'] as const
type Lang = (typeof LANGS)[number]
const label = computed(() => row.value.of ?? t(`admin.content.page.kind.${row.value.kind}`))
const blank = (l: Lang) => !row.value[l].trim()
/** Left empty where the platform has words. */
const cleared = (l: Lang) => blank(l) && !!row.value.was[l].trim()
const gone = computed(() => (props.removable ? LANGS.filter(cleared) : []))
const comesBack = computed(() => !props.removable && !row.value.plural && LANGS.some(cleared))
const edited = computed(() => gone.value.length > 0 || LANGS.some((l) => !blank(l) && row.value[l].trim() !== row.value.was[l].trim()))
const other = (l: Lang): Lang => (l === 'ar' ? 'en' : 'ar')
const restore = () => { for (const l of LANGS) row.value[l] = row.value.was[l] }

const forms = (l: Lang) => row.value.was[l].split('|').length
const form = (l: Lang, i: number) => (row.value[l].split('|')[i] ?? '').trim()
const setForm = (l: Lang, i: number, v: string) => {
  const all = Array.from({ length: forms(l) }, (_, n) => form(l, n))
  all[i] = v.replace(/\|/g, '')
  row.value[l] = all.join(' | ')
}
const formName = (l: Lang, i: number) => t(`admin.content.page.forms.${l === 'ar' && forms(l) === 5 ? 'ar' : `n${Math.min(3, Math.max(2, forms(l)))}`}.${Math.min(i, 4)}`)

const rows = (s: string) => Math.min(8, Math.max(1, Math.ceil(s.length / 58), s.split('\n').length))
/** The names go in after the translation, so that they stay as written and are not filled in themselves. */
const say = (key: string, names: string[]) => t(`admin.content.page.${key}`, { names: '%names%' }).replace('%names%', names.join('، '))
const holes = computed(() => [...new Set(LANGS.flatMap((l) => placeholdersOf(row.value.was[l]).map((p) => `{${p}}`)))])
const figures = computed(() => [...new Set(LANGS.flatMap((l) => figuresOf(row.value.was[l])))])
const lost = computed(() => [...new Set(LANGS.flatMap((l) => lostIn(row.value.was[l], row.value[l])))])
const shown = computed(() => $figures(row.value[locale.value === 'en' ? 'en' : 'ar']))
</script>

<template>
  <div class="ptf" :class="edited && 'ptf--edited'" :data-text="row.key">
    <div class="ptf__head">
      <span class="ptf__label">{{ label }}</span>
      <span v-if="edited" class="ptf__tag" :class="gone.length > 0 && 'ptf__tag--gone'">{{ $t(gone.length ? 'admin.content.page.removed' : 'admin.content.page.edited') }}</span>
      <AppButton v-if="edited" size="sm" variant="ghost" class="ms-auto" @click="restore">{{ $t('admin.content.page.toOriginal') }}</AppButton>
    </div>
    <div class="ptf__pair">
      <div v-for="l in LANGS" :key="l" :dir="l === 'en' ? 'ltr' : 'rtl'" class="min-w-0">
        <div v-if="row.plural" class="grid gap-2 sm:grid-cols-2">
          <label v-for="(_, i) in forms(l)" :key="i" class="block"><span class="ptf__form">{{ formName(l, i) }}</span><textarea class="input ptf__in" rows="1" :value="form(l, i)" @input="setForm(l, i, ($event.target as HTMLTextAreaElement).value)" /></label>
        </div>
        <textarea v-else v-model="row[l]" class="input ptf__in" :rows="rows(row[l] || row.was[l])" :maxlength="UI_TEXT_LIMITS.value" :placeholder="removable ? undefined : row.was[l]" :aria-label="`${label}, ${$t(`admin.content.sections.${l}`)}`" />
      </div>
    </div>
    <p v-if="gone.length" class="ptf__gone" role="status">
      <span>{{ $t(`admin.content.page.gone.${gone.length === 2 ? 'both' : gone[0]}`) }}</span>
      <AppButton v-if="gone.length === 1 && row.was[other(gone[0])].trim()" size="sm" variant="ghost" @click="row[other(gone[0])] = ''">{{ $t(`admin.content.page.goneAlso.${other(gone[0])}`) }}</AppButton>
    </p>
    <p v-else-if="comesBack" class="ptf__note" role="status">{{ $t('admin.content.page.comesBack') }}</p>
    <p v-if="lost.length" class="ptf__warn" role="status">{{ say('lost', lost) }}</p>
    <p v-else-if="holes.length" class="ptf__note">{{ say('holes', holes) }}</p>
    <p v-if="figures.length" class="ptf__note">{{ $t('admin.content.page.figure') }} <b>{{ shown }}</b></p>
    <p v-if="elsewhere" class="ptf__note">{{ $t('admin.content.page.elsewhere', { pages: elsewhere }) }}</p>
  </div>
</template>

<style scoped>
.ptf { padding-block: 16px; }
.ptf__head { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; min-height: 36px; }
.ptf__label { font-weight: 600; font-size: 0.875rem; color: var(--fg); }
.ptf__tag { border-radius: 999px; background: rgba(var(--accent-rgb), 0.14); color: var(--accent-text); padding: 1px 10px; font-size: 0.75rem; font-weight: 600; white-space: nowrap; }
.ptf__tag--gone { background: color-mix(in srgb, var(--warning) 16%, transparent); color: var(--warning); }
.ptf__gone { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; margin-top: 8px; font-size: 0.8125rem; line-height: 1.8; color: var(--warning); }
.ptf__pair { display: grid; gap: 12px; margin-top: 4px; }
.ptf__in { resize: vertical; min-height: 44px; line-height: 1.75; field-sizing: content; }
.ptf__form { display: block; margin-bottom: 4px; font-size: 0.75rem; color: var(--t3); }
.ptf__note, .ptf__warn { margin-top: 8px; font-size: 0.8125rem; line-height: 1.8; color: var(--t3); }
.ptf__note b { font-weight: 600; color: var(--t2); }
.ptf__warn { color: var(--warning); }
@media (min-width: 1024px) { .ptf__pair { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 16px; } }
</style>
