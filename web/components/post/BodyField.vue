<script setup lang="ts">
/**
 * The text of an article or an event: a plain writing area with buttons that put the light marks renderCmsBody reads
 * (heading, bold, lists, quote, link), and a look at the result, so nobody has to know the marks.
 */
const props = defineProps<{ modelValue: string; label: string; name: string; error?: string; ltr?: boolean; rows?: number }>()
const emit = defineEmits<{ (e: 'update:modelValue', v: string): void }>()
const { t } = useI18n()
const k = (key: string) => t(`admin.content.media.body.${key}`)
const area = ref<HTMLTextAreaElement | null>(null)
const showing = ref(false)
const id = `pb-${props.name}-${useId()}`

type Mark = 'heading' | 'bold' | 'list' | 'numbers' | 'quote' | 'link'
const TOOLS: { mark: Mark; icon: string }[] = [
  { mark: 'heading', icon: 'M6 5v14M18 5v14M6 12h12' }, { mark: 'bold', icon: 'M7 5h6a3.5 3.5 0 010 7H7zM7 12h7a3.5 3.5 0 010 7H7z' },
  { mark: 'list', icon: 'list' }, { mark: 'numbers', icon: 'listNumbers' }, { mark: 'quote', icon: 'message' }, { mark: 'link', icon: 'M10 14a4 4 0 006 .4l3-3a4 4 0 00-5.700-5.700l-1.200 1.200M14 10a4 4 0 00-6-.4l-3 3a4 4 0 005.700 5.700l1.200-1.200' },
]
const LINE: Partial<Record<Mark, (i: number) => string>> = { heading: () => '# ', list: () => '- ', numbers: (i) => `${i + 1}. `, quote: () => '> ' }
const ANY = /^\s*(#{1,4}\s+|[-*•]\s+|\d+[.)]\s+|>\s?)/

const put = async (mark: Mark) => {
  const el = area.value
  if (!el) return
  const v = props.modelValue
  let a = el.selectionStart
  let b = el.selectionEnd
  let out: string
  const line = LINE[mark]
  if (line) {
    // whole lines: from the start of the first to the end of the last
    a = v.lastIndexOf('\n', a - 1) + 1
    b = v.indexOf('\n', b)
    if (b < 0) b = v.length
    const rows = v.slice(a, b).split('\n')
    const has = rows.every((r, i) => r.startsWith(line(i)))
    out = rows.map((r, i) => (has ? r.slice(line(i).length) : line(i) + r.replace(ANY, ''))).join('\n')
    // a list or a heading is a block of its own
    if (!has && a > 0 && v[a - 2] !== '\n') { out = `\n${out}` }
    if (!has && b < v.length && v[b + 1] !== '\n') out = `${out}\n`
  } else if (mark === 'bold') {
    out = `**${v.slice(a, b).trim() || k('boldHere')}**`
  } else {
    const picked = v.slice(a, b).trim()
    out = /^https?:\/\//.test(picked) ? `[${k('linkText')}](${picked})` : `[${picked || k('linkText')}](https://)`
  }
  emit('update:modelValue', v.slice(0, a) + out + v.slice(b))
  await nextTick()
  el.focus()
  // the address is what is left to type
  const end = a + out.length
  if (mark === 'link') el.setSelectionRange(end - 1, end - 1)
  else el.setSelectionRange(a + (line ? out.length : 2), line ? end : end - 2)
}
</script>

<template>
  <div class="min-w-0">
    <label class="label" :for="id">{{ label }}</label>
    <div class="pb" :class="error && 'pb--bad'">
      <div class="pb__bar">
        <div role="toolbar" :aria-label="label" class="flex flex-wrap">
          <button v-for="x in TOOLS" :key="x.mark" type="button" class="icon-btn !h-10 !w-10" :disabled="showing" :aria-label="k(x.mark)" @click="put(x.mark)"><UiIcon :name="x.icon" /></button>
        </div>
        <button type="button" class="pb__look kbd-focus" :aria-pressed="showing" @click="showing = !showing">{{ showing ? k('write') : k('preview') }}</button>
      </div>
      <!-- eslint-disable-next-line vue/no-v-html -- sanitized / escaped by renderCmsBody -->
      <div v-if="showing" class="prose-basic pb__view" :dir="ltr ? 'ltr' : 'rtl'" v-html="renderCmsBody(modelValue) || `<p>${k('empty')}</p>`" />
      <textarea v-show="!showing" :id="id" ref="area" :name="name" :rows="rows ?? 9" :value="modelValue" class="pb__area" :dir="ltr ? 'ltr' : undefined" :aria-invalid="!!error" @input="emit('update:modelValue', ($event.target as HTMLTextAreaElement).value)" />
    </div>
    <p v-if="error" class="error-text" role="alert">{{ error }}</p>
    <p v-else class="help">{{ k('help') }}</p>
  </div>
</template>

<style scoped>
.pb { overflow: hidden; border: 1px solid rgb(var(--c-border)); border-radius: 14px; background: rgb(var(--c-field, var(--c-surface))); }
.pb:focus-within { border-color: rgb(var(--c-accent)); }
.pb--bad { border-color: rgb(var(--c-danger)); }
.pb__bar { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 4px 6px; border-bottom: 1px solid rgb(var(--c-border)); }
.pb__look { min-height: 40px; flex: none; padding-inline: 14px; border-radius: 999px; font-size: 14px; font-weight: 500; color: rgb(var(--c-ink)); }
.pb__look:hover { background: rgb(var(--c-ink) / 0.06); }
.pb__area { display: block; width: 100%; min-height: 160px; padding: 14px 16px; resize: vertical; background: transparent; color: rgb(var(--c-ink)); font-size: 15px; line-height: 1.9; outline: none; }
.pb__view { min-height: 160px; max-height: 420px; overflow: auto; padding: 14px 16px; font-size: 15px; }
</style>
