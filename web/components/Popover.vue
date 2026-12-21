<script setup lang="ts">
/**
 * A small panel opened by a button. The `trigger` slot gets `{ open, toggle, attrs }` (bind `attrs` to the button);
 * closes on outside click and Escape, gives the focus back to its button, and stays inside the window.
 */
const props = withDefaults(defineProps<{ align?: 'start' | 'end', width?: string, label?: string }>(), { align: 'start', width: '20rem', label: undefined })
const emit = defineEmits<{ open: [], close: [] }>()
const open = ref(false)
const root = ref<HTMLElement | null>(null)
const panel = ref<HTMLElement | null>(null)
const shift = ref(0)
const id = useId()

const fit = async () => {
  shift.value = 0
  await nextTick()
  const r = panel.value?.getBoundingClientRect()
  if (!r) return
  const w = document.documentElement.clientWidth
  if (r.left < 12) shift.value = 12 - r.left
  else if (r.right > w - 12) shift.value = w - 12 - r.right
}
const close = (focus = false) => {
  if (!open.value) return
  open.value = false
  emit('close')
  if (focus) root.value?.querySelector<HTMLElement>('[aria-haspopup]')?.focus()
}
const toggle = () => {
  if (open.value) return close()
  open.value = true
  emit('open')
  void fit()
}
onClickOutside(root, () => close())
const attrs = computed(() => ({ 'aria-haspopup': 'dialog' as const, 'aria-expanded': open.value, 'aria-controls': open.value ? id : undefined }))
defineExpose({ close })
</script>

<template>
  <span ref="root" class="relative inline-flex" @keydown.esc.stop="close(true)">
    <slot name="trigger" :open="open" :toggle="toggle" :attrs="attrs" />
    <div
      v-if="open" :id="id" ref="panel" role="dialog" :aria-label="props.label"
      class="absolute top-full z-40 mt-2 rounded-2xl border border-border bg-surface p-4 text-start text-text shadow-pop animate-pop-in motion-reduce:animate-none"
      :class="align === 'end' ? 'end-0' : 'start-0'" :style="{ width: `min(${width}, calc(100vw - 24px))`, translate: `${shift}px 0` }"
    ><slot :close="close" /></div>
  </span>
</template>
