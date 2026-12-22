/**
 * How far an element has travelled up the screen, as a number from 0 to 1: written to the CSS variable `--p` on the
 * element and handed to `onUpdate`. `from` and `to` are the positions of the element's top edge, as fractions of the
 * viewport height, where the progress starts and ends. One requestAnimationFrame per scroll, and only while the
 * element is near the screen. Returns the function that stops it. Callers decide about reduced motion.
 */
export function trackViewProgress(el: HTMLElement, options: { from?: number; to?: number; onUpdate?: (p: number) => void } = {}) {
  const from = options.from ?? 0.9
  const to = options.to ?? 0.4
  let frame = 0
  let listening = false

  const measure = () => {
    frame = 0
    const vh = window.innerHeight || 1
    const p = Math.min(1, Math.max(0, (vh * from - el.getBoundingClientRect().top) / (vh * (from - to))))
    el.style.setProperty('--p', p.toFixed(4))
    options.onUpdate?.(p)
  }
  const onScroll = () => { frame ||= requestAnimationFrame(measure) }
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

  measure()
  const observer = new IntersectionObserver((entries) => {
    listen(entries.some((e) => e.isIntersecting))
    measure()
  }, { rootMargin: '25% 0px 25% 0px' })
  observer.observe(el)

  return () => {
    observer.disconnect()
    listen(false)
    if (frame) cancelAnimationFrame(frame)
  }
}
