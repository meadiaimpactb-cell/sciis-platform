import type { Ref } from 'vue'

/**
 * A picture that leans a few pixels away from the pointer, eased, so a banner feels like a window and not a poster.
 * Writes `--mx` and `--my` (pixels) on the element; the CSS decides what moves. Mouse and trackpad only (`hover: hover`,
 * `pointer: fine`): nothing runs on touch screens or with reduced motion. One requestAnimationFrame loop that stops as
 * soon as the picture has caught up with the pointer; `live` is false while the element is off screen.
 */
export function usePointerDrift(target: Ref<HTMLElement | null>, options: { max?: number; onLive?: (live: boolean) => void } = {}) {
  const max = options.max ?? 14
  let frame = 0
  let tx = 0, ty = 0, x = 0, y = 0
  let observer: IntersectionObserver | undefined
  let el: HTMLElement | null = null

  const step = () => {
    frame = 0
    x += (tx - x) * 0.07
    y += (ty - y) * 0.07
    if (Math.abs(tx - x) < 0.05 && Math.abs(ty - y) < 0.05) { x = tx; y = ty }
    el?.style.setProperty('--mx', x.toFixed(2))
    el?.style.setProperty('--my', y.toFixed(2))
    if (x !== tx || y !== ty) frame = requestAnimationFrame(step)
  }
  const aim = (nx: number, ny: number) => { tx = nx; ty = ny; frame ||= requestAnimationFrame(step) }
  const onMove = (e: PointerEvent) => {
    if (e.pointerType === 'touch' || !el) return
    const r = el.getBoundingClientRect()
    aim(-((e.clientX - r.left) / r.width - 0.5) * 2 * max, -((e.clientY - r.top) / r.height - 0.5) * 2 * max * 0.6)
  }
  const onLeave = () => aim(0, 0)

  onMounted(() => {
    el = target.value
    if (!el || !('IntersectionObserver' in window)) return
    // the banner reports when it is on screen, so its endless animations can rest while nobody sees them
    observer = new IntersectionObserver((entries) => options.onLive?.(entries.some((e) => e.isIntersecting)))
    observer.observe(el)
    if (matchMedia('(prefers-reduced-motion: reduce)').matches || !matchMedia('(hover: hover) and (pointer: fine)').matches) return
    el.addEventListener('pointermove', onMove, { passive: true })
    el.addEventListener('pointerleave', onLeave, { passive: true })
  })
  onBeforeUnmount(() => {
    observer?.disconnect()
    el?.removeEventListener('pointermove', onMove)
    el?.removeEventListener('pointerleave', onLeave)
    if (frame) cancelAnimationFrame(frame)
  })
}
