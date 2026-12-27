<script setup lang="ts">
/**
 * Admin → content → «القوائم»: the site menus — the header links and the footer link groups. Each link has an Arabic
 * and an English name, a target (a page of the site or an https:// address), a shown / hidden switch and its place in
 * the list; links and groups can be added and removed. Saved on the `navigation` page as meta.nav (other meta kept),
 * read by useSiteNavigation(). "Restore defaults" refills the built-in menus with their current texts.
 */
import type { ContentItem } from '~/types/api'
import {
  DEFAULT_FOOTER, DEFAULT_HEADER, NAV_DEFAULT_LABELS, NAV_LIMITS, NAV_LINK_RE, NAV_MEGA_KEY, NAV_PAGE_SUGGESTIONS,
  type NavGroup, type NavLink,
} from '~/utils/siteNavigation'
import { buttonTarget, buttonsTo, type SiteButtonDef } from '~/utils/siteButtons'
import { confirmDialog, toastApiError, toastError, toastInfo, toastSuccess } from '~/utils/notify'

type EditLink = Required<Pick<NavLink, 'to'>> & { key: string | null; label_ar: string; label_en: string; visible: boolean; uid: number; children: EditLink[] }
type EditGroup = { key: string | null; title_ar: string; title_en: string; visible: boolean; links: EditLink[]; uid: number }

const { t } = useI18n()
const { $i18n } = useNuxtApp()
const api = useApi()
const localePath = useLocalePath()

let seq = 0
const page = ref<ContentItem | null>(null)
const header = ref<EditLink[]>([])
const footer = ref<EditGroup[]>([])
const loading = ref(true)
const saving = ref(false)
const showErrors = ref(false)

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
const fill = (h: NavLink[], f: NavGroup[]) => {
  header.value = h.map(toEditLink)
  footer.value = f.map(toEditGroup)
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
    await buttons.save(show ? buttons.saved.value.filter((k) => !keys.includes(k)) : [...buttons.saved.value, ...keys])
    toastSuccess(t(show ? 'admin.content.menus.buttonsShown' : 'admin.content.menus.buttonsHidden', { n: keys.length }, keys.length))
  } catch (e) { toastApiError(e) } finally { buttonsBusy.value = false }
}

const load = async () => {
  loading.value = true
  try {
    await Promise.all([$i18n.loadLocaleMessages('ar'), $i18n.loadLocaleMessages('en'), buttons.load()])
    const list = (await api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug: 'navigation' })).data
    page.value = list.find((p) => p.slug === 'navigation') ?? null
    const nav = page.value?.meta?.nav
    fill(nav?.header?.length ? nav.header : DEFAULT_HEADER, nav?.footer?.length ? nav.footer : DEFAULT_FOOTER)
    showErrors.value = false
  } catch (e) { toastApiError(e) } finally { loading.value = false }
}
onMounted(load)

// ---------------------------------------------------------------- editing
const move = <T,>(arr: T[], i: number, dir: -1 | 1) => { const j = i + dir; if (j < 0 || j >= arr.length) return; [arr[i], arr[j]] = [arr[j], arr[i]] }
const blankLink = (): EditLink => ({ uid: ++seq, key: null, to: '/', label_ar: '', label_en: '', visible: true, children: [] })
const addChild = (l: EditLink) => (l.children.length >= NAV_LIMITS.children ? toastError(t('admin.content.menus.maxLinks', { n: NAV_LIMITS.children })) : l.children.push(blankLink()))
const addHeaderLink = () => (header.value.length >= NAV_LIMITS.header ? toastError(t('admin.content.menus.maxHeader', { n: NAV_LIMITS.header })) : header.value.push(blankLink()))
const addGroupLink = (g: EditGroup) => (g.links.length >= NAV_LIMITS.links ? toastError(t('admin.content.menus.maxLinks', { n: NAV_LIMITS.links })) : g.links.push(blankLink()))
const addGroup = () => (footer.value.length >= NAV_LIMITS.groups
  ? toastError(t('admin.content.menus.maxGroups', { n: NAV_LIMITS.groups }))
  : footer.value.push({ uid: ++seq, key: null, title_ar: '', title_en: '', visible: true, links: [blankLink()] }))
const removeAt = async <T,>(arr: T[], i: number, name: string) => {
  if (!(await confirmDialog(t('notify.removeTitle'), t('notify.removeText', { name }), t('notify.removeConfirm'), 'danger'))) return
  arr.splice(i, 1)
  toastInfo(t('admin.content.pendingSave', { name }))
}
const restoreDefaults = async () => {
  if (!(await confirmDialog(t('admin.content.menus.resetTitle'), t('admin.content.menus.resetText'), t('admin.content.menus.reset'), 'warning'))) return
  fill(DEFAULT_HEADER, DEFAULT_FOOTER)
  toastInfo(t('admin.content.menus.resetDone'))
}

// ---------------------------------------------------------------- validation (mirrors CmsContentRequest meta.nav)
const linkError = (l: EditLink) => {
  if (!l.label_ar.trim()) return t('admin.content.menus.labelRequired')
  if (l.label_ar.trim().length > NAV_LIMITS.label || l.label_en.trim().length > NAV_LIMITS.label) return t('admin.content.menus.tooLong', { n: NAV_LIMITS.label })
  if (!NAV_LINK_RE.test(l.to.trim())) return t('admin.content.menus.linkInvalid')
  return ''
}
const groupError = (g: EditGroup) => {
  if (!g.title_ar.trim()) return t('admin.content.menus.titleRequired')
  if (g.title_ar.trim().length > NAV_LIMITS.title || g.title_en.trim().length > NAV_LIMITS.title) return t('admin.content.menus.tooLong', { n: NAV_LIMITS.title })
  return g.links.length ? '' : t('admin.content.menus.groupEmpty')
}
const hasErrors = computed(() => !header.value.length || header.value.some((l) => linkError(l) || l.children.some((c) => linkError(c))) || footer.value.some((g) => groupError(g) || g.links.some((l) => linkError(l))))

const pack = (l: EditLink): NavLink => ({ ...(l.key ? { key: l.key } : {}), label_ar: l.label_ar.trim(), label_en: l.label_en.trim() || null, to: l.to.trim(), visible: l.visible, ...(l.children.length ? { children: l.children.map(pack) } : {}) })
const save = async () => {
  showErrors.value = true
  if (hasErrors.value) return toastError(t('admin.content.menus.fixErrors'))
  saving.value = true
  try {
    const nav = {
      header: header.value.map(pack),
      footer: footer.value.map((g) => ({ ...(g.key ? { key: g.key } : {}), title_ar: g.title_ar.trim(), title_en: g.title_en.trim() || null, visible: g.visible, links: g.links.map(pack) })),
    }
    const meta = { ...(page.value?.meta ?? {}), nav }
    if (page.value) await api.patch(`/admin/content/pages/${page.value.id}`, { meta })
    else await api.post('/admin/content/pages', { slug: 'navigation', title_ar: t('admin.content.menus.title'), title_en: 'Site menus', is_published: true, meta })
    toastSuccess(t('notify.updated', { item: t('notify.entities.navigation') }))
    await load()
  } catch (e) { toastApiError(e) } finally { saving.value = false }
}
const linkName = (l: EditLink, i: number) => l.label_ar || `${t('admin.content.menus.link')} ${i + 1}`
</script>

<template>
  <div class="space-y-5">
    <datalist id="nav-pages"><option v-for="p in NAV_PAGE_SUGGESTIONS" :key="p" :value="p" /></datalist>
    <div v-if="loading" class="text-muted">{{ $t('common.loading') }}</div>
    <template v-else>
      <!-- header -->
      <SectionCard :title="$t('admin.content.menus.header')" :sub="$t('admin.content.menus.headerSub', { n: NAV_LIMITS.header })">
        <ol class="space-y-5">
          <li v-for="(l, i) in header" :key="l.uid" class="nav-row" :class="!l.visible && 'nav-row--off'">
            <span class="nav-row__num num" aria-hidden="true">{{ i + 1 }}</span>
            <div class="nav-row__fields">
              <input v-model="l.label_ar" class="input" :class="showErrors && !l.label_ar.trim() && 'input-error'" :maxlength="NAV_LIMITS.label" :aria-label="`${$t('admin.content.menus.labelAr')}: ${i + 1}`" :placeholder="$t('admin.content.menus.labelAr')">
              <input v-model="l.label_en" class="input ltr text-start" dir="ltr" :maxlength="NAV_LIMITS.label" :aria-label="`${$t('admin.content.menus.labelEn')}: ${i + 1}`" :placeholder="$t('admin.content.menus.labelEn')">
              <input v-model="l.to" class="input ltr text-start num" dir="ltr" list="nav-pages" :maxlength="NAV_LIMITS.link" :class="showErrors && !NAV_LINK_RE.test(l.to.trim()) && 'input-error'" :aria-label="`${$t('admin.content.menus.link')}: ${i + 1}`" :placeholder="$t('admin.content.menus.link')">
            </div>
            <label class="nav-row__toggle"><input v-model="l.visible" type="checkbox" class="h-4 w-4 rounded accent-accent"> {{ $t('admin.content.menus.visible') }}</label>
            <div class="nav-row__actions">
              <AppButton size="sm" variant="ghost" icon :disabled="i === 0" :aria-label="`${$t('admin.content.menus.moveUp')}: ${linkName(l, i)}`" @click="move(header, i, -1)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 15l-6-6-6 6" /></svg></AppButton>
              <AppButton size="sm" variant="ghost" icon :disabled="i === header.length - 1" :aria-label="`${$t('admin.content.menus.moveDown')}: ${linkName(l, i)}`" @click="move(header, i, 1)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></AppButton>
              <AppButton size="sm" variant="ghost" icon class="!text-danger hover:!bg-danger/10" :disabled="header.length === 1" :aria-label="`${$t('admin.content.menus.removeLink')}: ${linkName(l, i)}`" @click="removeAt(header, i, linkName(l, i))"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg></AppButton>
            </div>
            <p v-if="showErrors && linkError(l)" class="error-text nav-row__error" role="alert">{{ linkError(l) }}</p>
            <p v-if="restOf(l)" class="nav-row__rest">
              <template v-if="restOf(l)!.shown.length">{{ $t('admin.content.menus.buttonsLeft', { n: restOf(l)!.shown.length }, restOf(l)!.shown.length) }} <button type="button" class="link tap" :disabled="buttonsBusy" @click="switchButtons(restOf(l)!.shown, false)">{{ $t('admin.content.menus.buttonsHide') }}</button></template>
              <template v-else>{{ $t('admin.content.menus.buttonsOff') }} <button type="button" class="link tap" :disabled="buttonsBusy" @click="switchButtons(restOf(l)!.all, true)">{{ $t('admin.content.menus.buttonsShow') }}</button></template>
              <NuxtLink :to="{ query: { tab: 'buttons', to: buttonTargetOf(l) } }" target="_blank" class="link tap">{{ $t('admin.content.menus.buttonsSee') }}</NuxtLink>
            </p>
            <div class="nav-row__children">
              <p class="text-sm text-muted">{{ l.key === NAV_MEGA_KEY ? $t('admin.content.menus.megaHelp') : $t('admin.content.menus.childrenHelp') }}</p>
              <ol v-if="l.children.length" class="mt-2 space-y-2 border-s-2 border-accent/30 ps-3">
                <li v-for="(c, ci) in l.children" :key="c.uid" class="nav-row" :class="!c.visible && 'nav-row--off'">
                  <span class="nav-row__num num" aria-hidden="true">{{ ci + 1 }}</span>
                  <div class="nav-row__fields">
                    <input v-model="c.label_ar" class="input" :class="showErrors && !c.label_ar.trim() && 'input-error'" :maxlength="NAV_LIMITS.label" :aria-label="`${$t('admin.content.menus.labelAr')}: ${l.label_ar} ${ci + 1}`" :placeholder="$t('admin.content.menus.labelAr')">
                    <input v-model="c.label_en" class="input ltr text-start" dir="ltr" :maxlength="NAV_LIMITS.label" :aria-label="`${$t('admin.content.menus.labelEn')}: ${l.label_ar} ${ci + 1}`" :placeholder="$t('admin.content.menus.labelEn')">
                    <input v-model="c.to" class="input ltr text-start num" dir="ltr" list="nav-pages" :maxlength="NAV_LIMITS.link" :class="showErrors && !NAV_LINK_RE.test(c.to.trim()) && 'input-error'" :aria-label="`${$t('admin.content.menus.link')}: ${l.label_ar} ${ci + 1}`" :placeholder="$t('admin.content.menus.link')">
                  </div>
                  <label class="nav-row__toggle"><input v-model="c.visible" type="checkbox" class="h-4 w-4 rounded accent-accent"> {{ $t('admin.content.menus.visible') }}</label>
                  <div class="nav-row__actions">
                    <AppButton size="sm" variant="ghost" icon :disabled="ci === 0" :aria-label="`${$t('admin.content.menus.moveUp')}: ${linkName(c, ci)}`" @click="move(l.children, ci, -1)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 15l-6-6-6 6" /></svg></AppButton>
                    <AppButton size="sm" variant="ghost" icon :disabled="ci === l.children.length - 1" :aria-label="`${$t('admin.content.menus.moveDown')}: ${linkName(c, ci)}`" @click="move(l.children, ci, 1)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></AppButton>
                    <AppButton size="sm" variant="ghost" icon class="!text-danger hover:!bg-danger/10" :aria-label="`${$t('admin.content.menus.removeLink')}: ${linkName(c, ci)}`" @click="removeAt(l.children, ci, linkName(c, ci))"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg></AppButton>
                  </div>
                  <p v-if="showErrors && linkError(c)" class="error-text nav-row__error" role="alert">{{ linkError(c) }}</p>
                  <p v-if="restOf(c)" class="nav-row__rest">
                    <template v-if="restOf(c)!.shown.length">{{ $t('admin.content.menus.buttonsLeft', { n: restOf(c)!.shown.length }, restOf(c)!.shown.length) }} <button type="button" class="link tap" :disabled="buttonsBusy" @click="switchButtons(restOf(c)!.shown, false)">{{ $t('admin.content.menus.buttonsHide') }}</button></template>
                    <template v-else>{{ $t('admin.content.menus.buttonsOff') }} <button type="button" class="link tap" :disabled="buttonsBusy" @click="switchButtons(restOf(c)!.all, true)">{{ $t('admin.content.menus.buttonsShow') }}</button></template>
                    <NuxtLink :to="{ query: { tab: 'buttons', to: buttonTargetOf(c) } }" target="_blank" class="link tap">{{ $t('admin.content.menus.buttonsSee') }}</NuxtLink>
                  </p>
                </li>
              </ol>
              <AppButton class="mt-2" variant="ghost" size="sm" :disabled="l.children.length >= NAV_LIMITS.children" @click="addChild(l)">+ {{ $t('admin.content.menus.addChild') }}</AppButton>
            </div>
          </li>
        </ol>
        <AppButton class="mt-4" variant="outline" size="sm" :disabled="header.length >= NAV_LIMITS.header" @click="addHeaderLink">+ {{ $t('admin.content.menus.addLink') }}</AppButton>
        <p class="help mt-3">{{ $t('admin.content.menus.linkHelp') }}</p>
      </SectionCard>

      <!-- footer groups -->
      <SectionCard :title="$t('admin.content.menus.footer')" :sub="$t('admin.content.menus.footerSub', { groups: NAV_LIMITS.groups, links: NAV_LIMITS.links })">
        <div class="space-y-4">
          <fieldset v-for="(g, gi) in footer" :key="g.uid" class="rounded-2xl border border-border bg-ink/[0.03] p-4" :class="!g.visible && 'opacity-70'">
            <legend class="sr-only">{{ g.title_ar || `${$t('admin.content.menus.group')} ${gi + 1}` }}</legend>
            <div class="flex flex-wrap items-end gap-3">
              <span class="nav-row__num num" aria-hidden="true">{{ String(gi + 1).padStart(2, '0') }}</span>
              <label class="min-w-[12rem] flex-1"><span class="label">{{ $t('admin.content.menus.groupTitleAr') }}</span><input v-model="g.title_ar" class="input" :class="showErrors && !g.title_ar.trim() && 'input-error'" :maxlength="NAV_LIMITS.title"></label>
              <label class="min-w-[12rem] flex-1"><span class="label">{{ $t('admin.content.menus.groupTitleEn') }}</span><input v-model="g.title_en" class="input ltr text-start" dir="ltr" :maxlength="NAV_LIMITS.title"></label>
              <label class="nav-row__toggle pb-2.5"><input v-model="g.visible" type="checkbox" class="h-4 w-4 rounded accent-accent"> {{ $t('admin.content.menus.visible') }}</label>
              <div class="nav-row__actions pb-1">
                <AppButton size="sm" variant="ghost" icon :disabled="gi === 0" :aria-label="`${$t('admin.content.menus.moveUp')}: ${g.title_ar}`" @click="move(footer, gi, -1)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 15l-6-6-6 6" /></svg></AppButton>
                <AppButton size="sm" variant="ghost" icon :disabled="gi === footer.length - 1" :aria-label="`${$t('admin.content.menus.moveDown')}: ${g.title_ar}`" @click="move(footer, gi, 1)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></AppButton>
                <AppButton size="sm" variant="ghost" icon class="!text-danger hover:!bg-danger/10" :aria-label="`${$t('admin.content.menus.removeGroup')}: ${g.title_ar}`" @click="removeAt(footer, gi, g.title_ar || `${$t('admin.content.menus.group')} ${gi + 1}`)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg></AppButton>
              </div>
            </div>
            <p v-if="showErrors && groupError(g)" class="error-text" role="alert">{{ groupError(g) }}</p>
            <ol class="mt-4 space-y-3 border-s-2 border-accent/30 ps-3">
              <li v-for="(l, i) in g.links" :key="l.uid" class="nav-row" :class="!l.visible && 'nav-row--off'">
                <span class="nav-row__num num" aria-hidden="true">{{ i + 1 }}</span>
                <div class="nav-row__fields">
                  <input v-model="l.label_ar" class="input" :class="showErrors && !l.label_ar.trim() && 'input-error'" :maxlength="NAV_LIMITS.label" :aria-label="`${$t('admin.content.menus.labelAr')}: ${g.title_ar} ${i + 1}`" :placeholder="$t('admin.content.menus.labelAr')">
                  <input v-model="l.label_en" class="input ltr text-start" dir="ltr" :maxlength="NAV_LIMITS.label" :aria-label="`${$t('admin.content.menus.labelEn')}: ${g.title_ar} ${i + 1}`" :placeholder="$t('admin.content.menus.labelEn')">
                  <input v-model="l.to" class="input ltr text-start num" dir="ltr" list="nav-pages" :maxlength="NAV_LIMITS.link" :class="showErrors && !NAV_LINK_RE.test(l.to.trim()) && 'input-error'" :aria-label="`${$t('admin.content.menus.link')}: ${g.title_ar} ${i + 1}`" :placeholder="$t('admin.content.menus.link')">
                </div>
                <label class="nav-row__toggle"><input v-model="l.visible" type="checkbox" class="h-4 w-4 rounded accent-accent"> {{ $t('admin.content.menus.visible') }}</label>
                <div class="nav-row__actions">
                  <AppButton size="sm" variant="ghost" icon :disabled="i === 0" :aria-label="`${$t('admin.content.menus.moveUp')}: ${linkName(l, i)}`" @click="move(g.links, i, -1)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 15l-6-6-6 6" /></svg></AppButton>
                  <AppButton size="sm" variant="ghost" icon :disabled="i === g.links.length - 1" :aria-label="`${$t('admin.content.menus.moveDown')}: ${linkName(l, i)}`" @click="move(g.links, i, 1)"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></AppButton>
                  <AppButton size="sm" variant="ghost" icon class="!text-danger hover:!bg-danger/10" :aria-label="`${$t('admin.content.menus.removeLink')}: ${linkName(l, i)}`" @click="removeAt(g.links, i, linkName(l, i))"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg></AppButton>
                </div>
                <p v-if="showErrors && linkError(l)" class="error-text nav-row__error" role="alert">{{ linkError(l) }}</p>
                <p v-if="restOf(l)" class="nav-row__rest">
                  <template v-if="restOf(l)!.shown.length">{{ $t('admin.content.menus.buttonsLeft', { n: restOf(l)!.shown.length }, restOf(l)!.shown.length) }} <button type="button" class="link tap" :disabled="buttonsBusy" @click="switchButtons(restOf(l)!.shown, false)">{{ $t('admin.content.menus.buttonsHide') }}</button></template>
                  <template v-else>{{ $t('admin.content.menus.buttonsOff') }} <button type="button" class="link tap" :disabled="buttonsBusy" @click="switchButtons(restOf(l)!.all, true)">{{ $t('admin.content.menus.buttonsShow') }}</button></template>
                  <NuxtLink :to="{ query: { tab: 'buttons', to: buttonTargetOf(l) } }" target="_blank" class="link tap">{{ $t('admin.content.menus.buttonsSee') }}</NuxtLink>
                </p>
              </li>
            </ol>
            <AppButton class="mt-3" variant="ghost" size="sm" :disabled="g.links.length >= NAV_LIMITS.links" @click="addGroupLink(g)">+ {{ $t('admin.content.menus.addLink') }}</AppButton>
          </fieldset>
        </div>
        <AppButton class="mt-4" variant="outline" size="sm" :disabled="footer.length >= NAV_LIMITS.groups" @click="addGroup">+ {{ $t('admin.content.menus.addGroup') }}</AppButton>
        <p class="help mt-3">{{ $t('admin.content.menus.conditionalNote') }}</p>
      </SectionCard>

      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2">
          <AppButton variant="ghost" @click="restoreDefaults">{{ $t('admin.content.menus.reset') }}</AppButton>
          <AppButton :href="localePath('/')" variant="outline" target="_blank">{{ $t('admin.content.menus.preview') }}</AppButton>
        </div>
        <AppButton :loading="saving" @click="save">{{ $t('common.save') }}</AppButton>
      </div>
    </template>
  </div>
</template>

<style scoped>
.nav-row {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto auto;
  align-items: center;
  gap: 8px 12px;
}
.nav-row__num {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 28px;
  height: 28px;
  border-radius: 999px;
  background: rgb(var(--c-teal-700) / 0.1);
  color: rgb(var(--c-teal-700));
  font: 700 13px var(--fd);
}
.nav-row__fields { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
.nav-row__toggle { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: rgb(var(--c-ink)); white-space: nowrap; cursor: pointer; }
.nav-row__actions { display: flex; gap: 2px; }
.nav-row__error { grid-column: 2 / -1; margin-top: 0; }
.nav-row--off > :not(.nav-row__rest, .nav-row__children) { opacity: 0.6; }
.nav-row__rest { grid-column: 2 / -1; display: flex; flex-wrap: wrap; gap: 2px 14px; font-size: 13.5px; line-height: 1.8; color: rgb(var(--c-ink)); }
.nav-row__children { grid-column: 2 / -1; padding-bottom: 6px; }
@media (max-width: 900px) {
  .nav-row { grid-template-columns: auto minmax(0, 1fr); }
  .nav-row__fields { grid-template-columns: minmax(0, 1fr); }
  .nav-row__toggle, .nav-row__actions { grid-column: 2; }
}
</style>
