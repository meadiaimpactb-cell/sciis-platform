<script setup lang="ts">
/**
 * Admin → «ترتيب القائمة»: the council arranges the side menu of the panel (utils/adminMenu.ts). One list, read the way
 * the menu itself reads: a section name, then its items. An item is dragged by its handle or moved with the arrows,
 * also past a section name into the neighbouring section, and «في قسم» sends it straight to a section. A section moves
 * as a whole with its arrows, can be renamed, and the council may add sections of its own. The menu beside the page
 * shows the arrangement at once (`admin-menu-draft`, read by layouts/portal.vue); the rest of the team gets it once saved.
 */
import type { ContentItem } from '~/types/api'
import { adminMenu, adminMenuLabel, adminMenuSaved, adminMenuTitle, type AdminMenuGroup, type AdminMenuItem, type AdminMenuSaved } from '~/utils/adminMenu'
import { confirmDialog, toastApiError, toastError, toastSuccess } from '~/utils/notify'

definePageMeta({ layout: 'portal', middleware: ['role'], roles: [] })
type Lang = 'ar' | 'en'
type GroupRow = { kind: 'group' } & Omit<AdminMenuGroup, 'items'>
type ItemRow = { kind: 'item' } & AdminMenuItem
type Row = GroupRow | ItemRow

const api = useApi()
const auth = useAuthStore()
const { t, te, locale } = useI18n()
const k = (key: string, named: Record<string, unknown> = {}) => t(`admin.menu.${key}`, named)
useHead({ title: () => k('title') })
const allowed = computed(() => auth.canAny('settings.manage'))

const flat = (groups: AdminMenuGroup[]): Row[] => groups.flatMap((g): Row[] => [{ kind: 'group', key: g.key, label: g.label, title_ar: g.title_ar, title_en: g.title_en }, ...g.items.map((i): Row => ({ kind: 'item', ...i }))])
/** The list back in sections: an item belongs to the section name above it. */
const sections = (list: Row[]) => {
  const out: (GroupRow & { items: ItemRow[] })[] = []
  for (const r of list) { if (r.kind === 'group') out.push({ ...r, items: [] }); else out[out.length - 1]?.items.push(r) }
  return out
}
const pack = (list: Row[]) => JSON.stringify(adminMenuSaved(sections(list)))
const ORIGINAL = pack(flat(adminMenu(null)))

const page = ref<ContentItem | null>(null)
const rows = ref<Row[]>([])
const before = ref(ORIGINAL)
const loading = ref(true)
const failed = ref(false)
const saving = ref(false)
const editing = ref<string | null>(null)
const said = ref('')
const listEl = ref<HTMLOListElement | null>(null)
const ready = computed(() => !loading.value && !failed.value)
const now = computed(() => pack(rows.value))
const dirty = computed(() => ready.value && now.value !== before.value)
const original = computed(() => now.value === ORIGINAL)

// the menu beside the page follows the list while it is being arranged
const draft = useState<AdminMenuSaved | null | undefined>('admin-menu-draft', () => undefined)
watch(now, (v) => { draft.value = ready.value && v !== before.value ? (JSON.parse(v) as AdminMenuSaved) : undefined })
onBeforeUnmount(() => { draft.value = undefined })

const fill = () => {
  rows.value = flat(adminMenu(page.value?.meta?.menu))
  before.value = pack(rows.value)
  editing.value = null
}
const load = async () => {
  if (!allowed.value) { loading.value = false; return }
  loading.value = true
  failed.value = false
  try {
    const list = await api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug: 'admin-menu' })
    page.value = list.data.find((p) => p.slug === 'admin-menu') ?? null
    fill()
  } catch (e) { failed.value = true; void toastApiError(e) } finally { loading.value = false }
}
onMounted(load)

// ---------------------------------------------------------------- names
const id = (r: Row) => `${r.kind}-${r.key}`
const nameOf = (r: Row) => (r.kind === 'group' ? adminMenuTitle(r, locale.value, t) : adminMenuLabel(r, locale.value, t))
/** The platform's own name of a row in a language, when its texts are at hand (the other language may not be loaded). */
const ownName = (r: Row, lang: Lang = locale.value === 'en' ? 'en' : 'ar') => (r.label && te(r.label, lang) ? t(r.label, {}, { locale: lang }) : '')
const nameIn = (r: Row, lang: Lang) => (r.kind === 'group' ? r[`title_${lang}`] : r[`label_${lang}`])
const setName = (r: Row, lang: Lang, v: string) => { if (r.kind === 'group') r[`title_${lang}`] = v; else r[`label_${lang}`] = v }
const renamed = (r: Row) => !!r.label && !!(nameIn(r, 'ar').trim() || nameIn(r, 'en').trim()) && nameOf(r) !== ownName(r)

// ---------------------------------------------------------------- places
const groupRows = computed(() => rows.value.filter((r): r is GroupRow => r.kind === 'group'))
const groupStart = (i: number) => { let g = i; while (g > 0 && rows.value[g]!.kind !== 'group') g--; return g }
/** First row after a section (its name and its items). */
const groupEnd = (g: number) => { let e = g + 1; while (e < rows.value.length && rows.value[e]!.kind !== 'group') e++; return e }
const sectionOf = (i: number) => rows.value[groupStart(i)] as GroupRow
const focusIn = async (at: number, ...selectors: string[]) => {
  await nextTick()
  const li = listEl.value?.children[at]
  for (const sel of selectors) { const el = li?.querySelector<HTMLElement>(sel); if (el) { el.focus(); return } }
}

/** Moves an item to a place in the list; the first row stays a section name. Returns where it landed, or -1. */
const moveItem = (from: number, to: number) => {
  const list = rows.value
  if (list[from]?.kind !== 'item') return -1
  const at = Math.min(Math.max(to, 1), list.length - 1)
  if (at === from) return -1
  const [r] = list.splice(from, 1)
  list.splice(at, 0, r!)
  const g = groupStart(at)
  said.value = k('moved', { name: nameOf(r!), section: nameOf(list[g]!), n: at - g })
  return at
}
const step = async (i: number, by: -1 | 1) => {
  const at = moveItem(i, i + by)
  if (at >= 0) await focusIn(at, `[data-act="${by < 0 ? 'up' : 'down'}"]:not(:disabled)`, '[data-act]:not(:disabled)')
}
const sendTo = async (i: number, key: string) => {
  const list = rows.value
  if (list[i]?.kind !== 'item' || sectionOf(i).key === key) return
  const [r] = list.splice(i, 1)
  const g = list.findIndex((x) => x.kind === 'group' && x.key === key)
  const at = groupEnd(g)
  list.splice(at, 0, r!)
  said.value = k('moved', { name: nameOf(r!), section: nameOf(list[g]!), n: at - g })
  await focusIn(at, 'select')
  listEl.value?.children[at]?.scrollIntoView({ block: 'nearest', behavior: 'smooth' })
}
const moveGroup = async (g: number, by: -1 | 1) => {
  const list = rows.value
  const end = groupEnd(g)
  const row = list[g]!
  if (by < 0 ? g === 0 : end >= list.length) return
  const next = by < 0 ? 0 : groupEnd(end) - end
  const block = list.splice(g, end - g)
  list.splice(by < 0 ? groupStart(g - 1) : g + next, 0, ...block)
  const at = list.indexOf(row)
  said.value = k('sectionMoved', { name: nameOf(row), n: groupRows.value.indexOf(row as GroupRow) + 1 })
  await focusIn(at, `[data-act="${by < 0 ? 'up' : 'down'}"]:not(:disabled)`, '[data-act]:not(:disabled)')
}

const { drag, down, move: follow, end: drop, shift, held } = useRowDrag((from, to) => { moveItem(from, to) })
const onGripKey = async (e: KeyboardEvent, i: number) => {
  if (drag.value) { if (e.key === 'Escape') { e.preventDefault(); drop(false) } return }
  const to = { ArrowUp: i - 1, ArrowDown: i + 1 }[e.key]
  if (to === undefined) return
  e.preventDefault()
  const at = moveItem(i, to)
  if (at >= 0) await focusIn(at, '.row-grip')
}

// ---------------------------------------------------------------- sections of the council's own
const addSection = async () => {
  const name = k('newSection')
  const row: GroupRow = { kind: 'group', key: `own-${Math.random().toString(36).slice(2, 8)}`, title_ar: locale.value === 'en' ? '' : name, title_en: locale.value === 'en' ? name : '' }
  rows.value.push(row)
  editing.value = id(row)
  await focusIn(rows.value.length - 1, '.ame__edit input')
  listEl.value?.lastElementChild?.scrollIntoView({ block: 'center', behavior: 'smooth' })
}
/** A section of the council's own goes; its items join the section above it. */
const removeSection = async (g: number) => {
  const row = rows.value[g]
  if (row?.kind !== 'group' || row.label) return
  if (g === 0) await moveGroup(0, 1)
  rows.value.splice(rows.value.indexOf(row), 1)
  if (editing.value === id(row)) editing.value = null
  said.value = k('sectionRemoved', { name: nameOf(row) })
}

// ---------------------------------------------------------------- saving
const reset = () => { rows.value = flat(adminMenu(null)); editing.value = null; said.value = k('resetDone') }
const save = async () => {
  const nameless = rows.value.find((r) => r.kind === 'group' && !r.label && !r.title_ar.trim() && !r.title_en.trim())
  if (nameless) { editing.value = id(nameless); void toastError(k('needName')); return }
  saving.value = true
  try {
    const sent = now.value
    const menu = sent === ORIGINAL ? null : (JSON.parse(sent) as AdminMenuSaved)
    const r = page.value
      ? await api.patch<{ data: ContentItem }>(`/admin/content/pages/${page.value.id}`, { meta: { menu } })
      : await api.post<{ data: ContentItem }>('/admin/content/pages', { slug: 'admin-menu', title_ar: 'قائمة لوحة الإدارة', title_en: 'Admin panel menu', is_published: false, meta: { menu } })
    page.value = r.data
    before.value = sent
    if (auth.me) auth.me.admin_menu = menu
    draft.value = undefined
    toastSuccess(t('notify.updated', { item: k('title') }))
  } catch (e) { void toastApiError(e) } finally { saving.value = false }
}

const mayLeave = async () => !dirty.value || confirmDialog(t('admin.content.page.leaveTitle'), t('admin.content.page.leaveText', { page: k('title') }), t('admin.content.page.leaveYes'), 'warning')
onBeforeRouteLeave(mayLeave)
useEventListener('beforeunload', (e: BeforeUnloadEvent) => { if (dirty.value) e.preventDefault() })
</script>

<template>
  <div class="ame">
    <PageHeader :title="k('title')" :sub="k('sub')" />

    <EmptyState v-if="!allowed" icon="alert" :title="$t('portal.roleGate.title')" :text="$t('portal.roleGate.text')" />
    <div v-else-if="loading" class="card space-y-3 p-6" role="status" :aria-label="$t('common.loading')"><span v-for="n in 7" :key="n" class="skeleton block h-12" /></div>
    <EmptyState v-else-if="failed" icon="alert" :title="$t('directory.error.title')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState>

    <template v-else>
      <section class="card p-4 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
          <p class="max-w-[62ch] text-sm leading-7 text-t2">{{ k('how') }}</p>
          <div class="flex flex-wrap gap-2">
            <AppButton variant="secondary" @click="addSection"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>{{ k('addSection') }}</AppButton>
            <AppButton variant="ghost" :disabled="original" @click="reset">{{ k('reset') }}</AppButton>
          </div>
        </div>

        <p class="ame__fixed"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="PORTAL_ICONS.dashboard" /></svg><span class="font-semibold text-ink">{{ $t('portal.nav.dashboard') }}</span><span class="text-muted">{{ k('fixed') }}</span></p>

        <ol ref="listEl" class="ame__list row-drag" :class="drag && 'row-drag--live'">
          <li v-for="(r, i) in rows" :key="id(r)" :class="[r.kind === 'group' ? 'ame__group' : 'ame__item', held(i) && 'row-drag__held']" :style="shift(i)" :data-row="id(r)">
            <!-- a section name -->
            <div v-if="r.kind === 'group'" class="ame__row">
              <div class="ame__name">
                <span class="min-w-0"><span class="ame__title">{{ nameOf(r) }}</span><span class="ame__note">{{ groupEnd(i) - i - 1 ? k('count', { n: groupEnd(i) - i - 1 }) : k('empty') }}<template v-if="renamed(r)">، {{ k('ownName', { name: ownName(r) }) }}</template></span></span>
              </div>
              <div class="ame__tools">
                <button type="button" class="ame__btn kbd-focus" data-act="up" :disabled="i === 0" :aria-label="k('sectionUp', { name: nameOf(r) })" @click="moveGroup(i, -1)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 15l-6-6-6 6" /></svg></button>
                <button type="button" class="ame__btn kbd-focus" data-act="down" :disabled="groupEnd(i) >= rows.length" :aria-label="k('sectionDown', { name: nameOf(r) })" @click="moveGroup(i, 1)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></button>
                <button type="button" class="ame__btn kbd-focus" :aria-expanded="editing === id(r)" :aria-controls="`ame-${id(r)}`" :aria-label="k('rename', { name: nameOf(r) })" @click="editing = editing === id(r) ? null : id(r)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16v4zM13 7l4 4" /></svg></button>
                <button v-if="!r.label" type="button" class="ame__btn ame__btn--danger kbd-focus" :aria-label="k('removeSection', { name: nameOf(r) })" @click="removeSection(i)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13M10 11v6M14 11v6" /></svg></button>
              </div>
            </div>

            <!-- an item -->
            <div v-else class="ame__row">
              <button type="button" class="row-grip kbd-focus" data-no-tip :aria-label="k('drag', { name: nameOf(r) })" @pointerdown="down($event, i)" @pointermove="follow" @pointerup="drop(true)" @pointercancel="drop(false)" @keydown="onGripKey($event, i)" @contextmenu.prevent><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle v-for="n in 6" :key="n" :cx="n % 2 ? 9 : 15" :cy="6 + Math.floor((n - 1) / 2) * 6" r="1.6" /></svg></button>
              <div class="ame__name" :class="r.hidden && 'ame__name--off'">
                <span class="ame__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path :d="PORTAL_ICONS[r.icon]" /></svg></span>
                <span class="min-w-0"><span class="ame__label">{{ nameOf(r) }}</span><span v-if="r.hidden || renamed(r)" class="ame__note">{{ [r.hidden ? k('hidden') : '', renamed(r) ? k('ownName', { name: ownName(r) }) : ''].filter(Boolean).join('، ') }}</span></span>
              </div>
              <div class="ame__tools">
                <button type="button" class="ame__btn kbd-focus" data-act="up" :disabled="i <= 1" :aria-label="k('up', { name: nameOf(r) })" @click="step(i, -1)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 15l-6-6-6 6" /></svg></button>
                <button type="button" class="ame__btn kbd-focus" data-act="down" :disabled="i === rows.length - 1" :aria-label="k('down', { name: nameOf(r) })" @click="step(i, 1)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></button>
                <label class="ame__to"><span>{{ k('inSection') }}</span><select class="input" :value="sectionOf(i).key" :aria-label="k('moveTo', { name: nameOf(r) })" @change="sendTo(i, ($event.target as HTMLSelectElement).value)"><option v-for="g in groupRows" :key="g.key" :value="g.key">{{ nameOf(g) }}</option></select></label>
                <button type="button" class="ame__btn kbd-focus" :aria-expanded="editing === id(r)" :aria-controls="`ame-${id(r)}`" :aria-label="k('rename', { name: nameOf(r) })" @click="editing = editing === id(r) ? null : id(r)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16v4zM13 7l4 4" /></svg></button>
              </div>
              <label class="ame__switch"><input type="checkbox" class="rounded accent-accent" :checked="!r.hidden" :aria-label="k('show', { name: nameOf(r) })" @change="r.hidden = !($event.target as HTMLInputElement).checked">{{ k('shown') }}</label>
            </div>

            <!-- its name, in both languages -->
            <div v-if="editing === id(r)" :id="`ame-${id(r)}`" class="ame__edit">
              <label v-for="lang in (['ar', 'en'] as const)" :key="lang" class="block">
                <span class="label">{{ k(lang === 'ar' ? 'nameAr' : 'nameEn') }}</span>
                <input class="input" type="text" maxlength="60" :dir="lang === 'ar' ? 'rtl' : 'ltr'" :lang="lang" :value="nameIn(r, lang)" :placeholder="ownName(r, lang)" @input="setName(r, lang, ($event.target as HTMLInputElement).value)" @keydown.enter.prevent="editing = null">
              </label>
              <p class="help !mt-0">{{ k(r.label ? 'nameHelp' : 'sectionNameHelp') }}</p>
              <div><AppButton variant="secondary" @click="editing = null">{{ k('done') }}</AppButton></div>
            </div>
          </li>
        </ol>

        <p class="help mt-4">{{ k('hiddenHelp') }}</p>
      </section>

      <p class="sr-only" aria-live="polite">{{ said }}</p>

      <div class="sticky bottom-3 z-10 mt-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-surface p-3 ps-5 shadow-card">
        <p class="text-sm" :class="dirty ? 'font-semibold text-ink' : 'text-muted'" role="status">{{ dirty ? k('unsaved') : $t('admin.content.buttons.allSaved') }}</p>
        <span class="flex gap-2"><AppButton v-if="dirty" variant="ghost" @click="fill">{{ $t('common.cancel') }}</AppButton><AppButton :disabled="!dirty" :loading="saving" @click="save">{{ $t('common.save') }}</AppButton></span>
      </div>
    </template>
  </div>
</template>

<style scoped>
/* whatever takes the focus stays clear of the save bar and of the panel's top bar */
.ame :deep(:is(button, input, select)) { scroll-margin-block: 96px; }
.ame__fixed { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin-top: 20px; padding: 14px 16px; border: 1px dashed rgb(var(--c-border)); border-radius: 14px; font-size: 0.875rem; }
.ame__fixed svg { width: 20px; height: 20px; color: rgb(var(--c-muted)); }
.ame__list { display: grid; margin: 12px 0 0; padding: 0; list-style: none; container-type: inline-size; }
.ame__list > li { border: 1px solid rgb(var(--c-border)); }
.ame__list > li + li { margin-top: -1px; }
.ame__list > li.ame__group { margin-top: 14px; border-radius: 14px 14px 0 0; background: rgb(var(--c-navy-50)); }
.ame__list > li.ame__group:first-child { margin-top: 0; }
/* the last row of a section, and a section without items, close their corners */
.ame__list > li:has(+ .ame__group), .ame__list > li:last-child { border-end-start-radius: 14px; border-end-end-radius: 14px; }
.ame__row { display: flex; flex-wrap: wrap; align-items: center; gap: 2px 8px; min-height: 60px; padding-block: 4px; padding-inline: 6px 12px; }
.ame__group .ame__row { padding-inline-start: 16px; }
.ame__name { display: flex; flex: 1 1 190px; min-width: 0; align-items: center; gap: 10px; font-size: 0.9375rem; font-weight: 600; color: rgb(var(--c-ink)); }
.ame__group .ame__name { flex-basis: 110px; }
.ame__name--off { color: rgb(var(--c-muted)); font-weight: 500; }
.ame__label { display: block; line-height: 1.5; overflow-wrap: anywhere; }
.ame__title { display: block; font-family: var(--fd); font-size: 1rem; font-weight: 700; overflow-wrap: anywhere; }
.ame__note { display: block; font-size: 0.8125rem; font-weight: 400; line-height: 1.5; color: rgb(var(--c-muted)); }
.ame__icon { display: grid; flex: none; place-items: center; width: 36px; height: 36px; border-radius: 10px; background: rgb(var(--c-ink) / 0.05); color: rgb(var(--c-text)); }
.ame__icon svg { width: 20px; height: 20px; }
.ame__name--off .ame__icon { opacity: 0.55; }
.ame__tools { display: flex; align-items: center; gap: 2px 4px; margin-inline-start: auto; }
.ame__btn { display: grid; flex: none; place-items: center; width: 44px; height: 44px; border-radius: 12px; color: rgb(var(--c-text)); transition: background-color 0.15s ease; }
.ame__btn svg { width: 18px; height: 18px; }
.ame__btn:hover:not(:disabled), .ame__btn[aria-expanded='true'] { background: rgb(var(--c-ink) / 0.07); color: rgb(var(--c-ink)); }
.ame__btn:disabled { opacity: 0.3; cursor: not-allowed; }
.ame__btn--danger:hover:not(:disabled) { background: rgb(var(--c-danger) / 0.1); color: rgb(var(--c-danger)); }
.ame__to { display: inline-flex; align-items: center; gap: 8px; margin-inline: 4px; font-size: 0.8125rem; color: rgb(var(--c-muted)); white-space: nowrap; }
.ame__to select { width: auto; min-width: 132px; max-width: 190px; min-height: 44px; padding-block: 6px; font-size: 0.875rem; }
.ame__switch { display: inline-flex; min-height: 44px; align-items: center; gap: 8px; padding-inline: 6px 2px; font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-ink)); white-space: nowrap; cursor: pointer; }
.ame__switch input { width: 20px; height: 20px; cursor: pointer; }
.ame__edit { display: grid; gap: 12px 16px; padding: 16px; border-top: 1px solid rgb(var(--c-border)); background: rgb(var(--c-surface)); }
@container (min-width: 560px) { .ame__edit { grid-template-columns: 1fr 1fr; } .ame__edit > :is(p, div) { grid-column: span 2; } }
/* a narrow list (a phone, a tablet, the panel beside its menu): the name with its switch, then the tools that move it */
@container (max-width: 719px) {
  .ame__item .ame__row { display: grid; grid-template-columns: 40px minmax(0, 1fr) auto; grid-template-areas: 'grip name shown' 'tools tools tools'; gap: 0 8px; padding-block: 4px 8px; }
  .ame__item .row-grip { grid-area: grip; }
  .ame__item .ame__name { grid-area: name; }
  .ame__item .ame__switch { grid-area: shown; }
  .ame__item .ame__tools { grid-area: tools; margin-inline-start: 0; }
  .ame__item .ame__to { flex: 0 1 340px; min-width: 0; }
  .ame__item .ame__to select { flex: 1 1 auto; width: 100%; min-width: 0; max-width: none; }
}
/* a phone: the section list keeps room for a whole section name */
@container (max-width: 419px) {
  .ame__icon { display: none; }
  .ame__item .ame__btn { width: 40px; }
  .ame__item .ame__to { margin-inline: 2px; }
  .ame__item .ame__tools .ame__to select { padding-inline: 10px 34px; }
  .ame__to > span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
}
</style>
