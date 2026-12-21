<script setup lang="ts">
/** A labelled amount in riyals: digits only (Arabic ones are turned into Latin), read back with separators. */
defineProps<{ id: string, label: string, hint?: string, max?: number, optional?: boolean }>()
const model = defineModel<number | null>({ required: true })
const { number } = useFormat()
const input = (e: Event) => {
  const el = e.target as HTMLInputElement
  el.value = el.value.replace(/[٠-٩]/g, (c) => String(c.charCodeAt(0) - 1632)).replace(/\D/g, '').slice(0, 12)
  model.value = el.value === '' ? null : Number(el.value)
}
</script>

<template>
  <div><label class="label" :for="id">{{ label }}<span v-if="optional" class="ms-1 text-xs font-normal text-muted">({{ $t('common.optional') }})</span></label><input :id="id" class="input num" inputmode="numeric" autocomplete="off" dir="ltr" :value="model ?? ''" @input="input"><p v-if="hint || (model ?? 0) > 9999" class="help num">{{ hint ?? number(model, { maximumFractionDigits: 0 }) }}</p></div>
</template>
