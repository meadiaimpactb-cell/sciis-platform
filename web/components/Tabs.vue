<script setup lang="ts">
/** Keyboard-navigable tabs (UX-04): Arrow keys, Home/End; roving tabindex. */
const props = withDefaults(defineProps<{ tabs: { key: string; label: string; count?: number; locked?: boolean; icon?: string }[]; modelValue: string; variant?: 'underline' | 'pills'; wrap?: boolean }>(), { variant: 'underline', wrap: false })
const emit = defineEmits<{ (e: 'update:modelValue', v: string): void }>()
const btns = ref<HTMLButtonElement[]>([])
const idx = computed(() => props.tabs.findIndex((t) => t.key === props.modelValue))
// UX-04 — `aria-controls` only points at panels the page actually renders (`id="panel-<key>"`), never at a missing id.
const panels = ref<Record<string, boolean>>({})
// a tab opened by its address may sit outside a phone's width
onMounted(() => { const b = btns.value[idx.value]; const box = b?.parentElement; if (b && box && box.scrollWidth > box.clientWidth) box.scrollLeft += b.getBoundingClientRect().left - box.getBoundingClientRect().left - 24 })
onMounted(() => nextTick(() => { panels.value = Object.fromEntries(props.tabs.map((t) => [t.key, !!document.getElementById(`panel-${t.key}`)])) }))
const onKey = (e: KeyboardEvent) => {
  const { locale } = useNuxtApp().$i18n
  const rtl = locale.value === 'ar'
  const n = props.tabs.length
  let next = idx.value
  const fwd = rtl ? 'ArrowLeft' : 'ArrowRight'
  const back = rtl ? 'ArrowRight' : 'ArrowLeft'
  if (e.key === fwd) next = (idx.value + 1) % n
  else if (e.key === back) next = (idx.value - 1 + n) % n
  else if (e.key === 'Home') next = 0
  else if (e.key === 'End') next = n - 1
  else return
  e.preventDefault()
  emit('update:modelValue', props.tabs[next].key)
  nextTick(() => btns.value[next]?.focus())
}
</script>

<template>
  <div role="tablist" class="flex max-w-full gap-1 overflow-x-auto scrollbar-thin" :class="[variant === 'underline' ? 'border-b-2 border-border' : 'border border-border bg-surface p-1', variant === 'pills' && (wrap ? 'rounded-full md:flex-wrap md:rounded-3xl' : 'rounded-full')]" @keydown="onKey">
    <button
      v-for="(t, i) in tabs"
      :key="t.key"
      :ref="(el) => { if (el) btns[i] = el as HTMLButtonElement }"
      role="tab"
      type="button"
      :id="`tab-${t.key}`"
      :aria-selected="modelValue === t.key"
      :aria-controls="panels[t.key] ? `panel-${t.key}` : undefined"
      :tabindex="modelValue === t.key ? 0 : -1"
      class="inline-flex items-center gap-2 whitespace-nowrap text-sm transition kbd-focus"
      :class="[
        variant === 'underline' ? 'px-4 py-3 -mb-[2px] border-b-[3px] rounded-t-lg' : 'px-4 py-2 rounded-full',
        modelValue === t.key
          ? variant === 'underline' ? 'border-accent text-ink font-bold bg-accent/[0.07]' : 'bg-grad-teal text-on-accent font-semibold'
          : variant === 'underline' ? 'border-transparent text-t2 font-medium hover:text-ink hover:bg-ink/[0.04] hover:border-ink/20' : 'text-t2 font-medium hover:text-ink hover:bg-ink/[0.05]',
      ]"
      @click="emit('update:modelValue', t.key)"
    >
      <svg v-if="t.locked" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2" /><path d="M8 11V7a4 4 0 118 0v4" /></svg>
      {{ t.label }}
      <span v-if="t.count != null" class="num min-w-[1.5rem] rounded-full px-1.5 py-0.5 text-xs font-semibold text-center" :class="modelValue === t.key ? (variant === 'underline' ? 'bg-accent text-on-accent' : 'bg-white/40 text-on-accent') : 'bg-ink/[0.07] text-t2'">{{ t.count }}</span>
    </button>
  </div>
</template>
