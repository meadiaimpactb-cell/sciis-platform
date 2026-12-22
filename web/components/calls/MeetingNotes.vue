<script setup lang="ts">
/**
 * CALL — «ملاحظات الاجتماع»: formatted notes on one opportunity, shared by the team and saved as they are typed. The sheet
 * stays light in both themes: the colour someone gives a word has to read the same for whoever opens it next.
 */
import { cleanRichText } from '~/utils/calls'

const props = defineProps<{ leadId: string, html: string, at: string | null, by: string | null }>()
const emit = defineEmits<{ (e: 'change', html: string): void }>()
const { t } = useI18n()
const { dateTime } = useFormat()
const uid = useId()

const FONTS = ['Segoe UI', 'Tahoma', 'Arial', 'Times New Roman', 'Courier New', 'Traditional Arabic', 'Simplified Arabic', 'Sakkal Majalla', 'Calibri']
const BLOCKS = ['p', 'h3', 'h4', 'blockquote']
const MARKS = [['bold', 'B'], ['italic', 'I'], ['underline', 'U'], ['strikeThrough', 'S']] as const
const TOOLS = [
  ['insertUnorderedList', 'list', 'bullets'], ['insertOrderedList', 'listNumbers', 'numbers'],
  ['justifyRight', 'alignRight', 'right'], ['justifyCenter', 'alignCenter', 'center'], ['justifyLeft', 'alignLeft', 'left'],
  ['insertHorizontalRule', 'minus', 'rule'], ['stamp', 'clock', 'stamp'], ['undo', 'undo', 'undo'], ['redo', 'redo', 'redo'], ['removeFormat', 'eraser', 'clear'],
] as const

const root = ref<HTMLElement | null>(null)
const sheet = ref<HTMLElement | null>(null)
const empty = ref(true)
const ink = ref('#b3261e')
const marker = ref('#fff59d')
let range: Range | null = null
let shown = '' // what the sheet holds, as last read from it

/** Empty unless there are words, a rule or a list item: a browser leaves a stray <br> in a sheet that was cleared. */
const read = () => (sheet.value && (sheet.value.textContent?.trim() || sheet.value.querySelector('hr,li')) ? sheet.value.innerHTML : '')
const put = (html: string) => {
  if (!sheet.value) return
  sheet.value.innerHTML = html ? cleanRichText(html) : ''
  shown = read()
  empty.value = !shown
  range = null
}
const save = () => {
  shown = read()
  empty.value = !shown
  emit('change', shown)
}
onMounted(() => put(props.html))
watch(() => props.leadId, () => put(props.html))
// what a colleague saved meanwhile shows once this caller has left the notes; while they type, their sheet is the truth
watch(() => props.html, (html) => { if (html !== shown && !root.value?.contains(document.activeElement)) put(html) })

// a list or a colour picker takes the focus away: the selection it applies to is remembered
const remember = () => {
  const s = window.getSelection()
  if (s?.rangeCount && sheet.value?.contains(s.anchorNode)) range = s.getRangeAt(0).cloneRange()
}
onMounted(() => document.addEventListener('selectionchange', remember))
onBeforeUnmount(() => document.removeEventListener('selectionchange', remember))

const now = () => {
  const d = new Date()
  const two = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${two(d.getMonth() + 1)}-${two(d.getDate())} ${two(d.getHours())}:${two(d.getMinutes())}`
}
/** The browser's own editing commands: nothing else edits a selection across every browser the council uses. */
const run = (command: string, value?: string) => {
  if (!sheet.value) return
  sheet.value.focus()
  const s = window.getSelection()
  if (range && s) { s.removeAllRanges(); s.addRange(range) }
  if (command === 'stamp') document.execCommand('insertHTML', false, `<b>[${now()}]</b>&nbsp;`)
  else {
    try { document.execCommand('styleWithCSS', false, 'true') } catch { /* an older engine marks with tags instead, which are kept too */ }
    if (command !== 'hiliteColor') document.execCommand(command, false, value)
    else if (!document.execCommand('hiliteColor', false, value)) document.execCommand('backColor', false, value)
  }
  save()
}
const pick = (e: Event, command: string) => {
  const el = e.target as HTMLSelectElement
  if (el.value) run(command, command === 'formatBlock' ? `<${el.value}>` : el.value)
  el.value = ''
}
/** A press on a button must not take the selection out of the sheet. */
const hold = (e: MouseEvent) => { if ((e.target as HTMLElement).closest('button')) e.preventDefault() }
/** Text from elsewhere comes in with its structure (bold, lists) and without its look, pictures or scripts. */
const paste = (e: ClipboardEvent) => {
  const html = e.clipboardData?.getData('text/html')
  const text = e.clipboardData?.getData('text/plain') ?? ''
  e.preventDefault()
  if (html) document.execCommand('insertHTML', false, cleanRichText(html, true))
  else document.execCommand('insertText', false, text)
}
const last = computed(() => (props.at ? t(props.by ? 'calls.notes.lastBy' : 'calls.notes.last', { when: dateTime(props.at), name: props.by ?? '' }) : ''))
</script>

<template>
  <section ref="root" class="mn card" :class="empty && 'mn--empty'" :aria-labelledby="`${uid}-t`">
    <h3 :id="`${uid}-t`" class="mn__t"><UiIcon name="pencil" />{{ $t('calls.notes.title') }}</h3>
    <div class="mn__bar print:hidden" role="toolbar" :aria-label="$t('calls.notes.toolbar')" @mousedown="hold">
      <div class="mn__picks">
        <select class="mn__pick" :aria-label="$t('calls.notes.font')" @change="pick($event, 'fontName')"><option value="">{{ $t('calls.notes.font') }}</option><option v-for="f in FONTS" :key="f" :value="f">{{ f }}</option></select>
        <select class="mn__pick" :aria-label="$t('calls.notes.size')" @change="pick($event, 'fontSize')"><option value="">{{ $t('calls.notes.sizeShort') }}</option><option v-for="n in 7" :key="n" :value="n">{{ $t(`calls.notes.sizes.${n}`) }}</option></select>
        <select class="mn__pick" :aria-label="$t('calls.notes.block')" @change="pick($event, 'formatBlock')"><option value="">{{ $t('calls.notes.blockShort') }}</option><option v-for="b in BLOCKS" :key="b" :value="b">{{ $t(`calls.notes.blocks.${b}`) }}</option></select>
      </div>
      <div class="mn__tools">
        <button v-for="[command, letter] in MARKS" :key="command" type="button" class="mn__b kbd-focus" :class="`mn__b--${command}`" :aria-label="$t(`calls.notes.${command}`)" :data-tip="$t(`calls.notes.${command}`)" @click="run(command)"><span aria-hidden="true">{{ letter }}</span></button>
        <label class="mn__b mn__swatch" :data-tip="$t('calls.notes.color')"><span aria-hidden="true">A</span><i :style="{ background: ink }" /><input v-model="ink" type="color" class="sr-only" :aria-label="$t('calls.notes.color')" @input="run('foreColor', ink)"></label>
        <label class="mn__b mn__swatch mn__swatch--fill" :data-tip="$t('calls.notes.highlight')"><span aria-hidden="true" :style="{ background: marker }">A</span><input v-model="marker" type="color" class="sr-only" :aria-label="$t('calls.notes.highlight')" @input="run('hiliteColor', marker)"></label>
        <button v-for="[command, icon, key] in TOOLS" :key="command" type="button" class="mn__b kbd-focus" :aria-label="$t(`calls.notes.${key}`)" @click="run(command)"><UiIcon :name="icon" /></button>
      </div>
    </div>
    <div ref="sheet" class="mn__sheet scrollbar-thin" :class="empty && 'is-empty'" contenteditable="true" role="textbox" aria-multiline="true" :aria-label="$t('calls.notes.title')" :data-ph="$t('calls.notes.placeholder')" @input="save" @paste="paste" />
    <p v-if="last" class="mn__s num" role="status">{{ last }}</p>
  </section>
</template>

<style scoped>
.mn { padding: 16px; container-type: inline-size; }
.mn__t { display: flex; align-items: center; gap: 8px; font-size: 0.9375rem; font-weight: 600; color: rgb(var(--c-ink)); }
.mn__t :deep(svg) { color: rgb(var(--c-muted)); }
.mn__bar { margin-top: 12px; padding: 6px; border: 1px solid rgb(var(--c-border)); border-bottom: 0; border-radius: 12px 12px 0 0; background: rgba(var(--fg-rgb), 0.03); }
.mn__picks { display: grid; grid-template-columns: 1.35fr 1fr 1fr; gap: 4px; }
.mn__pick { min-width: 0; height: 34px; padding-inline: 8px 22px; border-radius: 8px; border: 1px solid rgb(var(--c-border)); background-color: rgb(var(--c-surface)); font-size: 0.8125rem; color: rgb(var(--c-ink)); text-overflow: ellipsis; }
.mn__pick:focus-visible { outline: 2px solid rgb(var(--accent-rgb)); outline-offset: 1px; }
/* in the side column and on a phone the font takes a line of its own, so no choice is cut short */
@container (max-width: 420px) { .mn__picks { grid-template-columns: 1fr 1fr; } .mn__pick:first-child { grid-column: 1 / -1; } }
.mn__tools { display: flex; flex-wrap: wrap; gap: 2px; margin-top: 4px; }
.mn__b { position: relative; display: inline-grid; place-items: center; width: 34px; height: 34px; border-radius: 8px; font-size: 0.9375rem; line-height: 1; color: rgb(var(--c-ink)); cursor: pointer; transition: background-color 120ms ease-out; }
.mn__b:hover { background: rgba(var(--fg-rgb), 0.08); }
.mn__b:active { background: rgba(var(--fg-rgb), 0.14); }
.mn__b--bold { font-weight: 700; }
.mn__b--italic { font-style: italic; font-family: Georgia, 'Times New Roman', serif; }
.mn__b--underline span { text-decoration: underline; text-underline-offset: 3px; }
.mn__b--strikeThrough span { text-decoration: line-through; }
/* the letter wears the colour that the next press applies */
.mn__swatch span { font-weight: 700; }
.mn__swatch i { position: absolute; inset-inline: 9px; bottom: 6px; height: 3px; border-radius: 2px; }
.mn__swatch:not(.mn__swatch--fill) span { transform: translateY(-2px); }
.mn__swatch--fill span { padding: 2px 5px; border-radius: 4px; color: #1a2248; }
.mn__swatch:focus-within { outline: 2px solid rgb(var(--accent-rgb)); outline-offset: 1px; }

/* the sheet: paper, in both themes */
.mn__sheet { min-height: 150px; max-height: 340px; overflow-y: auto; padding: 12px 14px; border: 1px solid rgb(var(--c-border)); border-radius: 0 0 12px 12px; background: #fff; color: #1a2248; font-size: 0.9375rem; line-height: 1.85; overflow-wrap: anywhere; cursor: text; }
.mn__sheet:focus-visible { outline: 2px solid rgb(var(--accent-rgb)); outline-offset: -1px; }
.mn__sheet.is-empty::before { content: attr(data-ph); color: #6a7396; pointer-events: none; }
.mn__sheet.is-empty:focus::before { opacity: 0.55; }
.mn__sheet :deep(h3) { margin: 0.5em 0 0.2em; font-size: 1.0625rem; font-weight: 700; line-height: 1.6; }
.mn__sheet :deep(h4) { margin: 0.5em 0 0.2em; font-size: 0.9375rem; font-weight: 700; line-height: 1.6; }
.mn__sheet :deep(ul) { list-style: disc; padding-inline-start: 1.4em; }
.mn__sheet :deep(ol) { list-style: decimal; padding-inline-start: 1.6em; }
.mn__sheet :deep(blockquote) { margin: 0.4em 0; padding-inline-start: 12px; border-inline-start: 3px solid #58b0a8; color: #3d4670; }
.mn__sheet :deep(hr) { margin: 0.7em 0; border: 0; border-top: 1px solid #c9cfe2; }
.mn__sheet :deep(a[href]) { color: #24306c; text-decoration: underline; }
.mn__sheet :deep(b), .mn__sheet :deep(strong) { font-weight: 700; }
.mn__s { margin-top: 8px; font-size: 0.78125rem; color: rgb(var(--c-muted)); }
@media (prefers-reduced-motion: reduce) { .mn__b { transition: none; } }
@media print {
  .mn { padding: 0; border: 0; }
  .mn__sheet { min-height: 0; max-height: none; overflow: visible; border: 0; padding: 6px 0 0; }
  .mn--empty { display: none; }
}
</style>
