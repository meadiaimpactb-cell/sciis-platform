/**
 * The moment an element comes onto the screen, for a movement that plays once (a gauge that fills, a line that is
 * drawn). Returns `rest` (show the finished state, no movement: server render, reduced motion, or the element was
 * already on screen when the page woke up, so nothing ever flashes), `armed` (below the screen: take the starting
 * state) and `in` (it has arrived: move to the finished state).
 */
export function useEnter(target: { readonly value: HTMLElement | null }, options: { margin?: string } = {}) {
  const state = ref<'rest' | 'armed' | 'in'>('rest')
  let observer: IntersectionObserver | undefined
  onMounted(() => {
    const el = target.value
    if (!el || !('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return
    if (el.getBoundingClientRect().top < window.innerHeight) return
    state.value = 'armed'
    observer = new IntersectionObserver((entries) => {
      if (!entries.some((e) => e.isIntersecting)) return
      observer?.disconnect()
      state.value = 'in'
    }, { rootMargin: options.margin ?? '0px 0px -16% 0px' })
    observer.observe(el)
  })
  onBeforeUnmount(() => observer?.disconnect())
  return state
}
