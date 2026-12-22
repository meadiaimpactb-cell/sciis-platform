<script setup lang="ts">
/**
 * CALL — adding an opportunity by hand (its source: the internal team), or correcting one. An opportunity of the team is
 * filled from the answers the applications offered, so it filters and scores like the imported ones; an imported
 * application is corrected as it was written, field by field.
 */
import type { CallField, CallFormSpec, CallLead } from '~/utils/calls'
import { parseApiError } from '~/utils/apiError'
import { toastApiError, toastSuccess } from '~/utils/notify'

const props = defineProps<{ open: boolean, lead: CallLead | null, fields: CallField[], spec: CallFormSpec }>()
const emit = defineEmits<{ (e: 'close'): void, (e: 'saved', lead: CallLead): void }>()
const { t } = useI18n()
const api = useApi()

/** The order the council's form asks in. */
const ORDER = [
  'name', 'entity_type', 'sector', 'licence_no', 'founded_on', 'region', 'city', 'contact_name', 'contact_role', 'phone', 'email',
  'ownership', 'asset_types', 'asset_count', 'total_value', 'utilisation', 'solvency', 'partnership', 'team_commitment', 'data_commitment', 'goals',
  'top_asset', 'description', 'reason', 'team',
]
const KIND: Record<string, 'date' | 'tel' | 'email'> = { founded_on: 'date', phone: 'tel', email: 'email' }
const structured = computed(() => !props.lead || props.lead.origin === 'manual')
const form = ref<Record<string, string>>({})
const many = ref<Record<string, string[]>>({})
const errors = ref<Record<string, string>>({})
const busy = ref(false)
const max = (key: string) => props.fields.find((f) => f.key === key)?.max ?? 190
const split = (v: string) => v.split(/,\s*/).map((x) => x.trim()).filter(Boolean)

watch(() => props.open, (v) => {
  if (!v) return
  const keys = structured.value ? ORDER : props.fields.map((f) => f.key)
  form.value = Object.fromEntries(keys.map((k) => [k, props.lead?.fields[k] ?? '']))
  many.value = Object.fromEntries(props.spec.many.map((k) => [k, split(form.value[k] ?? '')]))
  errors.value = {}
}, { immediate: true })

/** A city chosen from another region's list goes with that region; one that was typed stays. */
const set = (key: string, value: string) => {
  form.value[key] = value
  const own = props.spec.cities[value]
  const city = form.value.city ?? ''
  if (key === 'region' && own && city && !own.includes(city) && Object.values(props.spec.cities).flat().includes(city)) form.value.city = ''
}

const items = computed(() => ORDER.map((key) => {
  const choices = props.spec.choices[key]
  const required = props.spec.required.includes(key)
  const label = t(`calls.form.labels.${key}`)
  if (props.spec.many.includes(key)) return { key, label, required, as: 'many' as const, options: [...new Set([...(choices ?? []), ...(many.value[key] ?? [])])].map((o) => ({ value: o, label: o })) }
  if (key === 'city') {
    const own = props.spec.cities[form.value.region ?? '']
    return { key, label, required, as: 'choice' as const, options: own ?? [], groups: own ? null : props.spec.cities, other: true }
  }
  // a region is one of the thirteen: «other» shows only for one written differently before
  if (choices) return { key, label, required, as: 'choice' as const, options: choices, groups: null, other: key !== 'region' }
  return { key, label, required, as: props.spec.long.includes(key) ? 'long' as const : 'text' as const }
}))

const save = async () => {
  errors.value = {}
  const body = { ...form.value }
  if (structured.value) {
    for (const k of props.spec.many) body[k] = (many.value[k] ?? []).join(', ')
    for (const k of props.spec.required) if (!body[k]?.trim()) errors.value[k] = t('calls.form.required')
    if (Object.keys(errors.value).length) {
      void nextTick(() => document.querySelector<HTMLElement>('#call-lead-form [aria-invalid=true]')?.focus())
      return
    }
  }
  busy.value = true
  try {
    const { data } = props.lead ? await api.put<{ data: CallLead }>(`/admin/calls/${props.lead.id}/fields`, body) : await api.post<{ data: CallLead }>('/admin/calls', body)
    toastSuccess(props.lead ? t('calls.form.updated') : t('calls.form.added', { source: t('calls.origin.manual') }))
    emit('saved', data)
  } catch (e) {
    errors.value = parseApiError(e).errors
    if (!Object.keys(errors.value).length) void toastApiError(e)
  } finally { busy.value = false }
}
</script>

<template>
  <Modal :open="open" :title="$t(lead ? 'calls.form.editTitle' : 'calls.form.addTitle')" drawer @close="$emit('close')">
    <form id="call-lead-form" class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="save">
      <template v-if="structured">
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm leading-6 text-t2 sm:col-span-2">{{ $t('calls.origin.label') }}<span class="cat-chip src-manual">{{ $t('calls.origin.manual') }}</span><span>{{ $t('calls.form.intro') }}</span></p>
        <template v-for="f in items" :key="f.key">
          <FormField v-if="f.as === 'many'" v-model="many[f.key]" class="sm:col-span-2" type="chips" :name="f.key" :label="f.label" :options="f.options" :error="errors[f.key]" />
          <CallsChoice v-else-if="f.as === 'choice'" :model-value="form[f.key] ?? ''" :name="f.key" :label="f.label" :options="f.options" :groups="f.groups" :other="f.other" :required="f.required" :error="errors[f.key]" @update:model-value="(v) => set(f.key, v)" />
          <FormField v-else v-model="form[f.key]" :class="(f.as === 'long' || f.key === 'name') && 'sm:col-span-2'" :name="f.key" :label="f.label" :type="f.as === 'long' ? 'textarea' : KIND[f.key] ?? 'text'" :rows="3" :maxlength="f.as === 'long' ? max(f.key) : undefined" :required="f.required" :ltr="f.key === 'email' || f.key === 'phone'" autocomplete="off" :error="errors[f.key]" />
        </template>
      </template>
      <template v-else>
        <FormField v-for="f in fields" :key="f.key" v-model="form[f.key]" :class="(f.long || f.key === 'name') && 'sm:col-span-2'" :name="f.key" :label="f.label" :type="f.long ? 'textarea' : f.key === 'email' ? 'email' : f.key === 'phone' ? 'tel' : 'text'" :rows="2" :maxlength="f.max" :required="f.key === 'name'" :ltr="f.key === 'email' || f.key === 'phone'" :error="errors[f.key]" />
      </template>
    </form>
    <template #footer><AppButton variant="secondary" @click="$emit('close')">{{ $t('common.cancel') }}</AppButton><AppButton type="submit" form="call-lead-form" :loading="busy">{{ $t(lead ? 'calls.form.submitEdit' : 'calls.form.submitAdd') }}</AppButton></template>
  </Modal>
</template>
