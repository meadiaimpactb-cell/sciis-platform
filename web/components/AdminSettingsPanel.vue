<script setup lang="ts">
/**
 * Admin → settings → «الإعدادات العامة»: every stored setting under a name a data-entry person understands.
 *
 * The settings are arranged in sections by what they are about (utils/settingsCatalog.ts), one section at a time with
 * the list of sections beside it; the search box looks across all of them. Every section stays mounted, so a value
 * typed in one is still there after a look at another. The address remembers the open section (`?sec=`).
 */
import type { SettingItem, SettingsResponse } from '~/types/api'
import type { SettingSaveResult, SettingSpec } from '~/utils/settingsCatalog'
import { parseApiError } from '~/utils/apiError'
import { confirmDialog, toastApiError, toastSuccess } from '~/utils/notify'

interface Row { setting: SettingItem, spec: SettingSpec, hay: string }
interface Block { head: string | null, hint: string, rows: Row[] }
interface Section { id: string, icon?: string, title: string, hint: string, blocks: Block[] }

const { t, te } = useI18n()
const api = useApi()
const route = useRoute()
const router = useRouter()

const data = ref<SettingsResponse | null>(null)
const failed = ref(false)
const take = (r: SettingsResponse | SettingItem[]) => {
  const next: SettingsResponse = Array.isArray(r) ? { settings: r, features: {} } : { ...r, settings: r.settings ?? [], features: r.features ?? {} }
  data.value = { ...next, staff: next.staff ?? data.value?.staff ?? [], roles: next.roles ?? data.value?.roles ?? [] }
}
const load = async () => {
  failed.value = false
  try { take((await api.get<{ data: SettingsResponse | SettingItem[] }>('/admin/settings')).data) } catch { failed.value = true }
}
onMounted(load)

/** Search ignores what Arabic spelling leaves optional: vowel marks, the kashida, hamza seats, ة/ه and ى/ي. */
const fold = (s: string) => toLatinDigits(s).toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه')
const textOf = (key: string, part: 'name' | 'help') => { const k = `${settingTextKey(key)}.${part}`; return te(k) ? t(k) : '' }

/**
 * What the server configuration switches on: shown for reference, never editable here. Only the flags the platform
 * acts on have a name (`admin.settings.env.flags`); the others are left out, since "off" would say nothing true.
 */
const flags = computed(() => Object.entries(data.value?.features ?? {}).filter(([key]) => te(`admin.settings.env.flags.${key}.name`)).map(([key, on]) => {
  const k = `admin.settings.env.flags.${key}`
  const name = t(`${k}.name`)
  const help = te(`${k}.help`) ? t(`${k}.help`) : ''
  return { key, on: !!on, name, help, hay: fold([name, help, t('admin.settings.env.title'), key].join(' ')) }
}))

const sections = computed<Section[]>(() => {
  const settings = data.value?.settings ?? []
  const byKey = new Map(settings.map((s) => [s.key, s]))
  const placed = new Set<string>(SETTINGS_UNUSED)
  const build = (id: string, keys: readonly string[], icon?: string): Section | null => {
    const title = t(`admin.settings.sections.${id}.title`)
    const blocks: Block[] = []
    for (const key of keys) {
      const setting = byKey.get(key)
      if (!setting) continue
      placed.add(key)
      const spec = settingSpecOf(key, setting.value)
      if (spec.head || !blocks.length) blocks.push({ head: spec.head ?? null, hint: spec.head && te(`admin.settings.headHints.${spec.head}`) ? t(`admin.settings.headHints.${spec.head}`) : '', rows: [] })
      const block = blocks[blocks.length - 1]!
      const options = (spec.options ?? []).map((o) => (te(`${settingTextKey(key)}.options.${o}`) ? t(`${settingTextKey(key)}.options.${o}`) : o))
      block.rows.push({ setting, spec, hay: fold([textOf(key, 'name') || setting.description || '', textOf(key, 'help'), title, block.head ? t(`admin.settings.heads.${block.head}`) : '', key, ...options].join(' ')) })
    }
    return blocks.length || id === 'advanced' ? { id, icon, title, hint: t(`admin.settings.sections.${id}.hint`), blocks } : null
  }
  const out: Section[] = []
  let advanced: Section | null = null
  for (const def of SETTINGS_SECTIONS) {
    const s = build(def.id, def.keys, def.icon)
    if (def.id === 'advanced') advanced = s
    else if (s) out.push(s)
  }
  // a setting added later and not yet given a place: shown under its stored description
  const other = build('other', settings.filter((s) => !placed.has(s.key) && !SETTINGS_ELSEWHERE.some((k) => s.key.startsWith(k))).map((s) => s.key))
  if (other) out.push(other)
  if (advanced && (advanced.blocks.length || flags.value.length)) out.push(advanced)
  return out
})

// ---------------------------------------------------------------- which section is open
const wanted = ref(typeof route.query.sec === 'string' ? route.query.sec : '')
const current = computed(() => (sections.value.some((s) => s.id === wanted.value) ? wanted.value : sections.value[0]?.id ?? ''))
const body = ref<HTMLElement | null>(null)
const go = (id: string) => {
  wanted.value = id
  void router.replace({ query: { ...route.query, sec: id } })
  // a long section may have been scrolled: the next one starts at its title
  nextTick(() => { if (body.value && body.value.getBoundingClientRect().top < 0) body.value.scrollIntoView({ block: 'start' }) })
}

// ---------------------------------------------------------------- search across every section
const q = ref('')
const words = computed(() => fold(q.value).split(/\s+/).filter(Boolean))
const searching = computed(() => words.value.length > 0)
const hit = (hay: string) => words.value.every((w) => hay.includes(w))
const rowShown = (r: Row) => !searching.value || hit(r.hay)
const blockShown = (b: Block) => b.rows.some(rowShown)
const flagsShown = computed(() => flags.value.filter((f) => !searching.value || hit(f.hay)))
const sectionShown = (s: Section) => (searching.value ? s.blocks.some(blockShown) || (s.id === 'advanced' && flagsShown.value.length > 0) : s.id === current.value)
const matches = computed(() => (searching.value ? sections.value.reduce((n, s) => n + s.blocks.reduce((m, b) => m + b.rows.filter(rowShown).length, 0), 0) + flagsShown.value.length : 0))
const finder = ref<HTMLInputElement | null>(null)
const clearSearch = () => { q.value = ''; finder.value?.focus() }

// ---------------------------------------------------------------- saving one setting
const save = async (key: string, value: unknown, name: string, how: 'saved' | 'on' | 'off' = 'saved'): Promise<SettingSaveResult> => {
  try {
    take((await api.put<{ data: SettingsResponse | SettingItem[] }>('/admin/settings', { settings: { [key]: value } })).data)
    void toastSuccess(t(how === 'on' ? 'admin.settings.turnedOn' : how === 'off' ? 'admin.settings.turnedOff' : 'admin.settings.saved', { name }))
    return { ok: true }
  } catch (e) {
    const errors = parseApiError(e).errors
    // the field's own message, or that of one of its items (`settings.<key>.0`)
    const message = errors[`settings.${key}`] ?? Object.entries(errors).find(([k]) => k.startsWith(`settings.${key}.`))?.[1]
    if (!message) void toastApiError(e)
    return { ok: false, message }
  }
}

// ---------------------------------------------------------------- values typed and not saved yet
const unsaved = reactive(new Set<string>())
const mark = (key: string, dirty: boolean) => { if (dirty) unsaved.add(key); else unsaved.delete(key) }
const pending = (s: Section) => s.blocks.some((b) => b.rows.some((r) => unsaved.has(r.setting.key)))
onBeforeRouteLeave(async () => !unsaved.size || await confirmDialog(t('admin.settings.leave.title'), t('admin.settings.leave.text'), t('admin.settings.leave.yes'), 'warning'))
</script>

<template>
  <EmptyState v-if="failed" icon="alert" :title="$t('admin.settings.loadFailed')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
  <div v-else-if="!data" class="st" aria-busy="true"><span class="skeleton block h-11 max-w-xl rounded-xl" /><div class="st__grid"><span class="skeleton block h-96 rounded-2xl max-lg:hidden" /><span class="skeleton block h-[32rem] rounded-2xl" /></div></div>
  <div v-else class="st">
    <div class="st__find">
      <label class="sr-only" for="st-find">{{ $t('admin.settings.searchLabel') }}</label>
      <UiIcon name="search" class="st__find-icon" />
      <input id="st-find" ref="finder" v-model="q" type="text" inputmode="search" enterkeyhint="search" class="input st__find-in" :placeholder="$t('admin.settings.search')" autocomplete="off" @keydown.esc="q = ''">
    </div>
    <p v-if="searching" class="st__count"><span role="status">{{ $t('common.results', matches) }}</span><button type="button" class="link kbd-focus" @click="clearSearch">{{ $t('admin.settings.clearSearch') }}</button></p>

    <div class="st__grid" :class="searching && 'st__grid--wide'">
      <div v-show="!searching" class="st__side">
        <nav class="card st__nav max-lg:hidden" :aria-label="$t('admin.settings.sectionsNav')">
          <button v-for="s in sections" :key="s.id" type="button" class="st__tab kbd-focus" :class="s.id === current && 'st__tab--on'" :aria-current="s.id === current ? 'true' : undefined" :data-sec="s.id" @click="go(s.id)">
            <span>{{ s.title }}</span><span v-if="pending(s)" class="st__dot"><span class="sr-only">{{ $t('admin.settings.unsavedIn') }}</span></span>
          </button>
        </nav>
        <div class="lg:hidden">
          <label class="label" for="st-sec">{{ $t('admin.settings.pickSection') }}</label>
          <select id="st-sec" class="input" :value="current" @change="go(($event.target as HTMLSelectElement).value)"><option v-for="s in sections" :key="s.id" :value="s.id">{{ s.title }}</option></select>
        </div>
      </div>

      <div ref="body" class="st__body">
        <section v-for="s in sections" v-show="sectionShown(s)" :key="s.id" class="card st-sec" :aria-labelledby="`st-sec-${s.id}`">
          <header class="st-sec__head">
            <UiIcon v-if="s.icon" :name="s.icon" class="st-sec__icon" />
            <div class="min-w-0"><h2 :id="`st-sec-${s.id}`" class="card-title">{{ s.title }}</h2><p class="st-sec__hint">{{ s.hint }}</p></div>
          </header>
          <div v-for="(b, i) in s.blocks" v-show="blockShown(b)" :key="i" class="st-blk">
            <h3 v-if="b.head" class="st-blk__head">{{ $t(`admin.settings.heads.${b.head}`) }}</h3>
            <p v-if="b.hint" class="st-blk__hint">{{ b.hint }}</p>
            <div class="st-rows"><AdminSettingRow v-for="r in b.rows" v-show="rowShown(r)" :key="r.setting.key" :setting="r.setting" :spec="r.spec" :staff="data.staff ?? []" :roles="data.roles ?? []" :save="save" @dirty="mark" /></div>
          </div>
          <div v-if="s.id === 'advanced' && flags.length" v-show="flagsShown.length" class="st-blk">
            <h3 class="st-blk__head">{{ $t('admin.settings.env.title') }}</h3>
            <p class="st-blk__hint">{{ $t('admin.settings.env.hint') }}</p>
            <div class="st-rows">
              <div v-for="f in flags" v-show="flagsShown.includes(f)" :key="f.key" class="st-flag" :data-flag="f.key">
                <div class="min-w-0"><p class="st-flag__name">{{ f.name }}</p><p v-if="f.help" class="st-flag__help">{{ f.help }}</p></div>
                <StateChip :tone="f.on ? 'ok' : 'off'" :icon="f.on ? 'checkCircle' : 'minus'" :label="f.on ? $t('admin.settings.on') : $t('admin.settings.off')" />
              </div>
            </div>
          </div>
        </section>
        <EmptyState v-if="searching && !matches" icon="search" :title="$t('admin.settings.noMatch')" :text="$t('admin.settings.noMatchSub')"><AppButton variant="secondary" @click="clearSearch">{{ $t('admin.settings.clearSearch') }}</AppButton></EmptyState>
      </div>
    </div>
  </div>
</template>

<style scoped>
.st { display: grid; gap: 16px; }
.st__find { position: relative; max-width: 36rem; }
.st__find-icon { position: absolute; inset-block-start: 50%; inset-inline-start: 14px; transform: translateY(-50%); color: rgb(var(--c-muted)); pointer-events: none; }
.st__find-in { padding-inline-start: 42px; }
.st__count { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 16px; min-height: 28px; font-size: 0.875rem; color: rgb(var(--c-muted)); }
.st__grid { display: grid; grid-template-columns: 250px minmax(0, 1fr); gap: 20px; align-items: start; }
.st__grid--wide { grid-template-columns: minmax(0, 1fr); }
.st__nav { position: sticky; inset-block-start: 88px; display: grid; gap: 2px; padding: 8px; }
.st__tab { display: flex; align-items: center; justify-content: space-between; gap: 10px; min-height: 40px; padding: 6px 14px; border-radius: 999px; font-size: 0.875rem; color: rgb(var(--c-text)); text-align: start; transition: background-color 150ms ease-out, color 150ms ease-out; }
.st__tab:hover { background: rgb(var(--c-ink) / 0.05); color: rgb(var(--c-ink)); }
.st__tab--on, .st__tab--on:hover { background: rgb(var(--c-teal-100)); color: rgb(var(--c-ink)); font-weight: 600; }
.st__dot { flex: none; width: 8px; height: 8px; border-radius: 50%; background: rgb(var(--c-warn)); }
.st__body { display: grid; gap: 20px; min-width: 0; scroll-margin-top: 96px; }
.st-sec { padding: 22px 24px 8px; }
.st-sec__head { display: flex; align-items: flex-start; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid rgb(var(--c-border)); }
.st-sec__icon { margin-top: 4px; font-size: 1.25rem; color: rgb(var(--c-teal-700)); }
.st-sec__hint { margin-top: 2px; font-size: 0.875rem; line-height: 1.7; color: rgb(var(--c-muted)); }
.st-blk + .st-blk { border-top: 1px solid rgb(var(--c-border)); }
.st-blk__head { padding-top: 20px; font-size: 0.8125rem; font-weight: 700; color: rgb(var(--c-teal-700)); }
.st-blk__hint { margin-top: 4px; max-width: 42rem; font-size: 0.84375rem; line-height: 1.7; color: rgb(var(--c-muted)); }
.st-blk__head + .st-rows { margin-top: -4px; }
/* the line above the first visible row is clipped away, whichever row a search leaves first */
.st-rows { display: flow-root; overflow-x: visible; overflow-y: clip; }
.st-flag { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 10px 24px; align-items: center; margin-top: -1px; padding-block: 14px; border-top: 1px solid rgb(var(--c-border)); }
.st-flag__name { font-size: 0.9375rem; font-weight: 600; color: rgb(var(--c-ink)); }
.st-flag__help { margin-top: 2px; font-size: 0.84375rem; line-height: 1.7; color: rgb(var(--c-muted)); }
@media (max-width: 1023px) { .st__grid { grid-template-columns: minmax(0, 1fr); } .st__nav { display: none; } }
@media (max-width: 639px) { .st-sec { padding: 18px 16px 4px; } }
@media (prefers-reduced-motion: reduce) { .st__tab { transition: none; } }
</style>
