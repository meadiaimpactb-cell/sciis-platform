<script setup lang="ts">
/**
 * Admin → content → «التصفية وطلب الاتصال»: which criteria open each directory as the quick search, which stay in the bar
 * under it, which are hidden, and their order; and whether visitors can ask for a call.
 */
import { confirmDialog, toastApiError, toastSuccess } from '~/utils/notify'

type Place = 'quick' | 'bar' | 'hidden'
type Kind = 'opportunities' | 'startups'
interface Item { key: string, place: Place }
interface Directory { quick_open: boolean, items: Item[], defaults: Item[] }
interface Payload { call_request_open: boolean, directories: Record<Kind, Directory>, bar_only: string[], max_quick: number }
const { t, te } = useI18n()
const api = useApi()
const auth = useAuthStore()
const localePath = useLocalePath()
const KINDS: Kind[] = ['opportunities', 'startups']
const PLACES: Place[] = ['quick', 'bar', 'hidden']
const data = ref<Payload | null>(null)
const failed = ref(false)
const saving = ref(false)
let stored = ''
const pack = (d: Payload) => ({ call_request_open: d.call_request_open, directories: Object.fromEntries(KINDS.map((k) => [k, { quick_open: d.directories[k].quick_open, items: d.directories[k].items }])) })
const take = (d: Payload) => { data.value = d; stored = JSON.stringify(pack(d)) }
const load = async () => { failed.value = false; try { take((await api.get<{ data: Payload }>('/admin/visitor-filters')).data) } catch { failed.value = true } }
onMounted(load)
const dirty = computed(() => !!data.value && JSON.stringify(pack(data.value)) !== stored)
const name = (kind: Kind, key: string) => (kind === 'startups' && key === 'amount_lte' ? t('directory.filter.amount_sought') : te(`directory.finder.label.${key}`) ? t(`directory.finder.label.${key}`) : t(`directory.filter.${key}`))
const quickCount = (kind: Kind) => data.value!.directories[kind].items.filter((i) => i.place === 'quick').length
const allowed = (kind: Kind, item: Item, place: Place) => place !== 'quick' || item.place === 'quick' || (!data.value!.bar_only.includes(item.key) && quickCount(kind) < data.value!.max_quick)
const said = ref('')
const move = (kind: Kind, i: number, by: -1 | 1) => {
  const items = data.value!.directories[kind].items
  const j = i + by
  if (j < 0 || j >= items.length) return
  ;[items[i], items[j]] = [items[j]!, items[i]!]
  said.value = t('admin.content.filters.moved', { name: name(kind, items[j]!.key), n: j + 1 })
}
const restore = async (kind: Kind) => {
  if (!(await confirmDialog(t('admin.content.filters.restoreTitle'), t('admin.content.filters.restoreText'), t('admin.content.filters.restore'), 'warning'))) return
  const d = data.value!.directories[kind]
  d.items = d.defaults.map((i) => ({ ...i }))
  d.quick_open = true
}
const save = async () => {
  saving.value = true
  try {
    take((await api.put<{ data: Payload }>('/admin/visitor-filters', pack(data.value!))).data)
    void toastSuccess(t('admin.content.filters.saved'))
  } catch (e) { void toastApiError(e) } finally { saving.value = false }
}
onBeforeRouteLeave(async () => !dirty.value || await confirmDialog(t('calls.guide.leaveTitle'), t('admin.content.filters.leaveText'), t('calls.guide.leaveYes'), 'warning'))
</script>

<template>
  <EmptyState v-if="failed" icon="alert" :title="$t('directory.error.title')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
  <div v-else-if="!data" class="space-y-5" aria-busy="true"><span class="skeleton block h-32 rounded-2xl" /><span class="skeleton block h-96 rounded-2xl" /></div>
  <div v-else class="space-y-6">
    <SectionCard :title="$t('admin.content.filters.call.title')" :sub="$t('admin.content.filters.call.sub')">
      <label class="flex min-h-11 cursor-pointer items-center gap-3 font-medium text-ink"><input v-model="data.call_request_open" type="checkbox" class="h-5 w-5 accent-navy">{{ $t('admin.content.filters.call.open') }}</label>
      <div class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-sm">
        <NuxtLink :to="localePath('/request-call')" target="_blank" class="link inline-flex min-h-11 items-center">{{ $t('admin.content.filters.call.view') }}</NuxtLink>
        <NuxtLink v-if="auth.canAny('calls.manage')" :to="localePath('/app/admin/calls/guide')" class="link inline-flex min-h-11 items-center">{{ $t('admin.content.filters.call.guide') }}</NuxtLink>
      </div>
    </SectionCard>

    <SectionCard v-for="kind in KINDS" :key="kind" :title="$t(`admin.content.filters.${kind}`)" :sub="$t('admin.content.filters.sub', { max: data.max_quick })">
      <label class="flex min-h-11 cursor-pointer items-center gap-3 font-medium text-ink"><input v-model="data.directories[kind].quick_open" type="checkbox" class="h-5 w-5 accent-navy">{{ $t('admin.content.filters.quickOpen') }}</label>
      <ol class="mt-3 divide-y divide-border border-y border-border">
        <li v-for="(item, i) in data.directories[kind].items" :key="item.key" class="vf" :class="item.place === 'hidden' && 'vf--off'">
          <span class="vf__name">{{ name(kind, item.key) }}</span>
          <select v-model="item.place" class="input vf__place" :aria-label="$t('admin.content.filters.placeOf', { name: name(kind, item.key) })"><option v-for="p in PLACES" :key="p" :value="p" :disabled="!allowed(kind, item, p)">{{ $t(`admin.content.filters.place.${p}`) }}</option></select>
          <span class="flex">
            <button type="button" class="icon-btn kbd-focus" :disabled="i === 0" :aria-label="$t('admin.content.filters.up', { name: name(kind, item.key) })" @click="move(kind, i, -1)"><UiIcon name="chevron-up" /></button>
            <button type="button" class="icon-btn kbd-focus" :disabled="i === data.directories[kind].items.length - 1" :aria-label="$t('admin.content.filters.down', { name: name(kind, item.key) })" @click="move(kind, i, 1)"><UiIcon name="chevron-down" /></button>
          </span>
        </li>
      </ol>
      <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-muted">
        <p>{{ $t('admin.content.filters.members') }}</p>
        <span class="flex flex-wrap gap-2"><AppButton size="sm" variant="ghost" @click="restore(kind)">{{ $t('admin.content.filters.restore') }}</AppButton><AppButton size="sm" variant="secondary" :href="localePath(`/${kind}`)" target="_blank">{{ $t('admin.content.filters.view') }}</AppButton></span>
      </div>
    </SectionCard>
    <p class="sr-only" role="status">{{ said }}</p>
    <div class="flex flex-wrap items-center justify-end gap-4"><p v-if="dirty" class="text-sm text-t2">{{ $t('admin.content.filters.unsaved') }}</p><AppButton :loading="saving" :disabled="!dirty" @click="save">{{ $t('common.save') }}</AppButton></div>
  </div>
</template>

<style scoped>
.vf { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 15rem) auto; align-items: center; gap: 8px 16px; padding-block: 8px; }
.vf__name { font-weight: 500; color: rgb(var(--c-ink)); }
.vf--off .vf__name { color: rgb(var(--c-muted)); }
.vf .icon-btn:disabled { opacity: 0.35; cursor: not-allowed; }
@media (max-width: 639px) { .vf { grid-template-columns: minmax(0, 1fr) auto; } .vf__place { grid-column: 1 / -1; order: 3; } }
</style>
