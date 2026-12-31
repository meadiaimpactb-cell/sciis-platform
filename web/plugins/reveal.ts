// Design v9 — `v-reveal`: an element that is still below the screen rises into place when the visitor reaches it.
//   v-reveal            the element itself
//   v-reveal.group      its children, one after another
//   v-reveal.photo      a photograph: uncovered from its top edge while it settles
// Inner public pages need no markup: after each navigation the blocks of their sections (`.section-y > .container-x`)
// are treated the same way; their lists (`.tcols`, `.drows`, `.q-list`) arrive item by item; the line of a `.steps`
// list fills as the visitor reads down it and each step lights when the line reaches it; a `.photo-drift` picture
// drifts a little slower than the page; a framed photograph (`.pframe`, theme-site.css) draws its two corners.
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

  // framed photographs that wait below the screen: their corners are drawn a moment after they arrive
  let fio: IntersectionObserver | undefined
  const frames = () => (fio ??= new IntersectionObserver((entries) => {
    for (const e of entries) {
      if (!e.isIntersecting) continue
      fio!.unobserve(e.target)
      window.setTimeout(() => e.target.removeAttribute('data-pf-wait'), 260)
    }
  }, { rootMargin: '0px 0px -14% 0px' }))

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
    const LISTS = '.tcols, .drows, .q-list'
    let trackers: (() => void)[] = []
    const still = () => !('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches
    const free = (el: HTMLElement) => !el.classList.contains('rv') && !el.closest('[data-still]')
    nuxtApp.hook('page:start', () => { trackers.forEach((stop) => stop()); trackers = [] })
    // the page that arrives after a move to another path comes up as it appears (motion.css `.page-enter`). A page that
    // opens on a stage (the home page, PageHero) has its own arrival, the window opening to its frame: fading the whole
    // page in would leave the clear bar of the site over the light ground for a moment
    let moved = false
    useRouter().afterEach((to, from) => { if (to.path !== from.path && from.matched.length) moved = true })
    nuxtApp.hook('page:finish', () => {
      if (still()) return
      if (moved) {
        moved = false
        const page = document.getElementById('main')
        if (page) page.classList.remove('page-enter')
        if (page && !page.querySelector('.stage, .pstage')) {
          void page.offsetWidth
          page.classList.add('page-enter')
          page.addEventListener('animationend', (e) => { if (e.target === page) page.classList.remove('page-enter') }, { once: true })
        }
      }
      // two frames: the new page is in the document and the scroll position has been reset
      requestAnimationFrame(() => requestAnimationFrame(() => {
        const main = document.querySelector('main')
        if (!main) return
        const blocks = main.querySelectorAll<HTMLElement>('.section-y > .container-x > *, .section-y > .site-wrap > *')
        if (blocks.length <= 80) blocks.forEach((el) => { if (free(el) && !el.matches(LISTS)) queue.push({ el, group: false, photo: false }) })
        main.querySelectorAll<HTMLElement>(LISTS).forEach((el) => { if (el.children.length <= 24 && free(el) && !el.querySelector(':scope > .rv')) queue.push({ el, group: true, photo: false }) })
        frame ||= requestAnimationFrame(flush)

        // steps: only a list that is still below the screen starts empty, so nothing on screen ever changes state
        const vh = window.innerHeight
        const steps = [...main.querySelectorAll<HTMLElement>('.steps:not(.steps--live)')].filter((el) => !el.closest('[data-still]') && el.getBoundingClientRect().top > vh * 0.94)
        for (const el of steps) {
          const items = [...el.children] as HTMLElement[]
          const row = el.classList.contains('steps--row') && window.matchMedia('(min-width: 1024px)').matches
          el.classList.add('steps--live')
          trackers.push(trackViewProgress(el, { from: row ? 0.86 : 0.8, to: row ? 0.5 : 0.3, onUpdate: (p) => { const reached = Math.ceil(p * items.length); items.forEach((li, n) => li.classList.toggle('is-reached', n < reached)) } }))
        }
        main.querySelectorAll<HTMLElement>('.photo-drift').forEach((el) => { trackers.push(trackViewProgress(el, { from: 1, to: -0.35 })) })

        // photo frames (utils/photoFrames.ts): only a photograph still below the screen waits, so nothing on screen changes
        const root = document.documentElement
        if (root.hasAttribute('data-frame') && !root.hasAttribute('data-frame-still')) {
          const framed = [...main.querySelectorAll<HTMLElement>(root.hasAttribute('data-frame-cards') ? '.pframe, .pframe-card' : '.pframe')]
          const waiting = framed.filter((el) => !el.hasAttribute('data-pf-wait') && !el.closest('[data-still]') && el.getBoundingClientRect().top > vh * 0.94)
          for (const el of waiting) { el.setAttribute('data-pf-wait', ''); frames().observe(el) }
        }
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
