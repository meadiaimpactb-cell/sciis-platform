<script setup lang="ts">
/**
 * Admin → content → news → «ترتيب الجهات»: whose news a visitor sees first in the media centre. A company is known by the
 * name written as the author of its articles; the council's own news is always in the list and can only be moved.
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
const move = (i: number, by: -1 | 1) => {
  const list = items.value!
  ;[list[i], list[i + by]] = [list[i + by]!, list[i]!]
  said.value = k('moved', { name: nameOf(list[i + by]!), n: i + by + 1 })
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
      <ol class="mpc">
        <li v-for="(c, i) in items" :key="c.key ?? c.name ?? i">
          <span class="mpc__no num" aria-hidden="true">{{ i + 1 }}</span>
          <div class="min-w-0">
            <p class="font-semibold text-ink">{{ nameOf(c) }}</p>
            <p class="num text-sm text-muted">{{ c.key === 'council' ? k('councilHint') : $t('news.count', { n: c.count }, c.count) }}</p>
            <input v-if="c.key !== 'council'" v-model="c.name_en" type="text" dir="ltr" maxlength="120" class="input mt-2 !h-11" :placeholder="k('nameEn')" :aria-label="k('nameEnOf', { name: nameOf(c) })">
          </div>
          <span class="flex shrink-0">
            <button type="button" class="icon-btn kbd-focus" :disabled="i === 0" :aria-label="$t('admin.content.filters.up', { name: nameOf(c) })" @click="move(i, -1)"><UiIcon name="chevron-up" /></button>
            <button type="button" class="icon-btn kbd-focus" :disabled="i === items.length - 1" :aria-label="$t('admin.content.filters.down', { name: nameOf(c) })" @click="move(i, 1)"><UiIcon name="chevron-down" /></button>
            <button v-if="c.key !== 'council'" type="button" class="icon-btn kbd-focus hover:!text-danger" :aria-label="k('remove', { name: nameOf(c) })" @click="remove(i)"><UiIcon name="trash" /></button>
          </span>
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
.mpc { margin-top: 16px; border-block: 1px solid rgb(var(--c-border)); }
.mpc li { display: grid; grid-template-columns: 28px minmax(0, 1fr) auto; align-items: start; gap: 12px; padding-block: 14px; }
.mpc li + li { border-top: 1px solid rgb(var(--c-border)); }
.mpc__no { font-weight: 700; line-height: 1.75; color: rgb(var(--c-muted)); }
</style>
