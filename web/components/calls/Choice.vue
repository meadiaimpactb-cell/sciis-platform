<script setup lang="ts">
/**
 * CALL — one answer chosen from those the applications gave, with «أخرى (اكتبها)» for one that is not among them. `groups`
 * shows the choices under headings (the cities of every region, while no region is chosen).
 */
const props = defineProps<{
  modelValue: string, name: string, label: string, options: string[], groups?: Record<string, string[]> | null
  required?: boolean, other?: boolean, error?: string
}>()
const emit = defineEmits<{ (e: 'update:modelValue', v: string): void }>()
const OTHER = '__other'
const uid = useId()
const known = computed(() => (props.groups ? Object.values(props.groups).flat() : props.options))
// «other» stays open while its box is being typed in, even when the words happen to match a choice
const typing = ref(!!props.modelValue && !known.value.includes(props.modelValue))
watch(() => props.modelValue, (v) => { if (!v) typing.value = false; else if (!known.value.includes(v)) typing.value = true })
const picked = computed(() => (typing.value ? OTHER : props.modelValue))
const box = ref<HTMLInputElement | null>(null)
const choose = (e: Event) => {
  const v = (e.target as HTMLSelectElement).value
  typing.value = v === OTHER
  emit('update:modelValue', v === OTHER ? '' : v)
  if (v === OTHER) void nextTick(() => box.value?.focus())
}
</script>

<template>
  <div class="min-w-0">
    <label class="label" :for="`${uid}-s`">{{ label }} <span v-if="required" class="ms-0.5 text-danger" aria-hidden="true">*</span> <span v-else class="ms-1 text-xs font-normal text-muted">({{ $t('common.optional') }})</span></label>
    <select :id="`${uid}-s`" class="input" :class="error && !typing && 'input-error'" :name="name" :value="picked" :required="required" :aria-invalid="!!error && !typing" :aria-describedby="error ? `${uid}-e` : undefined" @change="choose">
      <option value="">{{ $t('calls.form.choose') }}</option>
      <template v-if="groups"><optgroup v-for="(list, group) in groups" :key="group" :label="group"><option v-for="o in list" :key="o" :value="o">{{ o }}</option></optgroup></template>
      <template v-else><option v-for="o in options" :key="o" :value="o">{{ o }}</option></template>
      <option v-if="other || typing" :value="OTHER">{{ $t('calls.form.other') }}</option>
    </select>
    <input v-if="typing" ref="box" class="input mt-1.5" :class="error && 'input-error'" :value="modelValue" :name="`${name}_other`" maxlength="150" dir="auto" :placeholder="$t('calls.form.otherPh')" :aria-label="$t('calls.form.otherOf', { field: label })" :required="required" :aria-invalid="!!error" :aria-describedby="error ? `${uid}-e` : undefined" @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)">
    <p v-if="error" :id="`${uid}-e`" class="error-text" role="alert">{{ error }}</p>
  </div>
</template>
