<script setup lang="ts">
/** First visit: the profile is opened from an existing application (its data is copied in) or from a new name. */
import { toastApiError, toastSuccess } from '~/utils/notify'

const props = defineProps<{ kind: 'startup' | 'owner' }>()
const { t } = useI18n()
const api = useApi()
const localePath = useLocalePath()
const { state, load } = useCompany()
const { data: options } = useDirectoryOptions()
const from = ref<string>(state.value.applications[0]?.id ?? 'new')
const name = ref('')
const category = ref('')
const busy = ref(false)
const error = ref('')
const create = async () => {
  error.value = ''
  if (from.value === 'new' && name.value.trim().length < 2) { error.value = t('ws.start.nameRequired'); return }
  if (props.kind === 'owner' && !category.value) { error.value = t('ws.start.categoryRequired'); return }
  busy.value = true
  try {
    await api.post('/me/listings', {
      type: props.kind === 'startup' ? 'startup' : 'opportunity',
      category: props.kind === 'owner' ? category.value : null,
      ...(from.value === 'new' ? { name: name.value.trim() } : { application_id: from.value }),
    })
    await load(true)
    toastSuccess(t('ws.start.done'))
    await navigateTo(localePath(`/app/${props.kind}/profile`))
  } catch (e) { void toastApiError(e) } finally { busy.value = false }
}
</script>

<template>
  <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
    <SectionCard :title="$t(`ws.start.title.${kind}`)" :sub="$t(`ws.start.lead.${kind}`)">
      <fieldset v-if="state.applications.length" class="space-y-2">
        <legend class="mb-2 font-semibold text-ink">{{ $t('ws.start.from') }}</legend>
        <label v-for="a in state.applications" :key="a.id" class="flex cursor-pointer items-center gap-3 rounded-2xl border border-border p-4" :class="from === a.id && 'border-accent bg-teal-50'">
          <input v-model="from" type="radio" name="from" :value="a.id" class="accent-[rgb(var(--c-teal-700))]">
          <span class="min-w-0 flex-1"><span class="block font-medium text-ink">{{ a.name }}</span><span class="text-sm text-muted"><bdi v-if="a.reference_no" class="num">{{ a.reference_no }}</bdi><template v-if="a.reference_no"><i class="sep" aria-hidden="true" /></template>{{ a.status_label }}</span></span>
        </label>
        <label class="flex cursor-pointer items-center gap-3 rounded-2xl border border-border p-4" :class="from === 'new' && 'border-accent bg-teal-50'"><input v-model="from" type="radio" name="from" value="new" class="accent-[rgb(var(--c-teal-700))]"><span class="font-medium text-ink">{{ $t('ws.start.new') }}</span></label>
      </fieldset>
      <div class="mt-5 grid gap-4 sm:grid-cols-2">
        <FormField v-if="from === 'new'" v-model="name" name="name" :label="$t(`ws.start.name.${kind}`)" required :maxlength="190" />
        <FormField v-if="kind === 'owner'" v-model="category" name="category" type="select" :label="$t('ws.f.category')" required :options="(options?.categories ?? []).map((c) => ({ value: c.key, label: c.label }))" />
      </div>
      <p v-if="error" class="mt-3 text-sm text-danger" role="alert">{{ error }}</p>
      <AppButton class="mt-6" :loading="busy" @click="create">{{ $t('ws.start.cta') }}</AppButton>
    </SectionCard>
    <SectionCard :title="$t('ws.start.howTitle')">
      <ol class="space-y-3 text-sm text-t2"><li v-for="n in 4" :key="n" class="flex gap-3"><span class="num grid h-7 w-7 shrink-0 place-items-center rounded-full bg-teal-50 font-semibold text-accent-text">{{ n }}</span><span>{{ $t(`ws.start.how.${n}`) }}</span></li></ol>
    </SectionCard>
  </div>
</template>
