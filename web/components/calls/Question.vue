<script setup lang="ts">
/** CALL — one question of the guide: the words to say, the caller's note, and the answer as options, text, amount or date. */
import { hasAnswer, type CallAnswer, type CallQuestion } from '~/utils/calls'

const props = defineProps<{ q: CallQuestion, value: CallAnswer | undefined, notes: boolean, missing: boolean }>()
const emit = defineEmits<{ (e: 'answer', v: CallAnswer): void }>()
const { number } = useFormat()
const id = computed(() => `q-${props.q.id}`)
const answered = computed(() => hasAnswer(props.value))
const picks = computed(() => ([] as string[]).concat((props.value as string | string[] | null) ?? []))
const stopped = computed(() => props.q.options.some((o) => o.stop && picks.value.includes(o.id)))

const toggle = (option: string, on: boolean) => {
  const solo = (x: string) => !!props.q.options.find((o) => o.id === x)?.solo
  let next = on ? [...picks.value, option] : picks.value.filter((v) => v !== option)
  if (on) next = solo(option) ? [option] : next.filter((v) => !solo(v)) // «لا يوجد» stands alone
  emit('answer', next.length ? props.q.options.filter((o) => next.includes(o.id)).map((o) => o.id) : null)
}
const LATIN = (s: string) => s.replace(/[٠-٩]/g, (c) => String(c.charCodeAt(0) - 1632))
const amount = (e: Event) => {
  const el = e.target as HTMLInputElement
  const digits = LATIN(el.value).replace(/\D/g, '').slice(0, 12)
  el.value = digits
  emit('answer', digits === '' ? null : Number(digits))
}
</script>

<template>
  <component :is="q.type === 'one' || q.type === 'many' ? 'fieldset' : 'div'" :id="id" class="cq" :class="{ 'cq--ok': answered, 'cq--stop': stopped }">
    <component :is="q.type === 'one' || q.type === 'many' ? 'legend' : 'label'" class="cq__t" :for="q.type === 'one' || q.type === 'many' ? undefined : `${id}-f`">
      <span class="cq__mark" :class="missing && 'cq__mark--need'" aria-hidden="true"><UiIcon v-if="answered" name="check" /></span>
      <span dir="auto">{{ q.text }}<span v-if="missing" class="sr-only"> ({{ $t('common.required') }})</span></span>
    </component>
    <div class="cq__body">
      <p v-if="q.judge" class="cq__judge"><UiIcon name="eye" />{{ $t('calls.lead.judge') }}</p>
      <p v-if="notes && q.note" class="cq__note" dir="auto">{{ q.note }}</p>
      <div v-if="q.type === 'one' || q.type === 'many'" class="flex flex-wrap items-center gap-2">
        <label v-for="o in q.options" :key="o.id" class="cq__o" :class="o.stop && 'cq__o--stop'">
          <input :type="q.type === 'one' ? 'radio' : 'checkbox'" :name="id" :value="o.id" :checked="picks.includes(o.id)" @change="q.type === 'one' ? emit('answer', o.id) : toggle(o.id, ($event.target as HTMLInputElement).checked)">
          <span dir="auto">{{ o.label }}</span><span v-if="o.required" class="cq__req">{{ $t('common.required') }}</span>
        </label>
        <button v-if="q.type === 'one' && answered" type="button" class="link min-h-9 px-2 text-sm kbd-focus print:hidden" :aria-label="$t('calls.lead.clearOf', { q: q.text })" @click="emit('answer', null)">{{ $t('calls.lead.clear') }}</button>
      </div>
      <select v-else-if="q.type === 'select'" :id="`${id}-f`" class="input sm:max-w-xs" :value="value ?? ''" @change="emit('answer', ($event.target as HTMLSelectElement).value || null)"><option value="">{{ $t('common.selectPlaceholder') }}</option><option v-for="o in q.options" :key="o.id" :value="o.id">{{ o.label }}</option></select>
      <textarea v-else-if="q.type === 'area'" :id="`${id}-f`" class="input" rows="3" maxlength="5000" dir="auto" :value="String(value ?? '')" @input="emit('answer', ($event.target as HTMLTextAreaElement).value || null)" />
      <div v-else-if="q.type === 'number'" class="flex flex-wrap items-center gap-3"><input :id="`${id}-f`" class="input num sm:max-w-[13rem]" inputmode="numeric" autocomplete="off" dir="ltr" :value="value ?? ''" @input="amount"><span v-if="answered" class="num text-sm font-medium text-ink">{{ $t('calls.sar', { n: number(Number(value), { maximumFractionDigits: 0 }) }) }}</span></div>
      <input v-else-if="q.type === 'date'" :id="`${id}-f`" type="date" class="input sm:max-w-[13rem]" :value="value ?? ''" @input="emit('answer', ($event.target as HTMLInputElement).value || null)">
      <input v-else :id="`${id}-f`" class="input" maxlength="5000" autocomplete="off" dir="auto" :value="String(value ?? '')" @input="emit('answer', ($event.target as HTMLInputElement).value || null)">
      <p v-if="stopped" class="cq__stopped"><UiIcon name="alert" />{{ $t('calls.lead.stopHint') }}</p>
    </div>
  </component>
</template>

<style scoped>
.cq { min-width: 0; padding: 18px 0; border-top: 1px solid rgb(var(--c-border)); scroll-margin-top: 150px; }
/* a legend sits on its fieldset's border unless it floats */
legend.cq__t { float: inline-start; width: 100%; }
.cq__t { display: flex; gap: 10px; padding: 0; font-size: 0.96875rem; line-height: 1.75rem; font-weight: 600; color: rgb(var(--c-ink)); }
.cq__mark { flex: none; display: grid; place-items: center; width: 18px; height: 18px; margin-top: 5px; border-radius: 50%; border: 1.5px solid rgba(var(--fg-rgb), 0.28); font-size: 0.7rem; }
.cq__mark--need { border-color: var(--chip-wait-icon); }
.cq--ok .cq__mark { background: rgb(var(--accent-rgb)); border-color: transparent; color: #07102A; }
.cq--ok .cq__mark :deep(svg) { stroke-width: 3; }
.cq__body { clear: both; padding-top: 8px; padding-inline-start: 28px; }
.cq__note { margin-bottom: 8px; font-size: 0.8125rem; line-height: 1.4rem; color: rgb(var(--c-muted)); }
[dir=rtl] .cq__note { text-align: right; }
.cq__judge { display: flex; align-items: center; gap: 6px; margin-bottom: 4px; font-size: 0.8125rem; color: var(--chip-wait); }
.cq__o { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 7px 14px; border-radius: 12px; border: 1px solid rgb(var(--c-input-border) / 0.75); background: rgb(var(--c-field, var(--c-surface))); font-size: 0.875rem; line-height: 1.45rem; cursor: pointer; transition: border-color 150ms ease-out, background-color 150ms ease-out; }
.cq__o:hover { border-color: rgba(var(--fg-rgb), 0.55); }
.cq__o input { width: 16px; height: 16px; flex: none; accent-color: #24306c; }
.cq__o:has(:checked) { border-color: rgb(var(--accent-rgb)); background: rgba(var(--accent-rgb), 0.14); font-weight: 600; box-shadow: inset 0 0 0 1px rgb(var(--accent-rgb)); }
.cq__o:has(:focus-visible) { outline: 2px solid rgb(var(--c-ink)); outline-offset: 2px; }
.cq__o--stop:has(:checked) { border-color: rgb(var(--c-bad)); background: rgb(var(--c-bad) / 0.08); box-shadow: inset 0 0 0 1px rgb(var(--c-bad)); }
.cq__req { font-size: 0.75rem; font-weight: 500; color: rgb(var(--c-muted)); }
.cq__stopped { display: flex; align-items: flex-start; gap: 6px; margin-top: 8px; font-size: 0.84375rem; color: rgb(var(--c-bad)); }
.cq__stopped :deep(svg) { margin-top: 3px; }
@media (max-width: 639px) { .cq__body { padding-inline-start: 0; } }
@media print { .cq { break-inside: avoid; padding: 10px 0; } }
</style>
