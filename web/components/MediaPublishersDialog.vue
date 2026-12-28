<script setup lang="ts">
/**
 * Admin → content → news → «ترتيب الجهات»: whose news a visitor sees first in the media centre. A company is known by the
 * name written as the author of its articles; the council's own news is always in the list and can only be moved. A
 * company is dragged by its handle or moved with the two arrows, like every list the council arranges.
 */
import { confirmDialog, toastApiError, toastSuccess } from '~/utils/notify'

interface Company { key?: string; name: string | null; name_en: string | null; count: number }
interface Payload { items: Company[]; others: { name: string; count: number }[] }
const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: []; saved: [] }>()
const { t } = useI18n()
const api = useApi()
const k = (key: string, params: Record<string, unknown> = {}) => t(`admin.content.media.companies.${key}`, params)

const items = ref<Company[] | null>(null)
const others = ref<Payload['others']>([])
const failed = ref(false)
const saving = ref(false)
const pack = (list: Company[]) => list.map((c) => ({ key: c.key, name: c.name, name_en: c.name_en?.trim() || null }))
let stored = ''
const take = (d: Payload) => { items.value = d.items; others.value = d.others; stored = JSON.stringify(pack(d.items)) }
const load = async () => {
  failed.value = false
  try { take((await api.get<{ data: Payload }>('/admin/content/publishers')).data) } catch { failed.value = true }
}
watch(() => props.open, (v) => { if (v) { items.value = null; void load() } }, { immediate: true })

const nameOf = (c: Company) => c.name ?? t('news.council')
const said = ref('')
const listEl = ref<HTMLElement | null>(null)
const moveTo = (from: number, to: number) => {
  const list = items.value!
  if (to < 0 || to >= list.length || to === from) return false
  const [c] = list.splice(from, 1)
  list.splice(to, 0, c!)
  said.value = k('moved', { name: nameOf(c!), n: to + 1 })
  return true
}
/** A moved row is drawn again: the focus goes back to what moved it. */
const refocus = async (at: number, ...selectors: string[]) => {
  await nextTick()
  const row = listEl.value?.children[at]
  for (const sel of selectors) { const el = row?.querySelector<HTMLElement>(sel); if (el) { el.focus(); return } }
}
const step = async (i: number, by: -1 | 1) => { if (moveTo(i, i + by)) await refocus(i + by, `[data-act="${by < 0 ? 'up' : 'down'}"]:not(:disabled)`, '.row-grip') }
const { drag, down, move: follow, end: drop, shift, held } = useRowDrag((from, to) => { moveTo(from, to) })
const onGripKey = async (e: KeyboardEvent, i: number) => {
  // Escape lets go of the row, and only then closes the window
  if (drag.value) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); drop(false) } return }
  const to = { ArrowUp: i - 1, ArrowDown: i + 1 }[e.key]
  if (to === undefined) return
  e.preventDefault()
  if (moveTo(i, to)) await refocus(to, '.row-grip')
}
const remove = (i: number) => {
  const [c] = items.value!.splice(i, 1)
  if (c?.name) others.value = [...others.value, { name: c.name, count: c.count }]
}
/** A new company goes above the council's own news when that closes the list. */
const add = (name: string) => {
  const from = others.value.find((o) => o.name === name)
  if (!from || !items.value) return
  others.value = others.value.filter((o) => o !== from)
  const at = items.value.at(-1)?.key === 'council' ? items.value.length - 1 : items.value.length
  items.value.splice(at, 0, { name: from.name, name_en: null, count: from.count })
}
const dirty = computed(() => !!items.value && JSON.stringify(pack(items.value)) !== stored)
const close = async () => {
  if (dirty.value && !(await confirmDialog(t('calls.guide.leaveTitle'), k('leaveText'), t('calls.guide.leaveYes'), 'warning'))) return
  emit('close')
}
const save = async () => {
  saving.value = true
  try {
    take((await api.put<{ data: Payload }>('/admin/content/publishers', { items: pack(items.value!) })).data)
    void toastSuccess(k('saved'))
    emit('saved')
    emit('close')
  } catch (e) { void toastApiError(e) } finally { saving.value = false }
}
</script>

<template>
  <Modal :open="open" :title="k('title')" size="md" @close="close">
    <p class="text-sm leading-7 text-muted">{{ k('intro') }}</p>
    <EmptyState v-if="failed" icon="alert" class="mt-4" :title="$t('directory.error.title')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <div v-else-if="!items" class="mt-4 space-y-3" aria-busy="true"><span v-for="n in 4" :key="n" class="skeleton block h-16 rounded-xl" /></div>
    <template v-else>
      <ol ref="listEl" class="mpc ord row-drag" :class="drag && 'row-drag--live'">
        <li v-for="(c, i) in items" :key="c.key ?? c.name ?? i" class="ord__row mpc__row" :class="held(i) && 'row-drag__held'" :style="shift(i)">
          <RowGrip :aria-label="k('drag', { name: nameOf(c) })" @pointerdown="down($event, i)" @pointermove="follow" @pointerup="drop(true)" @pointercancel="drop(false)" @keydown="onGripKey($event, i)" />
          <div class="ord__name">
            <span class="min-w-0"><span class="ord__label">{{ nameOf(c) }}</span><span class="ord__note num">{{ c.key === 'council' ? k('councilHint') : $t('news.count', { n: c.count }, c.count) }}</span></span>
          </div>
          <div class="ord__tools">
            <RowArrows :first="i === 0" :last="i === items.length - 1" :up="$t('admin.content.filters.up', { name: nameOf(c) })" :down="$t('admin.content.filters.down', { name: nameOf(c) })" @move="step(i, $event)" />
            <button v-if="c.key !== 'council'" type="button" class="ord__btn ord__btn--danger kbd-focus" :aria-label="k('remove', { name: nameOf(c) })" @click="remove(i)"><UiIcon name="trash" /></button>
          </div>
          <input v-if="c.key !== 'council'" v-model="c.name_en" type="text" dir="ltr" maxlength="120" class="input mpc__en" :placeholder="k('nameEn')" :aria-label="k('nameEnOf', { name: nameOf(c) })">
        </li>
      </ol>
      <label v-if="others.length" class="mt-5 block text-sm font-medium text-ink">{{ k('add') }}
        <select class="input mt-1.5" value="" @change="add(($event.target as HTMLSelectElement).value); ($event.target as HTMLSelectElement).value = ''">
          <option value="">{{ k('choose') }}</option>
          <option v-for="o in others" :key="o.name" :value="o.name">{{ o.name }} ({{ o.count }})</option>
        </select>
        <span class="help mt-1 block font-normal">{{ k('addHelp') }}</span>
      </label>
      <p class="sr-only" aria-live="polite">{{ said }}</p>
    </template>
    <template #footer>
      <AppButton variant="secondary" @click="close">{{ $t('common.cancel') }}</AppButton>
      <AppButton :disabled="!dirty || saving" :loading="saving" @click="save">{{ k('save') }}</AppButton>
    </template>
  </Modal>
</template>

<style scoped>
.mpc { margin-top: 16px; }
/* a company: the shared row (assets/css/main.css, `ord`), and under its name the field of its English name */
.mpc__row { display: grid; grid-template-columns: 40px minmax(0, 1fr) auto; align-items: center; gap: 0 8px; padding-block: 6px; }
.mpc__en { grid-column: 2 / -1; height: 44px; margin-block: 2px 6px; }
</style>
