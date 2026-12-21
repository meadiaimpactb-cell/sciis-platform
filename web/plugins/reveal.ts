// Design v9 — `v-reveal`: an element that is still below the screen rises into place when the visitor reaches it.
//   v-reveal            the element itself
//   v-reveal.group      its children, one after another
//   v-reveal.photo      a photograph: uncovered from its top edge while it settles
// Inner public pages need no markup: after each navigation the blocks of their sections (`.section-y > .container-x`)
// are treated the same way.
// Rules that keep it safe and fast: an element already on screen is never hidden (no flash while the page hydrates);
// positions are read once per frame for all new elements together; one IntersectionObserver serves the whole page;
// the helper classes are removed when the movement ends; with reduced motion, or without JavaScript, nothing is hidden.
import type { DirectiveBinding } from 'vue'

type Item = { el: HTMLElement; group: boolean; photo: boolean }

export default defineNuxtPlugin((nuxtApp) => {
  let io: IntersectionObserver | undefined
  let queue: Item[] = []
  let frame = 0
  const targets = new WeakMap<Element, HTMLElement[]>()

  const settle = (el: HTMLElement, index: number) => {
    el.classList.add('rv-in')
    window.setTimeout(() => { el.classList.remove('rv', 'rv--photo', 'rv-in'); el.style.removeProperty('--ri') }, 1100 + index * 75)
  }
  const observer = () => (io ??= new IntersectionObserver((entries) => {
    for (const e of entries) {
      if (!e.isIntersecting) continue
      io!.unobserve(e.target)
      targets.get(e.target)?.forEach(settle)
      targets.delete(e.target)
    }
  }, { rootMargin: '0px 0px -9% 0px' }))

  const flush = () => {
    frame = 0
    const items = queue; queue = []
    // read every position first, then write: one layout for the whole batch
    const below = items.filter((i) => i.el.isConnected && i.el.getBoundingClientRect().top > window.innerHeight * 0.94)
    for (const { el, group, photo } of below) {
      const parts = group ? ([...el.children] as HTMLElement[]) : [el]
      parts.forEach((p, n) => { p.classList.add('rv'); if (photo) p.classList.add('rv--photo'); if (group) p.style.setProperty('--ri', String(Math.min(n, 8))) })
      targets.set(el, parts)
      observer().observe(el)
    }
  }

  if (import.meta.client) {
    const still = () => !('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches
    nuxtApp.hook('page:finish', () => {
      if (still()) return
      // two frames: the new page is in the document and the scroll position has been reset
      requestAnimationFrame(() => requestAnimationFrame(() => {
        const blocks = document.querySelectorAll<HTMLElement>('main .section-y > .container-x > *, main .section-y > .site-wrap > *')
        if (blocks.length > 80) return
        blocks.forEach((el) => { if (!el.classList.contains('rv') && !el.closest('[data-still]')) queue.push({ el, group: false, photo: false }) })
        frame ||= requestAnimationFrame(flush)
      }))
    })
  }

  nuxtApp.vueApp.directive('reveal', {
    getSSRProps: () => ({}),
    mounted(el: HTMLElement, binding: DirectiveBinding) {
      if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
      queue.push({ el, group: !!binding.modifiers.group, photo: !!binding.modifiers.photo })
      frame ||= requestAnimationFrame(flush)
    },
    unmounted(el: HTMLElement) { io?.unobserve(el); targets.delete(el) },
  })
})
