<script setup lang="ts">
import { ZOD_FORM_KEY } from '~/utils/formContext'
import type { GlossaryKey } from '~/utils/glossary'
/**
 * Form field wrapper with label, help, error, and a11y wiring. Supports input/textarea/select/checkbox/chips via `type`.
 * Works with v-model. Options: {value,label}[]
 */
const props = withDefaults(
  defineProps<{
    modelValue?: unknown
    label?: string
    name: string
    type?: 'text' | 'email' | 'tel' | 'password' | 'number' | 'url' | 'date' | 'datetime-local' | 'textarea' | 'select' | 'checkbox' | 'chips' | 'radio-cards'
    placeholder?: string
    help?: string
    error?: string
    required?: boolean
    disabled?: boolean
    options?: { value: string | number; label: string; hint?: string }[]
    rows?: number
    maxlength?: number
    autocomplete?: string
    ltr?: boolean
    min?: number
    max?: number
    step?: number
    /** UX — plain-language "?" beside the label: a glossary key, or free text */
    tipKey?: GlossaryKey
    tip?: string
  }>(),
  { type: 'text', required: false, disabled: false, rows: 4 },
)
const emit = defineEmits<{ (e: 'update:modelValue', v: unknown): void; (e: 'blur'): void }>()
// Standard verification layer: validate on blur (and on submit), not on every keystroke.
const zodForm = inject(ZOD_FORM_KEY, null)
const onBlur = () => {
  emit('blur')
  if (zodForm?.has(props.name)) void zodForm.validateField(props.name)
}
const id = `f-${props.name.replace(/[^a-z0-9_-]/gi, '-')}-${useId()}`
const errId = `${id}-err`
const helpId = `${id}-help`
// UX-04 — only reference what is rendered: outside checkboxes the help text is replaced by the error.
const describedBy = computed(() => (props.type === 'checkbox' ? [props.error ? errId : null, props.help ? helpId : null] : [props.error ? errId : props.help ? helpId : null]).filter(Boolean).join(' ') || undefined)
/** Radio cards: arrow keys move the choice (and focus) like native radios; one tab stop for the group. */
const radioRefs = ref<HTMLButtonElement[]>([])
const onRadioKey = (e: KeyboardEvent) => {
  const opts = props.options ?? []
  if (!opts.length) return
  const fwd = ['ArrowDown', 'ArrowLeft', 'ArrowRight', 'ArrowUp'].includes(e.key)
  if (!fwd) return
  e.preventDefault()
  const rtl = typeof document !== 'undefined' && document.documentElement.dir === 'rtl'
  const step = e.key === 'ArrowDown' || e.key === (rtl ? 'ArrowLeft' : 'ArrowRight') ? 1 : -1
  const cur = Math.max(0, opts.findIndex((o) => o.value === props.modelValue))
  const next = (cur + step + opts.length) % opts.length
  emit('update:modelValue', opts[next].value)
  nextTick(() => radioRefs.value[next]?.focus())
}
const radioTabindex = (v: string | number, i: number) => (props.modelValue === v || (i === 0 && !(props.options ?? []).some((o) => o.value === props.modelValue)) ? 0 : -1)

const onInput = (e: Event) => {
  const el = e.target as HTMLInputElement
  if (props.type === 'number') emit('update:modelValue', el.value === '' ? null : Number(el.value))
  else emit('update:modelValue', el.value)
}
const toggleChip = (v: string | number) => {
  const arr = Array.isArray(props.modelValue) ? [...(props.modelValue as (string | number)[])] : []
  const i = arr.indexOf(v)
  if (i >= 0) arr.splice(i, 1)
  else arr.push(v)
  emit('update:modelValue', arr)
}
const chipActive = (v: string | number) => Array.isArray(props.modelValue) && (props.modelValue as unknown[]).includes(v)
const charCount = computed(() => (typeof props.modelValue === 'string' ? props.modelValue.length : 0))
</script>

<template>
  <div class="min-w-0">
    <!-- checkbox -->
    <label v-if="type === 'checkbox'" :for="id" class="flex items-start gap-3 py-1.5 -my-1.5 cursor-pointer select-none" :class="disabled && 'opacity-60 cursor-not-allowed'">
      <input :id="id" type="checkbox" :name="name" :checked="!!modelValue" :disabled="disabled" :aria-invalid="!!error" :aria-required="required || undefined" :aria-describedby="describedBy" class="mt-1 h-4 w-4 shrink-0 cursor-pointer rounded accent-navy disabled:cursor-not-allowed" @change="emit('update:modelValue', ($event.target as HTMLInputElement).checked)" />
      <span class="text-sm text-ink leading-6">
        <slot name="label">{{ label }}</slot>
        <span v-if="required" class="text-danger ms-0.5" aria-hidden="true">*</span>
        <span v-if="help" :id="helpId" class="block text-xs text-muted">{{ help }}</span>
        <span v-if="error" :id="errId" class="block text-xs text-danger" role="alert">{{ error }}</span>
      </span>
    </label>

    <template v-else>
      <!-- the "?" sits beside the label, not inside it, so it never becomes part of the field's accessible name -->
      <div v-if="label" class="flex items-center mb-1.5">
        <label :for="type === 'chips' || type === 'radio-cards' ? undefined : id" :id="type === 'chips' || type === 'radio-cards' ? `${id}-label` : undefined" class="label !mb-0">
          {{ label }}
          <span v-if="required" class="text-danger ms-0.5" aria-hidden="true">*</span>
          <span v-else-if="!required && type !== 'chips'" class="text-xs text-muted font-normal ms-1">({{ $t('common.optional') }})</span>
          <span v-if="required && (type === 'chips' || type === 'radio-cards')" class="sr-only">({{ $t('common.required') }})</span>
        </label>
        <HelpTip v-if="tipKey || tip" :k="tipKey" :text="tip" :title="tip ? label : undefined" />
      </div>

      <!-- textarea -->
      <textarea v-if="type === 'textarea'" :id="id" :name="name" :value="(modelValue as string) ?? ''" :placeholder="placeholder" :rows="rows" :maxlength="maxlength" :disabled="disabled" :required="required" :aria-invalid="!!error" :aria-describedby="describedBy" class="input resize-y" :class="[error && 'input-error', ltr && 'ltr text-start']" :dir="ltr ? 'ltr' : undefined" @input="onInput" @blur="onBlur" />

      <!-- select -->
      <select v-else-if="type === 'select'" :id="id" :name="name" :value="(modelValue as string | number) ?? ''" :disabled="disabled" :required="required" :aria-invalid="!!error" :aria-describedby="describedBy" class="input" :class="[error && 'input-error']" @change="emit('update:modelValue', ($event.target as HTMLSelectElement).value || null)" @blur="onBlur">
        <option value="">{{ placeholder ?? $t('common.selectPlaceholder') }}</option>
        <option v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</option>
      </select>

      <!-- chips (multi-select) -->
      <div v-else-if="type === 'chips'" role="group" :aria-labelledby="`${id}-label`" :aria-describedby="describedBy" class="flex flex-wrap gap-2">
        <button v-for="o in options" :key="o.value" type="button" class="chip" :class="chipActive(o.value) && 'chip-active'" :aria-pressed="chipActive(o.value)" :disabled="disabled" @click="toggleChip(o.value)">
          <svg v-if="chipActive(o.value)" class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-8 8a1 1 0 01-1.4 0l-4-4a1 1 0 111.4-1.4L8 12.6l7.3-7.3a1 1 0 011.4 0z" clip-rule="evenodd" /></svg>
          {{ o.label }}
        </button>
      </div>

      <!-- radio cards -->
      <div v-else-if="type === 'radio-cards'" role="radiogroup" :aria-labelledby="`${id}-label`" :aria-describedby="describedBy" :aria-required="required || undefined" class="grid gap-3 sm:grid-cols-2" @keydown="onRadioKey">
        <button v-for="(o, i) in options" :key="o.value" :ref="(el) => { if (el) radioRefs[i] = el as HTMLButtonElement }" type="button" role="radio" :aria-checked="modelValue === o.value" :tabindex="radioTabindex(o.value, i)" class="text-start rounded-xl border p-4 transition kbd-focus disabled:cursor-not-allowed disabled:opacity-60" :class="modelValue === o.value ? 'border-accent bg-accent/10 ring-1 ring-accent' : 'border-border bg-field hover:border-accent/60 hover:bg-ink/5'" :disabled="disabled" @click="emit('update:modelValue', o.value)">
          <span class="flex items-center gap-2">
            <span class="h-4 w-4 shrink-0 rounded-full border-2 flex items-center justify-center" :class="modelValue === o.value ? 'border-accent-text' : 'border-ink/30'" aria-hidden="true"><span v-if="modelValue === o.value" class="h-2 w-2 rounded-full bg-accent-text" /></span>
            <span class="font-semibold text-ink">{{ o.label }}</span>
          </span>
          <span v-if="o.hint" class="block text-sm leading-6 text-muted mt-1 ps-6">{{ o.hint }}</span>
        </button>
      </div>

      <!-- input -->
      <input v-else :id="id" :name="name" :type="type" :value="(modelValue as string | number) ?? ''" :placeholder="placeholder" :maxlength="maxlength" :disabled="disabled" :required="required" :autocomplete="autocomplete" :min="min" :max="max" :step="step" :aria-invalid="!!error" :aria-describedby="describedBy" class="input" :class="[error && 'input-error', ltr && 'ltr text-start']" :dir="ltr ? 'ltr' : undefined" @input="onInput" @blur="onBlur" />

      <div class="flex items-start justify-between gap-2">
        <div class="min-w-0">
          <p v-if="error" :id="errId" class="error-text" role="alert">{{ error }}</p>
          <p v-else-if="help" :id="helpId" class="help">{{ help }}</p>
        </div>
        <p v-if="maxlength && (type === 'textarea' || type === 'text')" class="help num shrink-0">{{ charCount }}/{{ maxlength }}</p>
      </div>
    </template>
  </div>
</template>
