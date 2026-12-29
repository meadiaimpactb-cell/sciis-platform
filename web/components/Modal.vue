<script lang="ts">
/** Open dialogs, oldest first: only the top one answers the keyboard, and the page scrolls again when all are closed. */
const stack: symbol[] = []
</script>

<script setup lang="ts">
/**
 * Accessible modal dialog: focus moves in on opening, focus trap (basic), Escape to close, aria-modal; focus returns
 * to the opener on close (UX-04). `drawer` shows it as a full-height panel at the end edge (a sheet from the bottom on phones). `parts` are
 * attributes for the header, the body and the footer (a background of their own: JoinChooserModal.vue).
 */
const props = withDefaults(defineProps<{ open: boolean; title?: string; size?: 'sm' | 'md' | 'lg'; drawer?: boolean; parts?: Partial<Record<'header' | 'body' | 'footer', object>> }>(), { size: 'md', title: undefined, drawer: false, parts: undefined })
const emit = defineEmits<{ (e: 'close'): void }>()
const panel = ref<HTMLElement | null>(null)
const titleId = `m-${useId()}`
const me = Symbol('modal')
let opener: HTMLElement | null = null

const onKey = (e: KeyboardEvent) => {
  if (stack[stack.length - 1] !== me) return
  if (e.key === 'Escape') emit('close')
  if (e.key === 'Tab' && panel.value) {
    const f = panel.value.querySelectorAll<HTMLElement>('a[href],button:not([disabled]),input:not([disabled]),select,textarea,[tabindex]:not([tabindex="-1"])')
    if (!f.length) return
    const first = f[0]
    const last = f[f.length - 1]
    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus() }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus() }
  }
}
const leave = () => {
  const i = stack.indexOf(me)
  if (i < 0) return
  stack.splice(i, 1)
  document.removeEventListener('keydown', onKey)
  if (!stack.length) document.body.style.overflow = ''
}
watch(
  () => props.open,
  (v) => {
    if (!import.meta.client) return
    if (v) {
      opener = document.activeElement instanceof HTMLElement ? document.activeElement : null
      stack.push(me)
      document.addEventListener('keydown', onKey)
      document.body.style.overflow = 'hidden'
    } else {
      leave()
      const back = opener
      opener = null
      if (back?.isConnected) nextTick(() => back.focus())
    }
  },
  { immediate: true },
)
// Focus moves in when the panel is on the page, not a tick after `open` turns true: a window loaded on demand mounts
// later than that. It goes to the element marked `data-autofocus` (to the field inside it when the mark sits on a
// field's wrapper), else the first field a person can use (a field still loading is disabled and cannot take it),
// else the first button.
const FIELD = 'input:not([disabled]):not([type="hidden"]):not([tabindex="-1"]),textarea:not([disabled]),select:not([disabled])'
watch(panel, (el) => {
  if (!el || !props.open) return
  const mark = el.querySelector<HTMLElement>('[data-autofocus]')
  const marked = mark?.matches(`${FIELD},button:not([disabled]),a[href],[tabindex]`) ? mark : mark?.querySelector<HTMLElement>(FIELD)
  ;(marked ?? el.querySelector<HTMLElement>(FIELD) ?? el.querySelector<HTMLElement>('button'))?.focus()
}, { flush: 'post' })
onBeforeUnmount(() => {
  if (!import.meta.client) return
  leave()
  if (opener?.isConnected) opener.focus()
})
const width = computed(() => ({ sm: 'max-w-md', md: 'max-w-lg', lg: 'max-w-3xl' })[props.size])
</script>

<template>
  <Teleport to="body">
    <Transition name="page">
      <div v-if="open" class="fixed inset-0 z-50 flex" :class="drawer ? 'items-end justify-end sm:items-stretch' : 'items-end sm:items-center justify-center p-0 sm:p-4'" role="presentation">
        <div class="absolute inset-0 bg-overlay/55" @click="emit('close')" />
        <div ref="panel" role="dialog" aria-modal="true" :aria-labelledby="title ? titleId : undefined" class="relative w-full overflow-hidden bg-surface rounded-t-[1.5rem] shadow-pop border border-border modal-panel flex flex-col motion-reduce:animate-none" :class="drawer ? 'sm:max-w-2xl sm:max-h-none sm:rounded-t-none sm:rounded-s-[1.5rem] animate-fade-up-fast' : [width, 'sm:rounded-[1.5rem] animate-pop-in']">
          <div class="flex items-center justify-between gap-4 px-6 pt-6 pb-4 border-b border-border [@media(max-height:480px)]:py-1" v-bind="parts?.header">
            <h2 v-if="title" :id="titleId" class="text-xl font-bold">{{ title }}</h2>
            <button type="button" class="h-11 w-11 -me-2 rounded-full hover:bg-ink/10 flex items-center justify-center text-ink kbd-focus" :aria-label="$t('components.modal.close')" @click="emit('close')">
              <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
            </button>
          </div>
          <div class="px-6 py-5 overflow-y-auto" v-bind="parts?.body"><slot /></div>
          <div v-if="$slots.footer" class="px-6 py-4 border-t border-border flex flex-wrap items-center justify-end gap-2 bg-navy-50/70 [@media(max-height:480px)]:py-2" v-bind="parts?.footer"><slot name="footer" /></div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>
