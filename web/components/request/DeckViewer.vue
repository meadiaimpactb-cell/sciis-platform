<script setup lang="ts">
/**
 * Reads a deck inside the platform: thumbnails, page counter, zoom, full screen, the reader's name and the date drawn
 * on every page, the date the access ends, and a download button only when the company allowed it. The company learns
 * that the deck was opened and totals of pages, nothing else.
 */
import type { PDFDocumentProxy, RenderTask } from 'pdfjs-dist'

const props = defineProps<{ share?: string | null, listing?: string | null, document?: string | null }>()
const emit = defineEmits<{ close: [], pitch: [] }>()
interface Session { url: string, download_url: string | null, title: string, watermark: string, share_id: string | null, expires_at: string | null, listing_name: string }
const api = useApi()
const { t } = useI18n()
const { date } = useFormat()
const { track } = useTrack()

const state = ref<'loading' | 'ready' | 'error'>('loading')
const message = ref('')
const info = ref<Session | null>(null)
const pdf = shallowRef<PDFDocumentProxy | null>(null)
const page = ref(1)
const pages = ref(0)
const zoom = ref(1)
const thumbs = ref<(string | null)[]>([])
const showThumbs = ref(true)
const root = ref<HTMLElement | null>(null)
const stage = ref<HTMLElement | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)
const full = ref(false)
let task: RenderTask | null = null
const seen = new Set<number>()
let pending: number[] = []

const watermark = (ctx: CanvasRenderingContext2D, w: number, h: number) => {
  ctx.save()
  ctx.globalAlpha = 0.14
  ctx.fillStyle = '#24306c'
  const size = Math.max(12, w / 34)
  ctx.font = `600 ${size}px "IBM Plex Sans Arabic", sans-serif`
  ctx.textAlign = 'center'
  ctx.translate(w / 2, h / 2)
  ctx.rotate(-Math.PI / 7)
  for (let y = -h; y <= h; y += size * 7) for (let x = -w; x <= w; x += size * 22) ctx.fillText(info.value?.watermark ?? '', x, y)
  ctx.restore()
}
const draw = async () => {
  const el = canvas.value
  if (!pdf.value || !el || !stage.value) return
  task?.cancel()
  const p = await pdf.value.getPage(page.value)
  const base = p.getViewport({ scale: 1 })
  const fit = Math.min((stage.value.clientWidth - 32) / base.width, (stage.value.clientHeight - 32) / base.height)
  const scale = Math.max(0.2, fit) * zoom.value
  const ratio = Math.min(2, window.devicePixelRatio || 1)
  const view = p.getViewport({ scale: scale * ratio })
  el.width = view.width
  el.height = view.height
  el.style.width = `${view.width / ratio}px`
  el.style.height = `${view.height / ratio}px`
  const ctx = el.getContext('2d')!
  task = p.render({ canvasContext: ctx, viewport: view, canvas: el })
  try {
    await task.promise
    watermark(ctx, view.width, view.height)
  } catch {
    return // a newer page replaced this one
  }
  if (!seen.has(page.value)) { seen.add(page.value); pending.push(page.value) }
}
const flush = () => {
  if (!pending.length || !info.value?.share_id) return
  const list = pending
  pending = []
  api.post(`/directory/shares/${info.value.share_id}/pages`, { pages: list }).catch(() => {})
}
const makeThumbs = async () => {
  for (let i = 1; i <= pages.value && pdf.value; i++) {
    const p = await pdf.value.getPage(i)
    const v = p.getViewport({ scale: 148 / p.getViewport({ scale: 1 }).width })
    const c = document.createElement('canvas')
    c.width = v.width
    c.height = v.height
    await p.render({ canvasContext: c.getContext('2d')!, viewport: v, canvas: c }).promise.catch(() => {})
    watermark(c.getContext('2d')!, v.width, v.height)
    thumbs.value[i - 1] = c.toDataURL('image/jpeg', 0.7)
  }
}
const open = async () => {
  state.value = 'loading'
  try {
    info.value = (await api.post<{ data: Session }>(props.share ? `/directory/shares/${props.share}/session` : `/directory/listings/${props.listing}/documents/${props.document}/session`)).data
    const [{ getDocument, GlobalWorkerOptions }, { default: PdfWorker }, bytes] = await Promise.all([
      import('pdfjs-dist'), import('pdfjs-dist/build/pdf.worker.min.mjs?worker'), $fetch<ArrayBuffer>(info.value.url, { responseType: 'arrayBuffer' }),
    ])
    GlobalWorkerOptions.workerPort ??= new PdfWorker()
    pdf.value = await getDocument({ data: bytes, useSystemFonts: true }).promise
    pages.value = pdf.value.numPages
    thumbs.value = Array.from({ length: pages.value }, () => null)
    state.value = 'ready'
    track('deck_viewed', { pages: pages.value })
    await nextTick()
    await draw()
    void makeThumbs()
  } catch (e) {
    message.value = (e as Error)?.message || t('request.viewer.error')
    state.value = 'error'
  }
}
const go = (n: number) => { page.value = Math.min(pages.value, Math.max(1, n)) }
watch([page, zoom], () => { void draw() })
const setZoom = (d: number) => { zoom.value = Math.min(3, Math.max(0.5, Math.round((zoom.value + d) * 100) / 100)) }
const toggleFull = async () => {
  if (document.fullscreenElement) await document.exitFullscreen()
  else await root.value?.requestFullscreen?.().catch(() => {})
}
const onKey = (e: KeyboardEvent) => {
  const rtl = document.documentElement.dir === 'rtl'
  if (e.key === 'Escape' && !document.fullscreenElement) emit('close')
  else if (e.key === (rtl ? 'ArrowLeft' : 'ArrowRight') || e.key === 'PageDown' || e.key === ' ') { e.preventDefault(); go(page.value + 1) }
  else if (e.key === (rtl ? 'ArrowRight' : 'ArrowLeft') || e.key === 'PageUp') { e.preventDefault(); go(page.value - 1) }
  else if (e.key === 'Home') go(1)
  else if (e.key === 'End') go(pages.value)
  else if (e.key === '+' || e.key === '=') setZoom(0.25)
  else if (e.key === '-') setZoom(-0.25)
}
useResizeObserver(stage, useDebounceFn(() => { void draw() }, 120))
useIntervalFn(flush, 10_000)
const onFull = () => { full.value = !!document.fullscreenElement }
let before = ''
onMounted(() => {
  before = document.body.style.overflow
  document.body.style.overflow = 'hidden'
  document.addEventListener('fullscreenchange', onFull)
  showThumbs.value = window.innerWidth >= 900
  root.value?.focus()
  void open()
})
onBeforeUnmount(() => {
  flush()
  task?.cancel()
  void pdf.value?.loadingTask.destroy()
  document.body.style.overflow = before
  document.removeEventListener('fullscreenchange', onFull)
})
</script>

<template>
  <Teleport to="body">
    <div ref="root" class="dv" data-theme="dark" role="dialog" aria-modal="true" tabindex="-1" :aria-label="info?.title ?? $t('request.viewer.title')" @keydown="onKey" @contextmenu.prevent>
      <header class="dv__bar">
        <button type="button" class="dv__btn kbd-focus" :aria-label="$t('common.close')" @click="emit('close')"><UiIcon name="M6 6l12 12M18 6L6 18" /></button>
        <div class="min-w-0 flex-1"><p class="truncate font-semibold text-ink">{{ info?.title ?? $t('request.viewer.title') }}</p><p v-if="info" class="truncate text-xs text-muted">{{ info.listing_name }}<template v-if="info.expires_at"><i class="sep" aria-hidden="true" />{{ $t('request.deck.until', { v: date(info.expires_at) }) }}</template></p></div>
        <template v-if="state === 'ready'">
          <button type="button" class="dv__btn kbd-focus dv__wide" :aria-pressed="showThumbs" :aria-label="$t('request.viewer.thumbs')" @click="showThumbs = !showThumbs"><UiIcon name="layers" /></button>
          <div class="dv__group dv__wide"><button type="button" class="dv__btn kbd-focus" :aria-label="$t('request.viewer.zoomOut')" :disabled="zoom <= 0.5" @click="setZoom(-0.25)">−</button><button type="button" class="dv__zoom num kbd-focus" :aria-label="$t('request.viewer.fit')" @click="zoom = 1">{{ Math.round(zoom * 100) }}%</button><button type="button" class="dv__btn kbd-focus" :aria-label="$t('request.viewer.zoomIn')" :disabled="zoom >= 3" @click="setZoom(0.25)">+</button></div>
          <button type="button" class="dv__btn kbd-focus dv__wide" :aria-pressed="full" :aria-label="$t('request.viewer.full')" @click="toggleFull"><UiIcon name="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5" /></button>
          <a v-if="info?.download_url" :href="info.download_url" class="dv__btn kbd-focus" :aria-label="$t('common.download')"><UiIcon name="M12 4v11M7 11l5 5 5-5M5 20h14" /></a>
        </template>
      </header>
      <div v-if="state === 'loading'" class="dv__center" role="status"><span class="skeleton block h-[52vh] w-[min(86vw,900px)] rounded-2xl" /><span class="sr-only">{{ $t('common.loading') }}</span></div>
      <div v-else-if="state === 'error'" class="dv__center"><div class="max-w-md text-center"><UiIcon name="alert" class="mx-auto !h-10 !w-10 text-accent-text" /><p class="mt-3 font-semibold text-ink">{{ message }}</p><AppButton class="mt-5" @click="open">{{ $t('common.tryAgain') }}</AppButton></div></div>
      <div v-else class="dv__body">
        <nav v-if="showThumbs" class="dv__thumbs" :aria-label="$t('request.viewer.thumbs')">
          <button v-for="(src, i) in thumbs" :key="i" type="button" class="dv__thumb kbd-focus" :class="page === i + 1 && 'dv__thumb--on'" :aria-label="$t('request.viewer.page', { n: i + 1 })" :aria-current="page === i + 1 ? 'page' : undefined" @click="go(i + 1)"><img v-if="src" :src="src" alt="" /><span v-else class="skeleton block aspect-video w-full" /><small class="num">{{ i + 1 }}</small></button>
        </nav>
        <div ref="stage" class="dv__stage"><canvas ref="canvas" role="img" :aria-label="$t('request.viewer.page', { n: page })" /></div>
      </div>
      <footer v-if="state === 'ready'" class="dv__foot">
        <div class="dv__group"><button type="button" class="dv__btn kbd-focus" :disabled="page <= 1" :aria-label="$t('common.previous')" @click="go(page - 1)"><UiIcon name="arrow" class="ltr:-scale-x-100" /></button><span class="num px-2 text-sm text-ink" aria-live="polite">{{ $t('request.viewer.counter', { n: page, m: pages }) }}</span><button type="button" class="dv__btn kbd-focus" :disabled="page >= pages" :aria-label="$t('common.next')" @click="go(page + 1)"><UiIcon name="arrow" class="rtl:-scale-x-100" /></button></div>
        <div v-if="info?.share_id" class="flex flex-wrap items-center gap-3"><span class="hidden text-sm text-muted sm:inline">{{ $t('request.viewer.after') }}</span><AppButton size="sm" @click="emit('pitch')">{{ $t('request.dialog.title.pitchOpp') }}</AppButton></div>
      </footer>
    </div>
  </Teleport>
</template>

<style scoped>
.dv { position: fixed; inset: 0; z-index: 70; display: flex; flex-direction: column; background: rgb(var(--c-bg)); color: rgb(var(--c-text)); outline: none; user-select: none; }
.dv__bar, .dv__foot { display: flex; align-items: center; gap: 10px; padding: 10px 16px; background: rgb(var(--c-surface)); border-bottom: 1px solid rgb(var(--c-border)); }
.dv__foot { justify-content: space-between; flex-wrap: wrap; border-bottom: 0; border-top: 1px solid rgb(var(--c-border)); }
.dv__btn { display: inline-grid; place-items: center; width: 44px; height: 44px; border-radius: 12px; font-size: 1.25rem; color: rgb(var(--c-ink)); }
.dv__btn:hover:not(:disabled) { background: rgb(var(--c-ink) / 0.1); }
.dv__btn:disabled { opacity: 0.35; }
.dv__zoom { min-width: 56px; height: 44px; font-size: 0.875rem; border-radius: 12px; color: rgb(var(--c-ink)); }
.dv__group { display: flex; align-items: center; }
.dv__body { flex: 1; min-height: 0; display: flex; }
.dv__thumbs { width: 190px; flex: none; overflow-y: auto; padding: 14px; display: grid; align-content: start; gap: 12px; border-inline-end: 1px solid rgb(var(--c-border)); scrollbar-width: thin; }
.dv__thumb { display: block; border-radius: 10px; overflow: hidden; border: 2px solid transparent; text-align: center; color: rgb(var(--c-muted)); }
.dv__thumb img { width: 100%; display: block; background: #fff; border-radius: 6px; }
.dv__thumb--on { border-color: rgb(var(--c-teal-700)); color: rgb(var(--c-ink)); }
.dv__stage { flex: 1; min-width: 0; overflow: auto; display: grid; place-items: center; padding: 16px; }
.dv__stage canvas { background: #fff; border-radius: 6px; max-width: none; }
.dv__center { flex: 1; display: grid; place-items: center; padding: 24px; }
@media (max-width: 899px) { .dv__wide { display: none; } .dv__thumbs { display: none; } .dv__group.dv__wide { display: none; } }
</style>
