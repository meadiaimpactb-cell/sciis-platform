import type { Ref } from 'vue'

/**
 * How far an element has travelled up the screen, as a number from 0 to 1, written to the CSS variable `--p` on the
 * element (and handed to `onUpdate`). `from` and `to` are the positions of the element's top edge, as fractions of
 * the viewport height, where the progress starts and ends. One requestAnimationFrame per scroll, and only while the
 * element is near the screen. With reduced motion nothing runs, so the element keeps its resting state (`--p: 1` in CSS).
 */
export function useViewProgress(target: Ref<HTMLElement | null>, options: { from?: number; to?: number; onUpdate?: (p: number) => void } = {}) {
  const from = options.from ?? 0.9
  const to = options.to ?? 0.4
  let frame = 0
  let listening = false
  let observer: IntersectionObserver | undefined

  const measure = () => {
    frame = 0
    const el = target.value
    if (!el) return
    const vh = window.innerHeight || 1
    const p = Math.min(1, Math.max(0, (vh * from - el.getBoundingClientRect().top) / (vh * (from - to))))
    el.style.setProperty('--p', p.toFixed(4))
    options.onUpdate?.(p)
  }
  const onScroll = () => { if (!frame) frame = requestAnimationFrame(measure) }
  const listen = (on: boolean) => {
    if (on === listening) return
    listening = on
    if (on) {
      window.addEventListener('scroll', onScroll, { passive: true })
      window.addEventListener('resize', onScroll, { passive: true })
    }
    else {
      window.removeEventListener('scroll', onScroll)
      window.removeEventListener('resize', onScroll)
    }
  }

  onMounted(() => {
    const el = target.value
    if (!el || !('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return
    measure()
    observer = new IntersectionObserver((entries) => {
      listen(entries.some((e) => e.isIntersecting))
      measure()
    }, { rootMargin: '25% 0px 25% 0px' })
    observer.observe(el)
  })
  onBeforeUnmount(() => {
    observer?.disconnect()
    listen(false)
    if (frame) cancelAnimationFrame(frame)
  })
}
