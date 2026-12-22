import type { Ref } from 'vue'

/**
 * `trackViewProgress` (utils/viewProgress.ts) for a component's element: `--p` runs from 0 to 1 while the element
 * travels up the screen. With reduced motion nothing runs, so the element keeps its resting state (`--p: 1` in CSS).
 */
export function useViewProgress(target: Ref<HTMLElement | null>, options: { from?: number; to?: number; onUpdate?: (p: number) => void } = {}) {
  let stop: (() => void) | undefined
  onMounted(() => {
    const el = target.value
    if (!el || !('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return
    stop = trackViewProgress(el, options)
  })
  onBeforeUnmount(() => stop?.())
}
