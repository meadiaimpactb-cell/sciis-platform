<script setup lang="ts">
/**
 * Admin → content → «مشاريعنا»: the showcase of the group's projects. Two switches (the page, the home page section), the
 * list in the order visitors see (dragged by its handle with a mouse or a finger, moved with the arrow keys or the two
 * buttons; saved by itself), show/hide and home page per project, and the project's form with a live preview.
 */
import { z, type ZodType } from 'zod'
import type { ContentImage, PortfolioProject, PortfolioProjectEdit } from '~/types/api'
import { imageFileError, optionalText, optionalUrl, RULES, vmsg, withProtocol } from '~/utils/validation'
import { parseApiError } from '~/utils/apiError'
import { contentLink } from '~/utils/adminContent'
import { LogoError, prepareLogo } from '~/utils/logoImage'
import { confirmDialog, toastApiError, toastError, toastSuccess } from '~/utils/notify'

interface Meta { home_limit: number; page_open: boolean; home_open: boolean }
const { t } = useI18n()
const api = useApi()
const localePath = useLocalePath()
const k = (key: string, params: Record<string, unknown> = {}) => t(`admin.content.portfolio.${key}`, params)

const items = ref<PortfolioProjectEdit[] | null>(null)
const meta = ref<Meta>({ home_limit: 6, page_open: true, home_open: true })
const failed = ref(false)
const said = ref('')
const load = async () => {
  failed.value = false
  try {
    const r = await api.get<{ data: PortfolioProjectEdit[]; meta: Meta }>('/admin/portfolio')
    items.value = r.data
    meta.value = r.meta
  } catch { failed.value = true }
}
onMounted(load)
const list = computed(() => items.value ?? [])
const visibleCount = computed(() => list.value.filter((p) => p.is_visible).length)
/** What the home page can show, in order; those past the limit stay off it. */
const chosen = computed(() => list.value.filter((p) => p.is_visible && p.is_featured).map((p) => p.id))
const noRoom = (p: PortfolioProjectEdit) => chosen.value.indexOf(p.id) >= meta.value.home_limit

// ---------------------------------------------------------------- where the projects show
const switching = ref(false)
const setDisplay = async (key: 'page_open' | 'home_open', ev: Event) => {
  const box = ev.target as HTMLInputElement
  const on = box.checked
  const back = () => { box.checked = meta.value[key] }
  if (key === 'page_open') {
    const s = on ? 'On' : 'Off'
    if (!(await confirmDialog(k(`page${s}Title`), k(`page${s}Text`), k(`page${s}Yes`), on ? 'primary' : 'warning'))) return back()
  }
  switching.value = true
  try {
    await api.put('/admin/settings', { settings: { [key === 'page_open' ? 'modules.portfolio' : 'modules.portfolio_home']: on } })
    meta.value[key] = on
    void toastSuccess(k('displaySaved'))
  } catch (e) { back(); void toastApiError(e) } finally { switching.value = false }
}

// ---------------------------------------------------------------- order: saved by itself, one request at a time
let timer: ReturnType<typeof setTimeout> | undefined
let sending = false
let again = false
const sendOrder = async () => {
  timer = undefined
  if (sending) { again = true; return }
  sending = true
  try {
    await api.put('/admin/portfolio/order', { ids: list.value.map((p) => p.id) })
    if (!again && !timer) void toastSuccess(k('orderSaved'))
  } catch (e) {
    again = false
    void toastApiError(e)
    await load()
  } finally {
    sending = false
    if (again) { again = false; void sendOrder() }
  }
}
const saveOrder = (wait = 0) => { clearTimeout(timer); timer = setTimeout(sendOrder, wait) }
onBeforeUnmount(() => { if (timer) { clearTimeout(timer); void sendOrder() } })

const rowsEl = ref<HTMLElement | null>(null)
const moveTo = (from: number, to: number, wait: number) => {
  const arr = [...list.value]
  if (from === to || to < 0 || to >= arr.length) return false
  const [p] = arr.splice(from, 1)
  arr.splice(to, 0, p!)
  items.value = arr
  said.value = k('moved', { name: p!.name_ar, n: to + 1, total: arr.length })
  saveOrder(wait)
  return true
}
/** The two buttons: focus stays on the one pressed, or goes to the handle when the row reached the end of the list. */
const step = async (from: number, by: -1 | 1) => {
  if (!moveTo(from, from + by, 700)) return
  await nextTick()
  const row = rowsEl.value?.children[from + by]
  const btn = row?.querySelectorAll<HTMLButtonElement>('.pf__acts button')[by < 0 ? 0 : 1]
  ;(btn && !btn.disabled ? btn : row?.querySelector<HTMLElement>('.pf__grip'))?.focus({ preventScroll: true })
}
const onGripKey = async (e: KeyboardEvent, i: number) => {
  if (drag.value) { if (e.key === 'Escape') { e.preventDefault(); endDrag(false) } return }
  const to = { ArrowUp: i - 1, ArrowDown: i + 1, Home: 0, End: list.value.length - 1 }[e.key]
  if (to === undefined) return
  e.preventDefault()
  if (!moveTo(i, to, 700)) return
  await nextTick()
  const grip = rowsEl.value?.children[to]?.querySelector<HTMLElement>('.pf__grip')
  grip?.focus({ preventScroll: true })
  grip?.closest('li')?.scrollIntoView({ block: 'nearest' })
}

// dragging: the row follows the pointer, the others make room, and the page scrolls by itself near its edges
interface Drag { from: number; to: number; dy: number; h: number }
const drag = ref<Drag | null>(null)
let boxes: { top: number; h: number }[] = []
let startY = 0
let pointerY = 0
let frame = 0
let grip: { el: HTMLElement; id: number } | null = null
const follow = () => {
  const d = drag.value
  if (!d) return
  const me = boxes[d.from]!
  const last = boxes[boxes.length - 1]!
  d.dy = Math.min(Math.max(pointerY + window.scrollY - startY, boxes[0]!.top - me.top), last.top + last.h - me.top - me.h)
  const top = me.top + d.dy
  let to = d.from
  while (to < boxes.length - 1 && top + me.h > boxes[to + 1]!.top + boxes[to + 1]!.h / 2) to++
  if (to === d.from) while (to > 0 && top < boxes[to - 1]!.top + boxes[to - 1]!.h / 2) to--
  d.to = to
}
const tick = () => {
  if (!drag.value) return
  const above = 130 - pointerY
  const below = pointerY - (window.innerHeight - 90)
  const by = above > 0 ? -Math.min(18, above / 5) : below > 0 ? Math.min(18, below / 5) : 0
  if (by) { window.scrollBy({ top: by, behavior: 'instant' }); follow() }
  frame = requestAnimationFrame(tick)
}
const onGripDown = (e: PointerEvent, i: number) => {
  if (e.button !== 0 || drag.value || !rowsEl.value) return
  const el = e.currentTarget as HTMLElement
  boxes = [...rowsEl.value.children].map((row) => { const r = row.getBoundingClientRect(); return { top: r.top + window.scrollY, h: r.height } })
  pointerY = e.clientY
  startY = e.clientY + window.scrollY
  grip = { el, id: e.pointerId }
  el.setPointerCapture(e.pointerId)
  drag.value = { from: i, to: i, dy: 0, h: boxes[i]!.h }
  frame = requestAnimationFrame(tick)
}
const onGripMove = (e: PointerEvent) => { if (drag.value && e.pointerId === grip?.id) { pointerY = e.clientY; follow() } }
function endDrag(keep: boolean) {
  const d = drag.value
  cancelAnimationFrame(frame)
  if (grip?.el.hasPointerCapture(grip.id)) grip.el.releasePointerCapture(grip.id)
  grip = null
  drag.value = null
  if (d && keep) moveTo(d.from, d.to, 0)
}
onBeforeUnmount(() => cancelAnimationFrame(frame))
const shift = (i: number) => {
  const d = drag.value
  if (!d) return undefined
  if (i === d.from) return { transform: `translate3d(0, ${d.dy}px, 0)` }
  if (i > d.from && i <= d.to) return { transform: `translate3d(0, ${-d.h}px, 0)` }
  if (i < d.from && i >= d.to) return { transform: `translate3d(0, ${d.h}px, 0)` }
  return undefined
}

// ---------------------------------------------------------------- show / hide, home page, delete
const busy = ref(new Set<number>())
const toggle = async (p: PortfolioProjectEdit, field: 'is_visible' | 'is_featured', ev: Event) => {
  const on = (ev.target as HTMLInputElement).checked
  busy.value.add(p.id)
  p[field] = on
  try {
    await api.patch(`/admin/portfolio/${p.id}`, { [field]: on })
    void toastSuccess(k(field === 'is_visible' ? (on ? 'shownNow' : 'hiddenNow') : (on ? 'homeOn' : 'homeOff'), { name: p.name_ar }))
  } catch (e) {
    p[field] = !on
    ;(ev.target as HTMLInputElement).checked = !on
    void toastApiError(e)
  } finally { busy.value.delete(p.id) }
}
const remove = async (p: PortfolioProjectEdit) => {
  if (!(await confirmDialog(k('deleteTitle', { name: p.name_ar }), k('deleteText'), k('deleteYes'), 'danger'))) return
  try {
    await api.del(`/admin/portfolio/${p.id}`)
    items.value = list.value.filter((x) => x.id !== p.id)
    void toastSuccess(k('deleted', { name: p.name_ar }))
  } catch (e) { void toastApiError(e) }
}

// ---------------------------------------------------------------- the project's form
const blank = () => ({
  name_ar: '', name_en: '', summary_ar: '', summary_en: '', description_ar: '', description_en: '', sector_ar: '', sector_en: '',
  url: '', brand_color: '', is_visible: true, is_featured: false, is_soon: false, logo: null as ContentImage | null, cover: null as ContentImage | null,
})
type Model = ReturnType<typeof blank>
const SUMMARY_MAX = 300
const DESCRIPTION_MAX = 2000
const schema = z.object({
  name_ar: optionalText(RULES.titleMax).superRefine((v, ctx) => { if (!v?.trim()) ctx.addIssue({ code: 'custom', message: vmsg('requiredNamed', { field: k('form.nameAr') }) }) }),
  name_en: optionalText(RULES.titleMax),
  summary_ar: optionalText(SUMMARY_MAX), summary_en: optionalText(SUMMARY_MAX),
  description_ar: optionalText(DESCRIPTION_MAX), description_en: optionalText(DESCRIPTION_MAX),
  sector_ar: optionalText(RULES.cmsSectorMax), sector_en: optionalText(RULES.cmsSectorMax),
  url: optionalUrl(RULES.cmsUrlMax, true),
  brand_color: z.string(), is_visible: z.boolean(), is_featured: z.boolean(), is_soon: z.boolean(), logo: z.unknown(), cover: z.unknown(),
})
const pform = useZodForm(schema as unknown as ZodType<Model>, blank(), { aliases: { 'logo.url': 'logo', 'cover.url': 'cover' } })
const form = pform.values
const err = computed(() => pform.errors.value)
const open = ref(false)
const editing = ref<PortfolioProjectEdit | null>(null)
let stored = ''
const start = (p: PortfolioProjectEdit | null) => {
  editing.value = p
  const empty = blank()
  pform.reset(p ? Object.fromEntries(Object.keys(empty).map((key) => [key, p[key as keyof Model] ?? empty[key as keyof Model]])) as Model : undefined)
  stored = JSON.stringify(form)
  open.value = true
}
let asking = false
const close = async () => {
  if (asking) return
  if (JSON.stringify(form) !== stored) {
    asking = true
    const leave = await confirmDialog(k('form.leaveTitle'), k('form.leaveText'), k('form.leaveYes'), 'warning')
    asking = false
    if (!leave) return
  }
  open.value = false
}
/** The stored address is always a secure one, however it was typed. */
const secureUrl = (v: string) => withProtocol(v)?.replace(/^http:/i, 'https:') ?? null
const sectors = computed(() => [...new Map(list.value.filter((p) => p.sector_ar).map((p) => [p.sector_ar!, p.sector_en ?? ''])).entries()])
const sectorsId = `pf-sectors-${useId()}`
const onSector = () => { const known = sectors.value.find(([ar]) => ar === form.sector_ar.trim()); if (known?.[1]) form.sector_en = known[1] }
const save = () => pform.submit(async (v) => {
  const body = { ...v, url: secureUrl(v.url), brand_color: v.brand_color || null }
  const name = v.name_ar.trim()
  if (editing.value) {
    const { data } = await api.patch<{ data: PortfolioProjectEdit }>(`/admin/portfolio/${editing.value.id}`, body)
    items.value = list.value.map((p) => (p.id === data.id ? data : p))
    void toastSuccess(k('form.saved', { name }))
  } else {
    const { data } = await api.post<{ data: PortfolioProjectEdit }>('/admin/portfolio', body)
    items.value = [...list.value, data]
    void toastSuccess(k('form.added', { name }))
  }
  open.value = false
})

const uploading = ref<'logo' | 'cover' | null>(null)
const upload = async (which: 'logo' | 'cover', picked: File) => {
  const problem = imageFileError(picked, RULES.cmsImageMaxMb, RULES.avatarMime)
  if (problem) return void toastError(problem)
  uploading.value = which
  try {
    let file = picked
    let color: string | null = null
    if (which === 'logo') ({ file, color } = await prepareLogo(picked))
    const fd = new FormData()
    fd.append('file', file)
    form[which] = (await api.post<{ data: ContentImage }>('/admin/content/media', fd)).data
    if (color) form.brand_color = color
  } catch (e) {
    if (e instanceof LogoError) void toastError(k(e.reason === 'white' ? 'form.logoWhite' : 'form.logoFailed'))
    else void toastError(Object.values(parseApiError(e).errors)[0] ?? t('notify.uploadFailed'))
  } finally { uploading.value = null }
}
const onPick = (which: 'logo' | 'cover', ev: Event) => {
  const input = ev.target as HTMLInputElement
  const f = input.files?.[0]
  input.value = ''
  if (f) void upload(which, f)
}
const preview = computed<PortfolioProject>(() => {
  const url = form.is_soon ? null : secureUrl(form.url)
  return {
    id: 0, slug: '', name: form.name_ar || k('form.nameAr'), summary: form.summary_ar || null, description: form.description_ar || null, sector: form.sector_ar || null,
    url, host: url ? url.replace(/^https:\/\/(www\.)?/i, '').replace(/[?#].*$/, '').replace(/\/+$/, '') : null, logo: form.logo, cover: form.cover, brand_color: form.brand_color || null,
    is_featured: form.is_featured, is_soon: form.is_soon,
  }
})
</script>

<template>
  <EmptyState v-if="failed" icon="alert" :title="$t('directory.error.title')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
  <div v-else-if="!items" class="space-y-5" aria-busy="true"><span class="skeleton block h-40 rounded-2xl" /><span class="skeleton block h-96 rounded-2xl" /></div>
  <div v-else class="space-y-6">
    <SectionCard :title="k('display')" :sub="k('displaySub')">
      <label class="pf__switch"><input type="checkbox" :checked="meta.page_open" :disabled="switching" @change="setDisplay('page_open', $event)">{{ k('pageOpen') }}</label>
      <label class="pf__switch" :class="!meta.page_open && 'opacity-60'"><input type="checkbox" :checked="meta.home_open" :disabled="switching || !meta.page_open" @change="setDisplay('home_open', $event)">{{ k('homeOpen') }}</label>
      <div class="mt-2 flex flex-wrap gap-x-6 text-sm">
        <NuxtLink v-if="meta.page_open" :to="localePath('/portfolio')" target="_blank" class="link inline-flex min-h-11 items-center">{{ k('view') }}</NuxtLink>
        <NuxtLink :to="contentLink('sections', 'portfolio')" class="link inline-flex min-h-11 items-center">{{ k('editCopy') }}</NuxtLink>
        <NuxtLink :to="contentLink('sections')" class="link inline-flex min-h-11 items-center">{{ k('editHomeCopy') }}</NuxtLink>
      </div>
    </SectionCard>

    <SectionCard :title="k('list')" :sub="k('listSub')">
      <template v-if="list.length">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <p class="flex flex-wrap gap-x-5 gap-y-1 text-sm text-t2"><span>{{ k('counts', { visible: visibleCount, total: list.length }) }}</span><span>{{ k('homeCount', { n: Math.min(chosen.length, meta.home_limit), max: meta.home_limit }) }}</span></p>
          <AppButton @click="start(null)">{{ k('add') }}</AppButton>
        </div>
        <InlineAlert v-if="chosen.length > meta.home_limit" tone="info" class="mt-4">{{ k('homeFull', { max: meta.home_limit }) }}</InlineAlert>
        <ol ref="rowsEl" class="pf" :class="drag && 'pf--live'">
          <li v-for="(p, i) in list" :key="p.id" class="pf__row" :class="[drag?.from === i && 'pf__row--held', !p.is_visible && 'pf__row--off']" :style="shift(i)">
            <button type="button" class="pf__grip kbd-focus" data-no-tip :aria-label="k('drag', { name: p.name_ar })" @pointerdown="onGripDown($event, i)" @pointermove="onGripMove" @pointerup="endDrag(true)" @pointercancel="endDrag(false)" @keydown="onGripKey($event, i)" @contextmenu.prevent>
              <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle v-for="n in 6" :key="n" :cx="n % 2 ? 9 : 15" :cy="6 + Math.floor((n - 1) / 2) * 6" r="1.6" /></svg>
            </button>
            <PortfolioLogo :name="p.name_ar" :logo="p.logo" class="pf__logo" />
            <div class="pf__id">
              <p class="pf__name">{{ p.name_ar }}</p>
              <p class="pf__host"><span v-if="p.is_soon" class="text-sand-text">{{ $t('portfolio.soon') }}</span><a v-else-if="p.url" :href="p.url" target="_blank" rel="noopener" class="kbd-focus hover:underline"><bdi class="ltr">{{ p.host }}</bdi></a><template v-else>{{ k('noSite') }}</template></p>
            </div>
            <div class="pf__marks">
              <label class="pf__mark"><input type="checkbox" :checked="p.is_visible" :disabled="busy.has(p.id)" :aria-label="k('visibleOf', { name: p.name_ar })" @change="toggle(p, 'is_visible', $event)">{{ k('visible') }}</label>
              <label class="pf__mark"><input type="checkbox" :checked="p.is_featured" :disabled="busy.has(p.id) || !p.is_visible" :aria-label="k('homeOf', { name: p.name_ar })" @change="toggle(p, 'is_featured', $event)"><span>{{ k('home') }}<small v-if="noRoom(p)" class="block text-xs text-muted">{{ k('homeNoRoom') }}</small></span></label>
            </div>
            <div class="pf__acts">
              <button type="button" class="icon-btn" :disabled="i === 0" :aria-label="k('up', { name: p.name_ar })" @click="step(i, -1)"><UiIcon name="chevron-up" /></button>
              <button type="button" class="icon-btn" :disabled="i === list.length - 1" :aria-label="k('down', { name: p.name_ar })" @click="step(i, 1)"><UiIcon name="chevron-down" /></button>
              <button type="button" class="icon-btn" :aria-label="k('editOf', { name: p.name_ar })" @click="start(p)"><UiIcon name="pencil" /></button>
              <button type="button" class="icon-btn hover:!text-danger" :aria-label="k('deleteOf', { name: p.name_ar })" @click="remove(p)"><UiIcon name="trash" /></button>
            </div>
          </li>
        </ol>
      </template>
      <EmptyState v-else icon="layers" :title="k('emptyTitle')" :text="k('emptyText')"><AppButton @click="start(null)">{{ k('add') }}</AppButton></EmptyState>
    </SectionCard>
    <p class="sr-only" role="status">{{ said }}</p>

    <Modal :open="open" :title="editing ? k('form.edit') : k('form.new')" size="lg" @close="close">
      <form class="space-y-5" novalidate @submit.prevent="save">
        <div class="grid gap-5 sm:grid-cols-2">
          <div v-for="which in (['logo', 'cover'] as const)" :key="which" class="min-w-0">
            <p class="label">{{ k(`form.${which}`) }}</p>
            <div class="pf__pic" :class="which === 'logo' && 'pf__pic--logo'" :aria-busy="uploading === which">
              <img v-if="form[which]" :src="form[which]!.url" alt="">
              <UiIcon v-else name="image" class="h-7 w-7 text-muted" />
              <span v-if="uploading === which" class="skeleton absolute inset-0" />
            </div>
            <div class="mt-2 flex flex-wrap items-center gap-2">
              <label class="btn-file" :class="uploading && 'pointer-events-none opacity-60'"><UiIcon name="upload" />{{ k(form[which] ? `form.${which}Replace` : 'form.pick') }}<input type="file" class="sr-only" accept=".jpg,.jpeg,.png,.webp" :aria-label="k(`form.${which}`)" :disabled="!!uploading" @change="onPick(which, $event)"></label>
              <AppButton v-if="form[which]" size="sm" variant="ghost" @click="form[which] = null">{{ k('form.remove') }}</AppButton>
            </div>
            <p v-if="err[which]" class="error-text" role="alert">{{ err[which] }}</p>
            <p class="help">{{ k(`form.${which}Help`) }}</p>
          </div>
        </div>
        <FormField v-model="form.name_ar" name="name_ar" :label="k('form.nameAr')" :error="err.name_ar" :maxlength="RULES.titleMax" required data-autofocus />
        <FormField v-model="form.url" name="url" :label="k('form.url')" :help="k('form.urlHelp')" :error="err.url" ltr autocomplete="off" />
        <FormField v-model="form.is_soon" name="is_soon" type="checkbox" :label="k('form.soon')" />
        <div class="min-w-0">
          <label class="label" :for="`${sectorsId}-in`">{{ k('form.sectorAr') }}</label>
          <input :id="`${sectorsId}-in`" v-model="form.sector_ar" class="input" :list="sectorsId" :maxlength="RULES.cmsSectorMax" autocomplete="off" :aria-describedby="`${sectorsId}-help`" @change="onSector">
          <datalist :id="sectorsId"><option v-for="[ar] in sectors" :key="ar" :value="ar" /></datalist>
          <p :id="`${sectorsId}-help`" class="help">{{ k('form.sectorHelp') }}</p>
        </div>
        <FormField v-model="form.summary_ar" name="summary_ar" type="textarea" :rows="2" :label="k('form.summaryAr')" :help="k('form.summaryHelp')" :error="err.summary_ar" :maxlength="SUMMARY_MAX" />
        <FormField v-model="form.description_ar" name="description_ar" type="textarea" :rows="3" :label="k('form.descriptionAr')" :help="k('form.descriptionHelp')" :error="err.description_ar" :maxlength="DESCRIPTION_MAX" />
        <div>
          <label class="label" :for="`${sectorsId}-color`">{{ k('form.color') }}</label>
          <div class="flex items-center gap-3"><input :id="`${sectorsId}-color`" type="color" class="pf__color kbd-focus" :value="form.brand_color || '#58b4a8'" @input="form.brand_color = ($event.target as HTMLInputElement).value.toUpperCase()"><bdi v-if="form.brand_color" class="num ltr text-sm text-t2">{{ form.brand_color }}</bdi></div>
          <p class="help">{{ k('form.colorHelp') }}</p>
        </div>
        <div class="flex flex-wrap gap-x-8 gap-y-3">
          <FormField v-model="form.is_visible" name="is_visible" type="checkbox" :label="k('form.visible')" />
          <FormField v-model="form.is_featured" name="is_featured" type="checkbox" :label="k('form.home')" />
        </div>
        <details class="rounded-xl border border-border px-4">
          <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-3 font-semibold text-ink kbd-focus">{{ k('form.english') }}<UiIcon name="chevron-down" class="pf__chev" /></summary>
          <div class="space-y-4 pb-4 pt-2">
            <FormField v-model="form.name_en" name="name_en" :label="k('form.nameEn')" :help="k('form.nameEnHelp')" :error="err.name_en" :maxlength="RULES.titleMax" ltr />
            <FormField v-model="form.sector_en" name="sector_en" :label="k('form.sectorEn')" :error="err.sector_en" :maxlength="RULES.cmsSectorMax" ltr />
            <FormField v-model="form.summary_en" name="summary_en" type="textarea" :rows="2" :label="k('form.summaryEn')" :error="err.summary_en" :maxlength="SUMMARY_MAX" ltr />
            <FormField v-model="form.description_en" name="description_en" type="textarea" :rows="3" :label="k('form.descriptionEn')" :error="err.description_en" :maxlength="DESCRIPTION_MAX" ltr />
          </div>
        </details>
        <section :aria-label="k('form.preview')">
          <p class="label">{{ k('form.preview') }}</p>
          <div class="pf__preview"><PortfolioTile :item="preview" still :class="preview.cover ? 'pf__tile--photo' : 'pf__tile'" /></div>
        </section>
      </form>
      <template #footer><FormAlert :message="pform.formError.value" class="basis-full" /><AppButton variant="ghost" @click="close">{{ $t('common.cancel') }}</AppButton><AppButton :loading="pform.submitting.value" :disabled="!!uploading" @click="save">{{ $t('common.save') }}</AppButton></template>
    </Modal>
  </div>
</template>

<style scoped>
.pf__switch { display: flex; min-height: 44px; align-items: center; gap: 12px; font-weight: 500; color: rgb(var(--c-ink)); cursor: pointer; }
.pf__switch input, .pf__mark input { flex: none; width: 20px; height: 20px; accent-color: rgb(var(--c-navy, 36 48 108)); cursor: pointer; }
.pf { margin-top: 16px; border-top: 1px solid rgb(var(--c-border)); }
.pf__row { position: relative; display: grid; grid-template-columns: 40px 96px minmax(0, 1fr) auto auto; align-items: center; gap: 8px 16px; padding-block: 10px; border-bottom: 1px solid rgb(var(--c-border)); background: rgb(var(--c-surface)); }
.pf--live { user-select: none; }
.pf--live .pf__row { transition: transform 220ms cubic-bezier(0.22, 1, 0.36, 1); }
.pf--live .pf__row--held { z-index: 2; border-radius: 14px; border-color: transparent; box-shadow: 0 14px 34px -12px rgb(19 28 74 / 0.4); transition: none; }
.pf__grip { display: grid; place-items: center; width: 40px; height: 56px; border-radius: 12px; color: rgb(var(--c-muted)); cursor: grab; touch-action: none; }
.pf__grip svg { width: 22px; height: 22px; pointer-events: none; }
.pf__grip:hover, .pf__row--held .pf__grip { background: rgb(var(--c-ink) / 0.06); color: rgb(var(--c-ink)); }
.pf--live .pf__grip { cursor: grabbing; }
.pf__logo { --k: 40px; width: 96px; height: 60px; border: 1px solid rgb(var(--c-border)); border-radius: 10px; }
.pf__logo :deep(.plogo__name) { padding: 4px; font-size: 11px; }
.pf__id { min-width: 0; }
.pf__name { font-weight: 600; line-height: 1.6; color: rgb(var(--c-ink)); overflow-wrap: anywhere; }
.pf__host { font-size: 14px; line-height: 1.6; color: rgb(var(--c-muted)); overflow-wrap: anywhere; }
.pf__host a { display: inline-block; padding-block: 6px; margin-block: -3px; }
.pf__row--off .pf__logo, .pf__row--off .pf__id { opacity: 0.55; }
.pf__marks { display: grid; grid-template-columns: auto 11.5rem; gap: 4px 20px; }
.pf__mark { display: flex; min-height: 44px; align-items: center; gap: 10px; font-size: 14px; line-height: 1.45; color: rgb(var(--c-ink)); cursor: pointer; }
.pf__mark:has(input:disabled) { opacity: 0.55; cursor: default; }
.pf__acts { display: flex; }
.pf__pic { position: relative; display: grid; place-items: center; height: 150px; overflow: hidden; border: 1px solid rgb(var(--c-border)); border-radius: 14px; background: rgb(var(--c-ink) / 0.04); }
.pf__pic img { width: 100%; height: 100%; object-fit: cover; }
.pf__pic--logo { background: #fff; }
.pf__pic--logo img { max-width: 70%; max-height: 72%; object-fit: contain; }
.pf__chev { transition: transform 200ms; }
details[open] .pf__chev { transform: rotate(180deg); }
.pf__color { width: 56px; height: 44px; padding: 4px; border: 1px solid rgb(var(--c-border)); border-radius: 12px; background: transparent; cursor: pointer; }
.pf__tile { max-width: 290px; }
.pf__tile--photo { max-width: 480px; }
.pf__preview { padding: 20px; border-radius: 16px; background: var(--bg0, rgb(var(--c-ink) / 0.04)); }
@media (max-width: 1279px) {
  .pf__row { grid-template-columns: 40px 96px minmax(0, 1fr) auto; }
  .pf__marks { grid-column: 3 / -1; grid-row: 2; }
}
@media (max-width: 639px) {
  .pf__row { grid-template-columns: 36px 76px minmax(0, 1fr); gap: 4px 12px; }
  .pf__grip { width: 36px; }
  .pf__logo { --k: 32px; width: 76px; height: 52px; }
  .pf__marks { grid-column: 1 / -1; grid-row: auto; grid-template-columns: auto minmax(0, 1fr); padding-inline-start: 8px; }
  .pf__acts { grid-column: 1 / -1; justify-content: flex-end; }
  .pf__preview { padding: 12px; }
  .pf__tile { max-width: none; }
  .pf__host { font-size: 13px; }
}
@media (prefers-reduced-motion: reduce) { .pf--live .pf__row { transition: none; } }
</style>
