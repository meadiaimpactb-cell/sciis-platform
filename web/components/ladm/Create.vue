<script setup lang="ts">
/** Opens a directory profile for an application that has none yet: the answers already given become its first draft. */
import { toastApiError, toastSuccess } from '~/utils/notify'

interface Candidate { id: string, name: string, reference_no: string | null, status_label: string, owner: string | null }
const emit = defineEmits<{ close: [] }>()
const { t } = useI18n()
const api = useApi()
const localePath = useLocalePath()
const { data: options } = useDirectoryOptions()
const q = ref('')
const { data, loading, refresh } = useAsyncResource(() => api.get<{ data: Candidate[] }>('/admin/listings/candidates', { q: q.value.trim() || undefined }).then((r) => r.data))
let timer: ReturnType<typeof setTimeout>
watch(q, () => { clearTimeout(timer); timer = setTimeout(() => void refresh(), 300) })
const form = reactive({ application_id: '', type: 'opportunity', category: '', deal_status: 'open', opens_on: '' })
const busy = ref(false)
const ready = computed(() => !!form.application_id && (form.type === 'startup' || !!form.category))
const create = async () => {
  if (!ready.value) return
  busy.value = true
  try {
    const r = await api.post<{ data: { id: string } }>('/admin/listings', {
      application_id: form.application_id, type: form.type,
      ...(form.type === 'opportunity' ? { category: form.category, deal_status: form.deal_status, opens_on: (form.deal_status === 'coming_soon' && form.opens_on) || null } : { category: null }),
    })
    toastSuccess(t('ladm.create.done'))
    emit('close')
    await navigateTo(localePath(`/app/admin/listings/${r.data.id}?tab=edit`))
  } catch (e) { void toastApiError(e) } finally { busy.value = false }
}
</script>

<template>
  <Modal open :title="$t('ladm.create.title')" @close="emit('close')">
    <p class="text-t2">{{ $t('ladm.create.lead') }}</p>
    <input v-model="q" type="search" class="input mt-4" :placeholder="$t('ladm.create.search')" :aria-label="$t('ladm.create.search')">
    <div v-if="loading && !data" class="mt-3 space-y-2"><span v-for="i in 3" :key="i" class="skeleton block h-14 rounded-2xl" /></div>
    <p v-else-if="!data?.length" class="mt-4 text-muted">{{ $t('ladm.create.none') }}</p>
    <fieldset v-else class="mt-3 max-h-72 space-y-2 overflow-y-auto pe-1">
      <legend class="sr-only">{{ $t('ladm.create.search') }}</legend>
      <label v-for="c in data" :key="c.id" class="flex cursor-pointer items-center gap-3 rounded-2xl border border-border p-3" :class="form.application_id === c.id && 'border-accent bg-teal-50'">
        <input v-model="form.application_id" type="radio" name="application" :value="c.id" class="accent-navy">
        <span class="min-w-0"><span class="block font-medium text-ink">{{ c.name }}</span><span class="text-sm text-muted"><bdi v-if="c.reference_no" class="num">{{ c.reference_no }}</bdi><i class="sep" aria-hidden="true" />{{ [c.status_label, c.owner].filter(Boolean).join(' | ') }}</span></span>
      </label>
    </fieldset>
    <div class="mt-5 grid gap-4 sm:grid-cols-2">
      <FormField v-model="form.type" type="select" name="type" required :label="$t('ladm.type')" :options="['startup', 'opportunity'].map((k) => ({ value: k, label: $t(`ladm.types.${k}`) }))" />
      <FormField v-if="form.type === 'opportunity'" v-model="form.category" type="select" name="category" required :label="$t('ws.f.category')" :options="(options?.categories ?? []).map((c) => ({ value: c.key, label: c.label }))" />
    </div>
    <div v-if="form.type === 'opportunity'" class="mt-5">
      <LadmDeal v-model="form.deal_status" v-model:opens-on="form.opens_on" />
      <p class="help">{{ $t('ladm.create.dealHelp') }}</p>
    </div>
    <div class="mt-6 flex justify-end gap-2"><AppButton variant="ghost" @click="emit('close')">{{ $t('common.cancel') }}</AppButton><AppButton :disabled="!ready" :loading="busy" @click="create">{{ $t('ladm.create.cta') }}</AppButton></div>
  </Modal>
</template>
