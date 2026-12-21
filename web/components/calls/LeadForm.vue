<script setup lang="ts">
/** CALL — adding an organisation by hand, or correcting what its application said. */
import type { CallField, CallLead } from '~/utils/calls'
import { parseApiError } from '~/utils/apiError'
import { toastApiError, toastSuccess } from '~/utils/notify'

const props = defineProps<{ open: boolean, lead: CallLead | null, fields: CallField[] }>()
const emit = defineEmits<{ (e: 'close'): void, (e: 'saved', lead: CallLead): void }>()
const { t } = useI18n()
const api = useApi()
const form = ref<Record<string, string>>({})
const errors = ref<Record<string, string>>({})
const busy = ref(false)
watch(() => props.open, (v) => { if (v) { form.value = Object.fromEntries(props.fields.map((f) => [f.key, props.lead?.fields[f.key] ?? ''])); errors.value = {} } }, { immediate: true })
const save = async () => {
  busy.value = true
  errors.value = {}
  try {
    const { data } = props.lead ? await api.put<{ data: CallLead }>(`/admin/calls/${props.lead.id}/fields`, form.value) : await api.post<{ data: CallLead }>('/admin/calls', form.value)
    toastSuccess(t(props.lead ? 'calls.form.updated' : 'calls.form.added'))
    emit('saved', data)
  } catch (e) {
    errors.value = parseApiError(e).errors
    if (!Object.keys(errors.value).length) void toastApiError(e)
  } finally { busy.value = false }
}
</script>

<template>
  <Modal :open="open" :title="$t(lead ? 'calls.lead.edit' : 'calls.form.add')" drawer @close="$emit('close')">
    <form id="call-lead-form" class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="save">
      <FormField v-for="f in fields" :key="f.key" v-model="form[f.key]" :class="(f.long || f.key === 'name') && 'sm:col-span-2'" :name="f.key" :label="f.label" :type="f.long ? 'textarea' : f.key === 'email' ? 'email' : f.key === 'phone' ? 'tel' : 'text'" :rows="2" :maxlength="f.max" :required="f.key === 'name'" :ltr="f.key === 'email' || f.key === 'phone'" :error="errors[f.key]" />
    </form>
    <template #footer><AppButton variant="secondary" @click="$emit('close')">{{ $t('common.cancel') }}</AppButton><AppButton type="submit" form="call-lead-form" :loading="busy">{{ $t('common.save') }}</AppButton></template>
  </Modal>
</template>
