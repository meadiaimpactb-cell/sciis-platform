<script setup lang="ts">
/**
 * Meeting times a company published (Riyadh time): a row of days, then the free times of the chosen day. `max` times
 * can be chosen (three for a request, one when answering with another time).
 */
import type { ListingKind, SlotDays } from '~/types/directory'

const props = withDefaults(defineProps<{ modelValue: string[], path?: string | null, data?: SlotDays | null, max?: number }>(), { path: null, data: null, max: 3 })
const emit = defineEmits<{ 'update:modelValue': [string[]], 'loaded': [SlotDays] }>()
const api = useApi()
const { time, shortDay, full } = useMeetingTime()
const state = ref<'loading' | 'ready' | 'error'>(props.data ? 'ready' : 'loading')
const info = ref<SlotDays | null>(props.data)
const day = ref('')

/** `/startups/x` or `/opportunities/category/x` → the API address of the same listing. */
const endpoint = computed(() => {
  const p = (props.path ?? '').split('/').filter(Boolean)
  return p.length ? `/directory/${p[0] as ListingKind}/${p[p.length - 1]}/slots` : null
})
const load = async () => {
  if (info.value || !endpoint.value) return
  state.value = 'loading'
  try {
    info.value = (await api.get<{ data: SlotDays }>(endpoint.value)).data
    state.value = 'ready'
    emit('loaded', info.value)
  } catch {
    state.value = 'error'
  }
}
onMounted(load)
watch(info, (v) => { day.value ||= v?.days[0]?.date ?? '' }, { immediate: true })
const slots = computed(() => info.value?.days.find((d) => d.date === day.value)?.slots ?? [])
const chosenOn = (d: { slots: string[] }) => d.slots.filter((s) => props.modelValue.includes(s)).length
const full_ = computed(() => props.max > 1 && props.modelValue.length >= props.max)
const toggle = (s: string) => {
  if (props.modelValue.includes(s)) return emit('update:modelValue', props.modelValue.filter((x) => x !== s))
  if (props.max === 1) return emit('update:modelValue', [s])
  if (!full_.value) emit('update:modelValue', [...props.modelValue, s].sort())
}
</script>

<template>
  <div>
    <div v-if="state === 'loading'" class="space-y-3" aria-busy="true"><div class="flex gap-2"><span v-for="i in 4" :key="i" class="skeleton h-14 flex-1 rounded-xl" /></div><div class="grid grid-cols-3 gap-2"><span v-for="i in 6" :key="i" class="skeleton h-11 rounded-xl" /></div></div>
    <InlineAlert v-else-if="state === 'error'" tone="danger">{{ $t('request.slots.error') }} <button type="button" class="font-semibold underline" @click="load">{{ $t('common.tryAgain') }}</button></InlineAlert>
    <InlineAlert v-else-if="!info?.days.length" tone="warning">{{ $t('request.slots.none') }}</InlineAlert>
    <template v-else>
      <div class="flex gap-2 overflow-x-auto pb-2 scrollbar-thin" role="group" :aria-label="$t('request.slots.days')">
        <button v-for="d in info.days" :key="d.date" type="button" class="slot-day kbd-focus" :class="d.date === day && 'slot-day--on'" :aria-pressed="d.date === day" @click="day = d.date">
          <span>{{ shortDay(`${d.date}T12:00:00+03:00`) }}</span>
          <small class="num">{{ chosenOn(d) ? $t('request.slots.chosenCount', { n: chosenOn(d) }) : $t('request.slots.freeCount', { n: d.slots.length }, d.slots.length) }}</small>
        </button>
      </div>
      <div class="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-4" role="group" :aria-label="$t('request.slots.times')">
        <button v-for="s in slots" :key="s" type="button" class="slot num kbd-focus" :class="modelValue.includes(s) && 'slot--on'" :aria-pressed="modelValue.includes(s)" :disabled="full_ && !modelValue.includes(s)" @click="toggle(s)">{{ time(s) }}</button>
      </div>
      <p class="mt-3 text-xs text-muted">{{ $t('request.slots.zone') }} <template v-if="max > 1"><i class="sep" aria-hidden="true" />{{ $t('request.slots.max', { n: max }) }}</template></p>
      <ul v-if="modelValue.length" class="mt-3 flex flex-wrap gap-2" :aria-label="$t('request.slots.chosen')">
        <li v-for="s in modelValue" :key="s"><button type="button" class="chip chip-active" :aria-label="$t('request.slots.remove', { v: full(s) })" @click="toggle(s)">{{ full(s) }} <span aria-hidden="true">×</span></button></li>
      </ul>
    </template>
  </div>
</template>

<style scoped>
.slot-day { flex: 0 0 auto; min-width: 104px; min-height: 56px; padding: 8px 14px; border-radius: 14px; border: 1px solid rgb(var(--c-border)); background: rgb(var(--c-surface)); text-align: center; font-weight: 500; color: rgb(var(--c-ink)); }
.slot-day small { display: block; font-size: 0.75rem; font-weight: 400; color: rgb(var(--c-muted)); }
.slot-day--on { border-color: rgb(var(--c-teal-700)); box-shadow: inset 0 0 0 1px rgb(var(--c-teal-700)); background: rgb(var(--c-teal-50)); }
.slot { min-height: 44px; border-radius: 12px; border: 1px solid rgb(var(--c-input-border)); background: rgb(var(--c-surface)); font-weight: 500; color: rgb(var(--c-ink)); }
.slot:hover:not(:disabled) { border-color: rgb(var(--c-teal-700)); }
.slot--on { background: rgb(var(--c-teal-700)); border-color: rgb(var(--c-teal-700)); color: rgb(var(--c-surface)); }
.slot:disabled { opacity: 0.45; cursor: not-allowed; }
</style>
