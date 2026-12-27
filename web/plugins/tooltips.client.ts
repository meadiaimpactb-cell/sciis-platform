// UX — one tooltip for the whole platform, so every icon explains itself without per-component code.
// Shown for:
//  - any icon-only button or link (no visible text): the tip is its aria-label (or title);
//  - any element with `data-tip` (and an optional bold first line in `data-tip-title`): glossary terms, help buttons,
//    status icons.
// It opens on hover (after a short delay), on keyboard focus, and on a long press on touch screens; elements marked
// `data-tip-toggle` (the "?" help buttons, glossary terms) also open and close it with a tap or click. One shared
// element (#ui-tip) is positioned next to the target; native `title` tooltips are suppressed so the two never stack.
export default defineNuxtPlugin(() => {
  const tip = document.createElement('div')
  tip.id = 'ui-tip'
  tip.className = 'ui-tip'
  tip.setAttribute('role', 'tooltip')
  tip.hidden = true
  document.body.appendChild(tip)

  let target: HTMLElement | null = null
  let showTimer: ReturnType<typeof setTimeout> | undefined
  let hideTimer: ReturnType<typeof setTimeout> | undefined
  let pressTimer: ReturnType<typeof setTimeout> | undefined
  let pinned = false

  /** Text the user can see (screen-reader-only text does not count). */
  const visibleText = (el: HTMLElement) => {
    const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT)
    let text = ''
    for (let n = walker.nextNode(); n; n = walker.nextNode()) {
      if (!(n.parentElement?.closest('.sr-only'))) text += n.textContent ?? ''
    }
    return text.trim()
  }

  /** The element that owns a tooltip at this point of the DOM, if any. */
  const owner = (from: EventTarget | null): HTMLElement | null => {
    if (!(from instanceof Element) || from.closest('[data-no-tip], #ui-tip')) return null
    const marked = from.closest<HTMLElement>('[data-tip]')
    if (marked?.dataset.tip) return marked
    const control = from.closest<HTMLElement>('button, a[href], [role="button"], summary')
    if (!control) return null
    const label = control.getAttribute('aria-label') || control.getAttribute('title') || control.dataset.tipNative
    // icon-only: no visible text, or just a symbol such as "×", "+" or an arrow
    const text = visibleText(control)
    return label && (!text || /^[^\p{L}\p{N}]{1,2}$/u.test(text)) ? control : null
  }

  const contentOf = (el: HTMLElement) => {
    // keep the native tooltip from appearing on top of ours
    const title = el.getAttribute('title')
    if (title) {
      el.dataset.tipNative = title
      el.removeAttribute('title')
    }
    return {
      title: el.dataset.tipTitle || '',
      body: el.dataset.tip || el.getAttribute('aria-label') || el.dataset.tipNative || '',
    }
  }

  const place = (el: HTMLElement) => {
    const r = el.getBoundingClientRect()
    const t = tip.getBoundingClientRect()
    const gap = 10
    let top = r.top - t.height - gap
    let below = false
    if (top < 8) {
      top = r.bottom + gap
      below = true
    }
    const left = Math.min(Math.max(8, r.left + r.width / 2 - t.width / 2), window.innerWidth - t.width - 8)
    tip.style.top = `${Math.round(top)}px`
    tip.style.left = `${Math.round(left)}px`
    tip.dataset.side = below ? 'bottom' : 'top'
    tip.style.setProperty('--arrow-x', `${Math.round(r.left + r.width / 2 - left)}px`)
  }

  const show = (el: HTMLElement) => {
    clearTimeout(hideTimer)
    const { title, body } = contentOf(el)
    // a button whose panel is open needs no explanation, and the tip would cover the panel
    if (!body || (el.getAttribute('aria-expanded') === 'true' && !el.hasAttribute('data-tip-toggle'))) return
    if (target && target !== el) target.removeAttribute('aria-describedby')
    target = el
    tip.replaceChildren()
    if (title) {
      const strong = document.createElement('strong')
      strong.textContent = title
      tip.append(strong)
    }
    const p = document.createElement('span')
    p.textContent = body
    tip.append(p)
    tip.hidden = false
    tip.classList.remove('ui-tip--on')
    place(el)
    requestAnimationFrame(() => tip.classList.add('ui-tip--on'))
    // An explanation (data-tip) describes its element; an icon's own label would only be read twice.
    if (el.dataset.tip) el.setAttribute('aria-describedby', 'ui-tip')
  }

  const hide = () => {
    clearTimeout(showTimer)
    pinned = false
    if (target) target.removeAttribute('aria-describedby')
    target = null
    tip.classList.remove('ui-tip--on')
    tip.hidden = true
  }

  document.addEventListener('pointerover', (e) => {
    if (e.pointerType === 'touch' || pinned) return
    const el = owner(e.target)
    if (!el || el === target) return
    clearTimeout(showTimer)
    showTimer = setTimeout(() => show(el), target ? 0 : 350)
  })
  document.addEventListener('pointerout', (e) => {
    if (e.pointerType === 'touch' || pinned) return
    const el = owner(e.target)
    if (!el) return
    if (e.relatedTarget instanceof Node && el.contains(e.relatedTarget)) return
    clearTimeout(showTimer)
    hideTimer = setTimeout(hide, 80)
  })
  document.addEventListener('click', (e) => {
    const el = owner(e.target)
    if (el?.hasAttribute('aria-expanded') && !el.hasAttribute('data-tip-toggle')) hide()
  }, true)
  document.addEventListener('focusin', (e) => {
    const el = owner(e.target)
    if (el && el.matches(':focus-visible')) show(el)
  })
  document.addEventListener('focusout', (e) => {
    if (owner(e.target) === target && !pinned) hide()
  })

  // Touch: a long press explains any icon; tap toggles the help buttons and glossary terms.
  document.addEventListener('pointerdown', (e) => {
    if (e.pointerType !== 'touch') return
    const el = owner(e.target)
    clearTimeout(pressTimer)
    if (!el) {
      if (target) hide()
      return
    }
    if (el.hasAttribute('data-tip-toggle')) return
    pressTimer = setTimeout(() => {
      show(el)
      hideTimer = setTimeout(hide, 2600)
    }, 450)
  }, { passive: true })
  const cancelPress = () => clearTimeout(pressTimer)
  document.addEventListener('pointerup', cancelPress, { passive: true })
  document.addEventListener('pointercancel', cancelPress, { passive: true })

  document.addEventListener('click', (e) => {
    const el = owner(e.target)
    if (el?.hasAttribute('data-tip-toggle')) {
      if (target === el && pinned) return hide()
      show(el)
      pinned = true
      return
    }
    // any other click (an icon button doing its job, or a tap elsewhere) closes the tip — its label may change
    if (target && !(e.target instanceof Node && tip.contains(e.target))) hide()
  })

  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && target) hide() })
  window.addEventListener('scroll', () => { if (target && !pinned) hide(); else if (target) place(target) }, { passive: true, capture: true })
  window.addEventListener('resize', () => target && hide(), { passive: true })
  useRouter().afterEach(() => hide())
})
