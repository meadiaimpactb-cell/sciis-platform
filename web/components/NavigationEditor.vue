<script setup lang="ts">
/**
 * Admin → content → «القوائم»: the site menus — the header links (each may drop a menu of its own) and the footer link
 * groups — drawn like «ترتيب القائمة»: a link is dragged by its handle or moved with the two arrows, in the footer also
 * past a group name into the neighbouring group; the pencil opens its Arabic and English names and the page it opens,
 * and «ظاهر» shows or hides it. Saved on the `navigation` page as meta.nav (other meta kept), read by
 * useSiteNavigation(). "Restore defaults" refills the built-in menus with their current texts.
 */
import type { ContentItem } from '~/types/api'
import {
  DEFAULT_FOOTER, DEFAULT_HEADER, NAV_DEFAULT_LABELS, NAV_LIMITS, NAV_LINK_RE, NAV_MEGA_KEY, NAV_PAGE_SUGGESTIONS,
  type NavEditGroup as EditGroup, type NavEditLink as EditLink, type NavGroup, type NavLink,
} from '~/utils/siteNavigation'
import { buttonTarget, buttonsTo, type SiteButtonDef } from '~/utils/siteButtons'
import { confirmDialog, toastApiError, toastError, toastInfo, toastSuccess } from '~/utils/notify'

/** The footer as one list, read the way the footer itself reads: a group name, then its links. */
type FootRow = { kind: 'group'; g: EditGroup; gi: number } | { kind: 'link'; l: EditLink; g: EditGroup }

const { t, locale } = useI18n()
const { $i18n } = useNuxtApp()
const api = useApi()
const localePath = useLocalePath()
const k = (key: string, named: Record<string, unknown> = {}, count?: number) => (count === undefined ? t(`admin.content.menus.${key}`, named) : t(`admin.content.menus.${key}`, named, count))

let seq = 0
const page = ref<ContentItem | null>(null)
const header = ref<EditLink[]>([])
const footer = ref<EditGroup[]>([])
const loading = ref(true)
const failed = ref(false)
const saving = ref(false)
const showErrors = ref(false)
/** The row whose names are open. */
const editing = ref<number | null>(null)
const said = ref('')
const root = ref<HTMLElement | null>(null)

/** Built-in text of a default link in a given language (both locale files are loaded on mount). */
const builtIn = (key: string | null | undefined, lang: 'ar' | 'en') => (key && NAV_DEFAULT_LABELS[key] ? String(t(NAV_DEFAULT_LABELS[key], {}, { locale: lang })) : '')
const toEditLink = (l: NavLink): EditLink => ({
  uid: ++seq, key: l.key ?? null, to: l.to,
  label_ar: l.label_ar?.trim() || builtIn(l.key, 'ar'), label_en: l.label_en?.trim() || builtIn(l.key, 'en'),
  visible: l.visible !== false, children: (l.children ?? []).map(toEditLink),
})
const toEditGroup = (g: NavGroup): EditGroup => ({
  uid: ++seq, key: g.key ?? null,
  title_ar: g.title_ar?.trim() || builtIn(g.key, 'ar'), title_en: g.title_en?.trim() || builtIn(g.key, 'en'),
  visible: g.visible !== false, links: g.links.map(toEditLink),
})
const pack = (l: EditLink): NavLink => ({ ...(l.key ? { key: l.key } : {}), label_ar: l.label_ar.trim(), label_en: l.label_en.trim() || null, to: l.to.trim(), visible: l.visible, ...(l.children.length ? { children: l.children.map(pack) } : {}) })
const packed = () => ({
  header: header.value.map(pack),
  footer: footer.value.map((g) => ({ ...(g.key ? { key: g.key } : {}), title_ar: g.title_ar.trim(), title_en: g.title_en.trim() || null, visible: g.visible, links: g.links.map(pack) })),
})
const before = ref('')
const now = computed(() => JSON.stringify(packed()))
const dirty = computed(() => !loading.value && !failed.value && now.value !== before.value)
const fill = (h: NavLink[], f: NavGroup[]) => {
  header.value = h.map(toEditLink)
  footer.value = f.map(toEditGroup)
  editing.value = null
}
/** The menus as they are stored: what the visitor sees now. */
const fillSaved = () => {
  const nav = page.value?.meta?.nav
  fill(nav?.header?.length ? nav.header : DEFAULT_HEADER, nav?.footer?.length ? nav.footer : DEFAULT_FOOTER)
  before.value = now.value
  showErrors.value = false
}

// A hidden link leaves the menu only: the pages keep the buttons that open the same page, so offer to hide them too.
const buttons = useSiteButtonsAdmin()
const buttonsBusy = ref(false)
const restOf = (l: EditLink) => {
  if (l.visible) return null
  const all = buttonsTo(l.to.trim())
  return all.length ? { all, shown: all.filter((b) => !buttons.saved.value.includes(b.key)) } : null
}
const buttonTargetOf = (l: EditLink) => buttonTarget(l.to.trim())
const switchButtons = async (list: SiteButtonDef[], show: boolean) => {
  buttonsBusy.value = true
  try {
    const keys = list.map((b) => b.key)
    await buttons.load()
    await buttons.save(show ? buttons.saved.value.filter((x) => !keys.includes(x)) : [...buttons.saved.value, ...keys])
    toastSuccess(k(show ? 'buttonsShown' : 'buttonsHidden', { n: keys.length }, keys.length))
  } catch (e) { toastApiError(e) } finally { buttonsBusy.value = false }
}

const load = async () => {
  loading.value = true
  failed.value = false
  try {
    await Promise.all([$i18n.loadLocaleMessages('ar'), $i18n.loadLocaleMessages('en'), buttons.load()])
    const list = (await api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug: 'navigation' })).data
    page.value = list.find((p) => p.slug === 'navigation') ?? null
    fillSaved()
  } catch (e) { failed.value = true; toastApiError(e) } finally { loading.value = false }
}
onMounted(load)

// ---------------------------------------------------------------- names and places
const pick = (ar: string, en: string) => (locale.value === 'en' ? en.trim() || ar.trim() : ar.trim())
const nameOf = (l: EditLink) => pick(l.label_ar, l.label_en) || k('newLink')
const titleOf = (g: EditGroup) => pick(g.title_ar, g.title_en) || k('newGroup')
const subList = (l: EditLink) => `sub-${l.uid}`
const footRows = computed<FootRow[]>(() => footer.value.flatMap((g, gi): FootRow[] => [{ kind: 'group', g, gi }, ...g.links.map((l): FootRow => ({ kind: 'link', l, g }))]))
const rowOf = (uid: number) => root.value?.querySelector<HTMLElement>(`[data-row="${uid}"]`)
/** A moved row is drawn again: the focus goes back to the control that moved it. */
const focusIn = async (uid: number, ...selectors: string[]) => {
  await nextTick()
  const li = rowOf(uid)
  for (const sel of selectors) { const el = li?.querySelector<HTMLElement>(`:scope > .ord__row ${sel}`); if (el) { el.focus(); return } }
}
const toggle = (uid: number) => { editing.value = editing.value === uid ? null : uid }
const openRow = async (uid: number) => {
  editing.value = uid
  await nextTick()
  const li = rowOf(uid)
  li?.querySelector<HTMLElement>(':scope > .ord__edit input')?.focus({ preventScroll: true })
  li?.scrollIntoView({ block: 'nearest', behavior: 'smooth' })
}

// ---------------------------------------------------------------- moving
const moveIn = (arr: EditLink[], from: number, to: number) => {
  if (to < 0 || to >= arr.length || to === from) return null
  const [l] = arr.splice(from, 1)
  arr.splice(to, 0, l!)
  said.value = k('moved', { name: nameOf(l!), n: to + 1, total: arr.length })
  return l!
}
/** A footer link takes a place in the whole footer; the first row stays a group name, and a full group takes no more. */
const moveFoot = (from: number, to: number) => {
  const list = [...footRows.value]
  const row = list[from]
  if (row?.kind !== 'link') return null
  const at = Math.min(Math.max(to, 1), list.length - 1)
  if (at === from) return null
  list.splice(from, 1)
  list.splice(at, 0, row)
  let g = at
  while (list[g]!.kind !== 'group') g--
  const into = list[g]!.g
  if (into.uid !== row.g.uid && into.links.length >= NAV_LIMITS.links) { void toastError(k('maxLinks', { n: NAV_LIMITS.links })); return null }
  const links = new Map<number, EditLink[]>()
  let cur = into.uid
  for (const r of list) { if (r.kind === 'group') { cur = r.g.uid; links.set(cur, []) } else links.get(cur)!.push(r.l) }
  for (const grp of footer.value) grp.links = links.get(grp.uid) ?? []
  said.value = into.uid === row.g.uid ? k('moved', { name: nameOf(row.l), n: at - g, total: into.links.length }) : k('movedTo', { name: nameOf(row.l), group: titleOf(into), n: at - g })
  return row.l
}
const moveLink = (list: string, from: number, to: number) => {
  if (list === 'footer') return moveFoot(from, to)
  const arr = list === 'header' ? header.value : header.value.find((l) => subList(l) === list)?.children
  return arr ? moveIn(arr, from, to) : null
}
const step = async (list: string, i: number, by: -1 | 1) => {
  const l = moveLink(list, i, i + by)
  if (l) await focusIn(l.uid, `[data-act="${by < 0 ? 'up' : 'down'}"]:not(:disabled)`, '[data-act]:not(:disabled)')
}
const moveGroup = async (gi: number, by: -1 | 1) => {
  const to = gi + by
  const g = footer.value[gi]
  if (!g || to < 0 || to >= footer.value.length) return
  footer.value.splice(gi, 1)
  footer.value.splice(to, 0, g)
  said.value = k('groupMoved', { name: titleOf(g), n: to + 1 })
  await focusIn(g.uid, `[data-act="${by < 0 ? 'up' : 'down'}"]:not(:disabled)`, '[data-act]:not(:disabled)')
}
const { drag, down, move: follow, end: drop, shift, held } = useRowDrag((from, to, list) => { moveLink(list, from, to) })
const onGripKey = async (e: KeyboardEvent, list: string, i: number) => {
  if (drag.value) { if (e.key === 'Escape') { e.preventDefault(); drop(false) } return }
  const to = { ArrowUp: i - 1, ArrowDown: i + 1 }[e.key]
  if (to === undefined) return
  e.preventDefault()
  const l = moveLink(list, i, to)
  if (l) await focusIn(l.uid, '.row-grip')
}

// ---------------------------------------------------------------- adding and removing
const blankLink = (): EditLink => ({ uid: ++seq, key: null, to: '/', label_ar: '', label_en: '', visible: true, children: [] })
const addTo = (arr: EditLink[], max: number, full: string) => {
  if (arr.length >= max) return void toastError(k(full, { n: max }))
  const l = blankLink()
  arr.push(l)
  void openRow(l.uid)
}
const addHeaderLink = () => addTo(header.value, NAV_LIMITS.header, 'maxHeader')
const addChild = (l: EditLink) => addTo(l.children, NAV_LIMITS.children, 'maxLinks')
const addGroupLink = (g: EditGroup) => addTo(g.links, NAV_LIMITS.links, 'maxLinks')
const addGroup = () => {
  if (footer.value.length >= NAV_LIMITS.groups) return void toastError(k('maxGroups', { n: NAV_LIMITS.groups }))
  const g: EditGroup = { uid: ++seq, key: null, title_ar: '', title_en: '', visible: true, links: [blankLink()] }
  footer.value.push(g)
  void openRow(g.uid)
}
const removeAt = async <T extends { uid: number }>(arr: T[], row: T, name: string) => {
  if (!(await confirmDialog(t('notify.removeTitle'), t('notify.removeText', { name }), t('notify.removeConfirm'), 'danger'))) return
  const i = arr.findIndex((x) => x.uid === row.uid)
  if (i >= 0) arr.splice(i, 1)
  toastInfo(t('admin.content.pendingSave', { name }))
}
const restoreDefaults = async () => {
  if (!(await confirmDialog(k('resetTitle'), k('resetText'), k('reset'), 'warning'))) return
  fill(DEFAULT_HEADER, DEFAULT_FOOTER)
  toastInfo(k('resetDone'))
}

// ---------------------------------------------------------------- validation (mirrors CmsContentRequest meta.nav)
const linkError = (l: EditLink) => {
  if (!l.label_ar.trim()) return k('labelRequired')
  if (l.label_ar.trim().length > NAV_LIMITS.label || l.label_en.trim().length > NAV_LIMITS.label) return k('tooLong', { n: NAV_LIMITS.label })
  if (!NAV_LINK_RE.test(l.to.trim())) return k('linkInvalid')
  return ''
}
const titleError = (g: EditGroup) => {
  if (!g.title_ar.trim()) return k('titleRequired')
  return g.title_ar.trim().length > NAV_LIMITS.title || g.title_en.trim().length > NAV_LIMITS.title ? k('tooLong', { n: NAV_LIMITS.title }) : ''
}
const groupError = (g: EditGroup) => titleError(g) || (g.links.length ? '' : k('groupEmpty'))
/** The first row with something to correct, so its fields can be opened. */
const firstWrong = () => {
  for (const l of header.value) { if (linkError(l)) return l.uid; for (const c of l.children) if (linkError(c)) return c.uid }
  for (const g of footer.value) { if (titleError(g)) return g.uid; for (const l of g.links) if (linkError(l)) return l.uid }
  return null
}
const hasErrors = computed(() => !header.value.length || firstWrong() !== null || footer.value.some((g) => groupError(g)))

const save = async () => {
  showErrors.value = true
  if (hasErrors.value) {
    const wrong = firstWrong()
    if (wrong !== null) void openRow(wrong)
    return toastError(k('fixErrors'))
  }
  saving.value = true
  try {
    const sent = now.value
    const meta = { ...(page.value?.meta ?? {}), nav: packed() }
    const r = page.value
      ? await api.patch<{ data: ContentItem }>(`/admin/content/pages/${page.value.id}`, { meta })
      : await api.post<{ data: ContentItem }>('/admin/content/pages', { slug: 'navigation', title_ar: k('title'), title_en: 'Site menus', is_published: true, meta })
    page.value = r.data
    before.value = sent
    showErrors.value = false
    toastSuccess(t('notify.updated', { item: t('notify.entities.navigation') }))
  } catch (e) { toastApiError(e) } finally { saving.value = false }
}

const mayLeave = async () => !dirty.value || confirmDialog(t('admin.content.page.leaveTitle'), t('admin.content.page.leaveText', { page: k('title') }), t('admin.content.page.leaveYes'), 'warning')
onBeforeRouteLeave(mayLeave)
onBeforeRouteUpdate(async (to, from) => to.query.tab === from.query.tab || mayLeave())
useEventListener('beforeunload', (e: BeforeUnloadEvent) => { if (dirty.value) e.preventDefault() })
</script>

<template>
  <div ref="root" class="nav space-y-5">
    <datalist id="nav-pages"><option v-for="p in NAV_PAGE_SUGGESTIONS" :key="p" :value="p" /></datalist>
    <div v-if="loading" class="card space-y-3 p-6" role="status" :aria-label="$t('common.loading')"><span v-for="n in 6" :key="n" class="skeleton block h-12" /></div>
    <EmptyState v-else-if="failed" icon="alert" :title="$t('directory.error.title')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <template v-else>
      <!-- header -->
      <SectionCard :title="k('header')" :sub="k('headerSub', { n: NAV_LIMITS.header })">
        <p class="max-w-[70ch] text-sm leading-7 text-t2">{{ k('how') }}</p>
        <ol class="ord row-drag mt-4" :class="drag?.list === 'header' && 'row-drag--live'">
          <li v-for="(l, i) in header" :key="l.uid" class="ord__item" :class="held(i, 'header') && 'row-drag__held'" :style="shift(i, 'header')" :data-row="l.uid">
            <NavLinkRow
              :link="l" :first="i === 0" :last="i === header.length - 1" :open="editing === l.uid" :error="showErrors ? linkError(l) : ''" :keep="header.length === 1"
              :note="l.children.length ? k('dropdown', { n: l.children.length }, l.children.length) : ''" :rest="restOf(l)" :rest-to="buttonTargetOf(l)" :busy="buttonsBusy"
              @move="step('header', i, $event)" @toggle="toggle(l.uid)" @remove="removeAt(header, l, nameOf(l))" @buttons="switchButtons"
            >
              <template #grip><RowGrip :aria-label="k('drag', { name: nameOf(l) })" @pointerdown="down($event, i, 'header')" @pointermove="follow" @pointerup="drop(true)" @pointercancel="drop(false)" @keydown="onGripKey($event, 'header', i)" /></template>
              <template v-if="!l.children.length" #panel>
                <div class="nav__more">
                  <p class="help !mt-0">{{ k('childrenHelp') }}</p>
                  <AppButton variant="ghost" @click="addChild(l)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>{{ k('addChild') }}</AppButton>
                </div>
              </template>
            </NavLinkRow>

            <!-- the menu that drops from it -->
            <div v-if="l.children.length" class="nav__sub">
              <p class="nav__subhead">{{ l.key === NAV_MEGA_KEY ? k('megaHelp') : k('subTitle', { name: nameOf(l) }) }}</p>
              <ol class="ord row-drag" :class="drag?.list === subList(l) && 'row-drag--live'">
                <li v-for="(c, ci) in l.children" :key="c.uid" class="ord__item" :class="held(ci, subList(l)) && 'row-drag__held'" :style="shift(ci, subList(l))" :data-row="c.uid">
                  <NavLinkRow
                    :link="c" :first="ci === 0" :last="ci === l.children.length - 1" :open="editing === c.uid" :error="showErrors ? linkError(c) : ''" :rest="restOf(c)" :rest-to="buttonTargetOf(c)" :busy="buttonsBusy"
                    @move="step(subList(l), ci, $event)" @toggle="toggle(c.uid)" @remove="removeAt(l.children, c, nameOf(c))" @buttons="switchButtons"
                  >
                    <template #grip><RowGrip :aria-label="k('drag', { name: nameOf(c) })" @pointerdown="down($event, ci, subList(l))" @pointermove="follow" @pointerup="drop(true)" @pointercancel="drop(false)" @keydown="onGripKey($event, subList(l), ci)" /></template>
                  </NavLinkRow>
                </li>
              </ol>
              <AppButton class="mt-2" variant="ghost" :disabled="l.children.length >= NAV_LIMITS.children" @click="addChild(l)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>{{ k('addChild') }}</AppButton>
            </div>
          </li>
        </ol>
        <AppButton class="mt-4" variant="secondary" :disabled="header.length >= NAV_LIMITS.header" @click="addHeaderLink"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>{{ k('addLink') }}</AppButton>
      </SectionCard>

      <!-- footer groups -->
      <SectionCard :title="k('footer')" :sub="k('footerSub', { groups: NAV_LIMITS.groups, links: NAV_LIMITS.links })">
        <ol class="ord row-drag" :class="drag?.list === 'footer' && 'row-drag--live'">
          <li v-for="(r, i) in footRows" :key="r.kind === 'group' ? r.g.uid : r.l.uid" :class="[r.kind === 'group' ? 'ord__head' : 'ord__item', held(i, 'footer') && 'row-drag__held']" :style="shift(i, 'footer')" :data-row="r.kind === 'group' ? r.g.uid : r.l.uid">
            <template v-if="r.kind === 'group'">
              <div class="ord__row">
                <div class="ord__name" :class="!r.g.visible && 'ord__name--off'">
                  <span class="min-w-0"><span class="ord__title">{{ titleOf(r.g) }}</span><span class="ord__note">{{ [k('count', { n: r.g.links.length }, r.g.links.length), r.g.visible ? '' : k('hidden')].filter(Boolean).join($t('common.listSep')) }}</span></span>
                </div>
                <div class="ord__tools">
                  <RowArrows :first="r.gi === 0" :last="r.gi === footer.length - 1" :up="k('groupUp', { name: titleOf(r.g) })" :down="k('groupDown', { name: titleOf(r.g) })" @move="moveGroup(r.gi, $event)" />
                  <button type="button" class="ord__btn kbd-focus" data-act="add" :disabled="r.g.links.length >= NAV_LIMITS.links" :aria-label="k('addLinkTo', { name: titleOf(r.g) })" @click="addGroupLink(r.g)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg></button>
                  <button type="button" class="ord__btn kbd-focus" data-act="edit" :aria-expanded="editing === r.g.uid" :aria-controls="`nav-g-${r.g.uid}`" :aria-label="k('editGroup', { name: titleOf(r.g) })" @click="toggle(r.g.uid)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16v4zM13 7l4 4" /></svg></button>
                  <button type="button" class="ord__btn ord__btn--danger kbd-focus" data-act="remove" :aria-label="k('removeGroupNamed', { name: titleOf(r.g) })" @click="removeAt(footer, r.g, titleOf(r.g))"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13M10 11v6M14 11v6" /></svg></button>
                </div>
                <label class="ord__switch"><input v-model="r.g.visible" type="checkbox" class="rounded accent-accent" :aria-label="k('showGroup', { name: titleOf(r.g) })">{{ k('visible') }}</label>
              </div>
              <p v-if="showErrors && groupError(r.g)" class="error-text nav__line" role="alert">{{ groupError(r.g) }}</p>
              <div v-if="editing === r.g.uid" :id="`nav-g-${r.g.uid}`" class="ord__edit">
                <label class="block">
                  <span class="label">{{ k('groupTitleAr') }}</span>
                  <input v-model="r.g.title_ar" class="input" type="text" dir="rtl" lang="ar" :class="showErrors && !r.g.title_ar.trim() && 'input-error'" :maxlength="NAV_LIMITS.title" @keydown.enter.prevent="editing = null">
                </label>
                <label class="block">
                  <span class="label">{{ k('groupTitleEn') }}</span>
                  <input v-model="r.g.title_en" class="input ltr text-start" type="text" dir="ltr" lang="en" :maxlength="NAV_LIMITS.title" @keydown.enter.prevent="editing = null">
                </label>
                <div><AppButton variant="secondary" @click="editing = null">{{ k('done') }}</AppButton></div>
              </div>
            </template>
            <NavLinkRow
              v-else :link="r.l" :first="i <= 1" :last="i === footRows.length - 1" :open="editing === r.l.uid" :error="showErrors ? linkError(r.l) : ''" :rest="restOf(r.l)" :rest-to="buttonTargetOf(r.l)" :busy="buttonsBusy"
              @move="step('footer', i, $event)" @toggle="toggle(r.l.uid)" @remove="removeAt(r.g.links, r.l, nameOf(r.l))" @buttons="switchButtons"
            >
              <template #grip><RowGrip :aria-label="k('drag', { name: nameOf(r.l) })" @pointerdown="down($event, i, 'footer')" @pointermove="follow" @pointerup="drop(true)" @pointercancel="drop(false)" @keydown="onGripKey($event, 'footer', i)" /></template>
            </NavLinkRow>
          </li>
        </ol>
        <AppButton class="mt-4" variant="secondary" :disabled="footer.length >= NAV_LIMITS.groups" @click="addGroup"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>{{ k('addGroup') }}</AppButton>
        <p class="help mt-3">{{ k('conditionalNote') }}</p>
      </SectionCard>

      <div class="flex flex-wrap gap-2">
        <AppButton variant="ghost" @click="restoreDefaults">{{ k('reset') }}</AppButton>
        <AppButton :href="localePath('/')" variant="outline" target="_blank">{{ k('preview') }}</AppButton>
      </div>

      <p class="sr-only" aria-live="polite">{{ said }}</p>

      <div class="sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-surface p-3 ps-5 shadow-card">
        <p class="text-sm" :class="dirty ? 'font-semibold text-ink' : 'text-muted'" role="status">{{ dirty ? k('unsaved') : $t('admin.content.buttons.allSaved') }}</p>
        <span class="flex gap-2"><AppButton v-if="dirty" variant="ghost" @click="fillSaved">{{ $t('common.cancel') }}</AppButton><AppButton :disabled="!dirty" :loading="saving" @click="save">{{ $t('common.save') }}</AppButton></span>
      </div>
    </template>
  </div>
</template>

<style scoped>
/* whatever takes the focus stays clear of the save bar and of the panel's top bar */
.nav :deep(:is(button, input, select)) { scroll-margin-block: 96px; }
/* the menu that drops from a header link sits inside its row, under its name */
.nav__sub { margin: 0 12px 12px; margin-inline-start: 46px; }
.nav__subhead { margin-bottom: 8px; font-size: 0.8125rem; line-height: 1.7; color: rgb(var(--c-muted)); }
.nav__more { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 16px; padding-top: 12px; border-top: 1px dashed rgb(var(--c-border)); }
.nav__line { margin: 0; padding: 0 16px 10px; }
@container (max-width: 559px) { .nav__sub { margin-inline-start: 12px; } }
</style>
