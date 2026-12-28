<script setup lang="ts">
/**
 * Admin → content → «نافذة الانضمام»: the window that opens from «انضم إلى المجلس», drawn as the visitor sees it and
 * edited part by part. Pressing a part of the picture opens its controls below: its colour, its words in both languages
 * and what shows in it; the cards are also put in order and given an icon. One button saves all of it.
 *
 * Kept in three places the person never has to know: the look on the CMS page `join-window` (utils/joinWindow.ts), the
 * words as platform texts (useUiTextsAdmin) and what is hidden among the site buttons (useSiteButtonsAdmin).
 */
import type { ContentItem } from '~/types/api'
import { JOIN_CARD_KEYS, JOIN_CARDS, NO_ICON, joinLook, joinSurface, type JoinCardKey, type JoinColors, type JoinWindowLook } from '~/utils/joinWindow'
import type { PageTextRow } from '~/utils/pageRows'
import type { SiteButtonKey } from '~/utils/siteButtons'
import type { UiTextEntry } from '~/utils/uiTexts'
import { confirmDialog, toastApiError, toastSuccess } from '~/utils/notify'

type Lang = 'ar' | 'en'
type Part = 'look' | 'header' | 'body' | 'cards' | 'footer'
const { t, locale } = useI18n()
const k = (key: string, p: Record<string, unknown> = {}) => t(`admin.content.join.${key}`, p)
const api = useApi()
const localePath = useLocalePath()
const texts = useUiTextsAdmin()
const buttons = useSiteButtonsAdmin()
const { callRequest } = usePlatformContact()

// ---------------------------------------------------------------- what is edited
const page = ref<ContentItem | null>(null)
const look = ref<JoinWindowLook>(joinLook(null))
const off = ref(new Set<SiteButtonKey>())
const rows = reactive<Record<string, PageTextRow>>({})
const before = ref({ look: '', off: '' })
const loading = ref(true)
const failed = ref(false)
const saving = ref(false)

const WORDS: Record<string, [kind: PageTextRow['kind'], name: string]> = {
  'join.title': ['title', 'title'], 'join.sub': ['text', 'intro'],
  ...Object.fromEntries(JOIN_CARD_KEYS.flatMap((c) => [[`join.${c}.title`, ['title', 'cardTitle']], [`join.${c}.text`, ['text', 'cardText']], [`join.${c}.cta`, ['button', 'cardLink']], [`join.${c}.alt`, ['button', 'cardMore']]])),
  'join.notSure': ['text', 'notSure'], 'join.tryTools': ['button', 'tools'], 'join.or': ['other', 'or'], 'join.call': ['button', 'call'], 'join.haveAccount': ['text', 'haveAccount'], 'join.login': ['button', 'login'],
}
/** Everything in the window that can be shown or hidden. */
const SWITCHES: SiteButtonKey[] = [...JOIN_CARD_KEYS.flatMap((c) => [JOIN_CARDS[c].button, JOIN_CARDS[c].more]), 'join.tools', 'join.call', 'join.login']

const pack = (s: Set<SiteButtonKey>) => SWITCHES.filter((x) => s.has(x)).join()
const fillWords = () => { for (const [key, [kind, name]] of Object.entries(WORDS)) rows[key] = { key, kind, of: k(`words.${name}`), ...texts.current(key), was: texts.original(key), plural: false } }
const fill = () => {
  look.value = joinLook(page.value?.meta?.window)
  off.value = new Set(SWITCHES.filter((x) => buttons.saved.value.includes(x)))
  before.value = { look: JSON.stringify(look.value), off: pack(off.value) }
  fillWords()
}
const load = async () => {
  loading.value = true
  failed.value = false
  try {
    const [list] = await Promise.all([api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug: 'join-window' }), texts.load(), buttons.load()])
    page.value = list.data.find((p) => p.slug === 'join-window') ?? null
    fill()
  } catch (e) { failed.value = true; void toastApiError(e) } finally { loading.value = false }
}
onMounted(load)

const changedWords = computed<UiTextEntry[]>(() => Object.values(rows).flatMap((r) => {
  const now = texts.current(r.key)
  const val = (l: Lang) => r[l].trim() || r.was[l]
  return val('ar') === now.ar && val('en') === now.en ? [] : [{ key: r.key, ar: val('ar') === r.was.ar ? null : val('ar'), en: val('en') === r.was.en ? null : val('en') }]
}))
const lookChanged = computed(() => JSON.stringify(look.value) !== before.value.look)
const offChanged = computed(() => pack(off.value) !== before.value.off)
const dirty = computed(() => !loading.value && !failed.value && (lookChanged.value || offChanged.value || changedWords.value.length > 0))

const saveLook = async () => {
  const sent = JSON.stringify(look.value)
  const meta = { window: JSON.parse(sent) as JoinWindowLook }
  const r = page.value
    ? await api.patch<{ data: ContentItem }>(`/admin/content/pages/${page.value.id}`, { meta })
    : await api.post<{ data: ContentItem }>('/admin/content/pages', { slug: 'join-window', title_ar: 'نافذة الانضمام', title_en: 'Join window', is_published: true, meta })
  page.value = r.data
  before.value.look = sent
}
const saveSwitches = async () => {
  // the other buttons stay as they are now, whoever changed them meanwhile
  const mine = new Set(off.value)
  await buttons.load()
  await buttons.save([...buttons.saved.value.filter((x) => !(SWITCHES as string[]).includes(x)), ...mine])
  before.value.off = pack(mine)
}
const saveWords = async () => { await texts.save(changedWords.value); fillWords() }
/** The look, the switches and the words live in three places: they are saved together, so the visitor sees all of it at once. */
const save = async () => {
  saving.value = true
  const parts = [lookChanged.value && saveLook(), offChanged.value && saveSwitches(), changedWords.value.length > 0 && saveWords()].filter((p): p is Promise<void> => !!p)
  const failure = (await Promise.allSettled(parts)).find((r): r is PromiseRejectedResult => r.status === 'rejected')
  saving.value = false
  if (failure) void toastApiError(failure.reason)
  else toastSuccess(t('notify.updated', { item: t('admin.content.tabs.join') }))
}

const mayLeave = async () => !dirty.value || confirmDialog(t('admin.content.page.leaveTitle'), t('admin.content.page.leaveText', { page: t('admin.content.tabs.join') }), t('admin.content.page.leaveYes'), 'warning')
onBeforeRouteLeave(mayLeave)
onBeforeRouteUpdate(async (to, from) => to.query.tab === from.query.tab || mayLeave())
useEventListener('beforeunload', (e: BeforeUnloadEvent) => { if (dirty.value) e.preventDefault() })

// ---------------------------------------------------------------- the parts
const part = ref<Part>('look')
const PARTS: Part[] = ['look', 'header', 'body', 'cards', 'footer']
const tabs = computed(() => PARTS.map((key) => ({ key, label: k(`parts.${key}`) })))
const openCard = ref<JoinCardKey | null>('investor')

/** Ready-made sets of colours: every part goes with the others. */
const SETS: { key: string; colors: JoinColors }[] = [
  { key: 'own', colors: { header: null, body: null, card: null, footer: null, accent: null } },
  { key: 'navyHead', colors: { header: '#24306C', body: '#FFFFFF', card: '#FFFFFF', footer: '#EEF1F8', accent: null } },
  { key: 'navy', colors: { header: '#182455', body: '#24306C', card: '#2F3C80', footer: '#182455', accent: '#7FD3C9' } },
  { key: 'teal', colors: { header: '#E3F1F0', body: '#FFFFFF', card: '#F4FAF9', footer: '#E3F1F0', accent: '#277770' } },
  { key: 'sand', colors: { header: '#24306C', body: '#FBF3E2', card: '#FFFFFF', footer: '#F3E6CC', accent: '#8A5A12' } },
]
const isSet = (c: JoinColors) => JSON.stringify(c) === JSON.stringify(look.value.colors) && look.value.cards.every((x) => !x.color)
const wear = (c: JoinColors) => { look.value.colors = { ...c }; for (const x of look.value.cards) x.color = null }
const toOriginal = () => {
  look.value = joinLook(null)
  off.value = new Set()
  for (const r of Object.values(rows)) { r.ar = r.was.ar; r.en = r.was.en }
}

const ICONS = ['users', 'user', 'rocket', 'layers', 'building', 'briefcase', 'home', 'bulb', 'leaf', 'heart', 'star', 'flag', 'target', 'trend', 'chart', 'shield', 'globe', 'bolt', 'folder', 'message'] as const
const show = (key: SiteButtonKey, on: boolean) => { const next = new Set(off.value); if (on) next.delete(key); else next.add(key); off.value = next }
const allHidden = computed(() => JOIN_CARD_KEYS.every((c) => off.value.has(JOIN_CARDS[c].button)))

// ---------------------------------------------------------------- the order of the cards
const listEl = ref<HTMLElement | null>(null)
const said = ref('')
const move = (from: number, to: number) => {
  const cards = [...look.value.cards]
  if (from === to || to < 0 || to >= cards.length) return false
  const [c] = cards.splice(from, 1)
  cards.splice(to, 0, c!)
  look.value.cards = cards
  said.value = k('moved', { name: nameOf(c!.key), n: to + 1 })
  return true
}
const { drag, down, move: follow, end, shift, held } = useRowDrag((from, to) => move(from, to))
const onGripKey = async (e: KeyboardEvent, i: number) => {
  if (drag.value) { if (e.key === 'Escape') { e.preventDefault(); end(false) } return }
  const to = { ArrowUp: i - 1, ArrowDown: i + 1 }[e.key]
  if (to === undefined) return
  e.preventDefault()
  if (!move(i, to)) return
  await nextTick()
  listEl.value?.children[to]?.querySelector<HTMLElement>('.row-grip')?.focus()
}

// ---------------------------------------------------------------- the picture of the window
const lang = ref<Lang>(locale.value === 'en' ? 'en' : 'ar')
const night = ref(false)
const phone = ref(false)
const { $figures } = useNuxtApp()
const wordIn = (key: string, l: Lang) => { const r = rows[key]; return r ? $figures(r[l].trim() || r.was[l]) : '' }
const say = (key: string) => wordIn(key, lang.value)
const nameOf = (key: JoinCardKey) => wordIn(`join.${key}.title`, locale.value === 'en' ? 'en' : 'ar')
const shows = (key: SiteButtonKey) => !off.value.has(key)
const surfaces = computed(() => {
  const { header, body, footer, accent } = look.value.colors
  return { header: joinSurface(header, accent, night.value), body: joinSurface(body, accent, night.value), footer: joinSurface(footer, accent, night.value) }
})
const nowhere = computed(() => Object.fromEntries(JOIN_CARD_KEYS.map((c) => [c, [localePath('/'), localePath('/')]])) as Record<JoinCardKey, [string, string]>)
const hasFoot = computed(() => shows('join.tools') || shows('join.login') || (callRequest.value && shows('join.call')))
/** The picture itself is not alive (its links lead nowhere): the part pressed is the innermost one under the pointer. */
const press = (e: MouseEvent) => {
  const at = [...(e.currentTarget as HTMLElement).querySelectorAll<HTMLElement>('[data-part]')].filter((el) => { const r = el.getBoundingClientRect(); return e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom }).pop()
  if (!at) return
  part.value = at.dataset.part as Part
  if (at.dataset.card) openCard.value = at.dataset.card as JoinCardKey
}
</script>

<template>
  <div class="jwe space-y-5">
    <div v-if="loading" class="space-y-3" aria-busy="true"><span class="skeleton block h-80 rounded-2xl" /><span class="skeleton block h-40 rounded-2xl" /></div>
    <EmptyState v-else-if="failed" icon="alert" :title="$t('directory.error.title')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <template v-else>
      <section class="card overflow-hidden" :aria-label="k('preview')">
        <header class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-b border-border px-5 py-3">
          <p class="text-sm leading-6 text-t2">{{ k('press') }}</p>
          <div class="flex flex-wrap gap-2">
            <span class="jwe__seg" role="group" :aria-label="$t('admin.content.buttons.names.language')"><button v-for="l in (['ar', 'en'] as const)" :key="l" type="button" :aria-pressed="lang === l" @click="lang = l">{{ $t(`admin.content.sections.${l}`) }}</button></span>
            <span class="jwe__seg" role="group" :aria-label="$t('admin.content.buttons.names.theme')"><button type="button" :aria-pressed="!night" @click="night = false">{{ k('light') }}</button><button type="button" :aria-pressed="night" @click="night = true">{{ k('dark') }}</button></span>
            <span class="jwe__seg" role="group" :aria-label="k('screen')"><button type="button" :aria-pressed="!phone" @click="phone = false">{{ k('computer') }}</button><button type="button" :aria-pressed="phone" @click="phone = true">{{ k('phone') }}</button></span>
          </div>
        </header>
        <div class="jwe__stage" :data-theme="night ? 'dark' : 'light'" @click="press">
          <div class="jwe__frame" :class="phone && 'jwe__frame--phone'" :data-at="part" :data-card-at="part === 'cards' ? openCard : undefined" :lang="lang" :dir="lang === 'en' ? 'ltr' : 'rtl'" inert>
            <div data-part="header" class="jwe__head" v-bind="surfaces.header"><b>{{ say('join.title') }}</b><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg></div>
            <div data-part="body" class="jwe__body" v-bind="surfaces.body"><JoinWindowCards :look="look" :night="night" :to="nowhere" :say="say" :shows="shows" /></div>
            <div v-if="hasFoot" data-part="footer" class="jwe__foot" v-bind="surfaces.footer"><JoinWindowFoot :say="say" :shows="shows" :calls="callRequest" /></div>
          </div>
        </div>
      </section>

      <Tabs v-model="part" :tabs="tabs" :aria-label="k('partsLabel')" />

      <section :id="`panel-${part}`" role="tabpanel" :aria-labelledby="`tab-${part}`" class="card card-pad space-y-6">
        <template v-if="part === 'look'">
          <fieldset>
            <legend class="label">{{ k('sets.title') }}</legend>
            <div class="jwe__sets">
              <button v-for="s in SETS" :key="s.key" type="button" class="jwe__set kbd-focus" :aria-pressed="isSet(s.colors)" @click="wear(s.colors)">
                <span class="jwe__mini" aria-hidden="true" :style="{ '--h': s.colors.header ?? '#fff', '--b': s.colors.body ?? '#fff', '--k': s.colors.card ?? '#fff', '--f': s.colors.footer ?? '#f3f5fa', '--a': s.colors.accent ?? '#277770' }"><i /><i><u /><u /><u /></i><i /></span>
                <span>{{ k(`sets.${s.key}`) }}</span>
              </button>
            </div>
            <p class="help">{{ k('sets.help') }}</p>
          </fieldset>
          <ColorPick v-model="look.colors.accent" :label="k('accent')" :help="k('accentHelp')" />
          <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-5"><p class="text-sm leading-6 text-muted">{{ k('originalHelp') }}</p><AppButton variant="secondary" @click="toOriginal">{{ k('original') }}</AppButton></div>
        </template>

        <template v-else-if="part === 'header'">
          <ColorPick v-model="look.colors.header" :label="k('color.header')" :help="k('auto')" />
          <PageTextField v-model="rows['join.title']!" class="border-t border-border" />
        </template>

        <template v-else-if="part === 'body'">
          <ColorPick v-model="look.colors.body" :label="k('color.body')" :help="k('auto')" />
          <div class="border-t border-border pt-4">
            <label class="jwe__switch"><input v-model="look.intro" type="checkbox">{{ k('showIntro') }}</label>
            <PageTextField v-if="look.intro" v-model="rows['join.sub']!" />
          </div>
        </template>

        <template v-else-if="part === 'cards'">
          <ColorPick v-model="look.colors.card" :label="k('color.card')" :help="k('auto')" />
          <InlineAlert v-if="allHidden" tone="warning">{{ k('allHidden') }}</InlineAlert>
          <div>
            <p class="label">{{ k('cards') }}</p>
            <p class="help !mt-0 mb-3">{{ k('cardsHelp') }}</p>
            <ol ref="listEl" class="jwe__cards row-drag" :class="drag && 'row-drag--live'">
              <li v-for="(c, i) in look.cards" :key="c.key" :class="held(i) && 'row-drag__held'" :style="shift(i)">
                <div class="jwe__bar">
                  <button type="button" class="row-grip kbd-focus" data-no-tip :aria-label="k('drag', { name: nameOf(c.key) })" @pointerdown="down($event, i)" @pointermove="follow" @pointerup="end(true)" @pointercancel="end(false)" @keydown="onGripKey($event, i)" @contextmenu.prevent><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle v-for="n in 6" :key="n" :cx="n % 2 ? 9 : 15" :cy="6 + Math.floor((n - 1) / 2) * 6" r="1.6" /></svg></button>
                  <button type="button" class="jwe__open kbd-focus" :aria-expanded="openCard === c.key" :aria-controls="`jwe-${c.key}`" @click="openCard = openCard === c.key ? null : c.key">
                    <span v-if="c.icon !== NO_ICON" class="tile tile-sm tile-teal" aria-hidden="true"><UiIcon :name="c.icon" /></span>
                    <span class="min-w-0 flex-1" :class="!shows(JOIN_CARDS[c.key].button) && 'text-muted'">{{ nameOf(c.key) }}</span>
                    <UiIcon name="chevron-down" :class="openCard === c.key && 'rotate-180'" />
                  </button>
                  <label class="jwe__switch"><input type="checkbox" :checked="shows(JOIN_CARDS[c.key].button)" :aria-label="k('showCard', { name: nameOf(c.key) })" @change="show(JOIN_CARDS[c.key].button, ($event.target as HTMLInputElement).checked)">{{ k('shown') }}</label>
                </div>
                <div v-if="openCard === c.key" :id="`jwe-${c.key}`" class="jwe__edit">
                  <fieldset>
                    <legend class="label">{{ k('icon') }}</legend>
                    <div class="jwe__icons">
                      <label v-for="ic in ICONS" :key="ic" class="jwe__icon" :title="k(`icons.${ic}`)"><input v-model="c.icon" type="radio" :name="`icon-${c.key}`" :value="ic" :aria-label="k(`icons.${ic}`)"><span><UiIcon :name="ic" /></span></label>
                      <label class="jwe__icon jwe__icon--none"><input v-model="c.icon" type="radio" :name="`icon-${c.key}`" :value="NO_ICON"><span>{{ k('noIcon') }}</span></label>
                    </div>
                  </fieldset>
                  <ColorPick v-model="c.color" :label="k('color.own')" :own="k('colors.likeCards')" />
                  <div class="divide-y divide-border">
                    <PageTextField v-for="w in (['title', 'text', 'cta'] as const)" :key="w" v-model="rows[`join.${c.key}.${w}`]!" />
                    <div class="pt-3">
                      <label class="jwe__switch"><input type="checkbox" :checked="shows(JOIN_CARDS[c.key].more)" @change="show(JOIN_CARDS[c.key].more, ($event.target as HTMLInputElement).checked)">{{ k('showMore') }}</label>
                      <PageTextField v-if="shows(JOIN_CARDS[c.key].more)" v-model="rows[`join.${c.key}.alt`]!" />
                    </div>
                  </div>
                </div>
              </li>
            </ol>
            <p class="sr-only" aria-live="polite">{{ said }}</p>
          </div>
        </template>

        <template v-else>
          <ColorPick v-model="look.colors.footer" :label="k('color.footer')" :help="k('auto')" />
          <div v-for="g in ([['join.tools', ['join.tryTools']], ['join.call', ['join.call']], ['join.login', ['join.haveAccount', 'join.login']]] as const)" :key="g[0]" class="border-t border-border pt-4">
            <label class="jwe__switch"><input type="checkbox" :checked="shows(g[0])" @change="show(g[0], ($event.target as HTMLInputElement).checked)">{{ k(`show.${g[0].slice(5)}`) }}</label>
            <p v-if="g[0] === 'join.call' && !callRequest" class="help">{{ k('callClosed') }}</p>
            <template v-if="shows(g[0])"><PageTextField v-for="w in g[1]" :key="w" v-model="rows[w]!" /></template>
          </div>
          <div v-if="shows('join.tools') || shows('join.call')" class="border-t border-border"><PageTextField v-model="rows['join.notSure']!" /><PageTextField v-if="shows('join.tools') && shows('join.call')" v-model="rows['join.or']!" /></div>
        </template>
      </section>

      <div class="sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-surface p-3 ps-5 shadow-card">
        <p class="text-sm" :class="dirty ? 'font-semibold text-ink' : 'text-muted'" role="status">{{ dirty ? k('unsaved') : $t('admin.content.buttons.allSaved') }}</p>
        <span class="flex gap-2"><AppButton v-if="dirty" variant="ghost" @click="fill">{{ $t('common.cancel') }}</AppButton><AppButton :disabled="!dirty" :loading="saving" @click="save">{{ $t('common.save') }}</AppButton></span>
      </div>
    </template>
  </div>
</template>

<style scoped>
/* whatever takes the focus stays clear of the save bar and of the panel's top bar */
.jwe :deep(:is(button, input, textarea)) { scroll-margin-block: 96px; }
.jwe__seg { display: inline-flex; padding: 3px; border: 1px solid rgb(var(--c-border)); border-radius: 999px; }
.jwe__seg button { min-height: 36px; padding-inline: 14px; border-radius: 999px; font-size: 0.8125rem; color: rgb(var(--c-text)); }
.jwe__seg button[aria-pressed='true'] { background: rgb(var(--c-ink) / 0.09); font-weight: 600; color: rgb(var(--c-ink)); }
.jwe__stage { padding: 28px 16px; background: rgb(var(--c-deep)); cursor: pointer; }
.jwe__frame { max-width: 768px; margin-inline: auto; overflow: hidden; border: 1px solid rgb(var(--c-border)); border-radius: 24px; background: rgb(var(--c-surface)); color: rgb(var(--c-text)); box-shadow: 0 18px 40px -22px rgb(19 28 74 / 0.45); }
.jwe__frame--phone { max-width: 360px; }
.jwe__frame [data-part], .jwe__frame :deep([data-part]) { outline: 2px dashed transparent; outline-offset: -3px; transition: outline-color 0.15s ease; }
.jwe__frame[data-at='header'] > [data-part='header'], .jwe__frame[data-at='body'] > [data-part='body'], .jwe__frame[data-at='footer'] > [data-part='footer'],
.jwe__frame[data-card-at='investor'] :deep([data-card='investor']), .jwe__frame[data-card-at='startup'] :deep([data-card='startup']), .jwe__frame[data-card-at='owner'] :deep([data-card='owner']) { outline-color: rgb(var(--c-teal-700)); }
.jwe__head { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 24px 24px 16px; border-bottom: 1px solid rgb(var(--c-border)); }
.jwe__head b { font: 700 1.125rem/1.6 var(--fd); color: rgb(var(--c-ink)); }
.jwe__head svg { width: 20px; height: 20px; flex: none; color: rgb(var(--c-ink)); }
.jwe__body { padding: 20px 24px; }
.jwe__foot { display: flex; padding: 16px 24px; border-top: 1px solid rgb(var(--c-border)); background: rgb(var(--c-navy-50) / 0.7); }
.jwe__sets { display: flex; flex-wrap: wrap; gap: 12px; }
.jwe__set { display: grid; gap: 8px; width: 148px; padding: 10px; border: 1px solid rgb(var(--c-border)); border-radius: 14px; font-size: 0.875rem; color: rgb(var(--c-ink)); text-align: center; }
.jwe__set:hover { border-color: rgb(var(--c-ink) / 0.4); }
.jwe__set[aria-pressed='true'] { border-color: rgb(var(--c-teal-700)); box-shadow: 0 0 0 1px rgb(var(--c-teal-700)); font-weight: 600; }
.jwe__mini { display: grid; grid-template-rows: 14px 1fr 12px; height: 76px; overflow: hidden; border: 1px solid rgb(24 36 85 / 0.2); border-radius: 9px; }
.jwe__mini > i:first-child { background: var(--h); border-bottom: 1px solid rgb(24 36 85 / 0.12); }
.jwe__mini > i:last-child { background: var(--f); }
.jwe__mini > i:nth-child(2) { display: grid; grid-template-columns: repeat(3, 1fr); gap: 5px; padding: 8px; background: var(--b); }
.jwe__mini u { border: 1px solid rgb(24 36 85 / 0.16); border-top: 4px solid var(--a); border-radius: 4px; background: var(--k); }
.jwe__switch { display: inline-flex; min-height: 44px; align-items: center; gap: 10px; font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-ink)); cursor: pointer; }
.jwe__switch input { width: 20px; height: 20px; accent-color: #277770; cursor: pointer; }
.jwe__cards { display: grid; gap: 10px; margin: 0; padding: 0; list-style: none; }
.jwe__cards > li { border: 1px solid rgb(var(--c-border)); border-radius: 14px; }
.jwe__bar { display: flex; align-items: center; gap: 6px; padding-inline: 6px 16px; }
.jwe__open { display: flex; flex: 1; min-width: 0; min-height: 60px; align-items: center; gap: 12px; padding-inline: 6px; border-radius: 10px; font-weight: 600; text-align: start; color: rgb(var(--c-ink)); }
.jwe__edit { display: grid; gap: 22px; padding: 18px; border-top: 1px solid rgb(var(--c-border)); }
.jwe__icons { display: flex; flex-wrap: wrap; gap: 6px; }
.jwe__icon { position: relative; cursor: pointer; }
.jwe__icon input { position: absolute; inset: 0; margin: 0; opacity: 0; cursor: pointer; }
.jwe__icon span { display: grid; place-items: center; min-width: 44px; height: 44px; border: 1px solid rgb(var(--c-border)); border-radius: 12px; font-size: 1.0625rem; color: rgb(var(--c-text)); }
.jwe__icon--none span { padding-inline: 14px; font-size: 0.8125rem; }
.jwe__icon:hover span { border-color: rgb(var(--c-ink) / 0.4); }
.jwe__icon input:checked + span { border-color: rgb(var(--c-teal-700)); box-shadow: 0 0 0 1px rgb(var(--c-teal-700)); color: rgb(var(--c-teal-700)); }
.jwe__icon input:focus-visible + span { outline: 2px solid rgb(var(--c-ink)); outline-offset: 2px; }
@media (max-width: 480px) {
  .jwe__set { width: calc(50% - 6px); }
  .jwe__stage { padding: 16px 10px; }
  .jwe__head, .jwe__body, .jwe__foot { padding-inline: 16px; }
}
</style>
