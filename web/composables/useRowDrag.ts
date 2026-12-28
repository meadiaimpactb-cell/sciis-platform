/**
 * Dragging a row of a list by its handle, with a mouse or a finger: the row follows the pointer, the others make room,
 * and the page scrolls by itself near its edges. The handle is a button inside the row; the row's parent is the list
 * (a screen may have several, each with its own `list` name, and a row never leaves its own). Used by «مشاريعنا» and the
 * media centre; the look is in assets/css/main.css (`row-drag`, `row-grip`).
 */
interface RowDrag { list: string; from: number; to: number; dy: number; h: number }

export function useRowDrag(drop: (from: number, to: number, list: string) => void) {
  const drag = ref<RowDrag | null>(null)
  let boxes: { top: number; h: number }[] = []
  let startY = 0
  let pointerY = 0
  let frame = 0
  let grip: { el: HTMLElement; id: number } | null = null

  const follow = () => {
    const d = drag.value
    if (!d) return
    const me = boxes[d.from]!
    const last = boxes[boxes.length - 1]!
    d.dy = Math.min(Math.max(pointerY + window.scrollY - startY, boxes[0]!.top - me.top), last.top + last.h - me.top - me.h)
    const top = me.top + d.dy
    let to = d.from
    while (to < boxes.length - 1 && top + me.h > boxes[to + 1]!.top + boxes[to + 1]!.h / 2) to++
    if (to === d.from) while (to > 0 && top < boxes[to - 1]!.top + boxes[to - 1]!.h / 2) to--
    d.to = to
  }
  const tick = () => {
    if (!drag.value) return
    const above = 130 - pointerY
    const below = pointerY - (window.innerHeight - 90)
    const by = above > 0 ? -Math.min(18, above / 5) : below > 0 ? Math.min(18, below / 5) : 0
    if (by) { window.scrollBy({ top: by, behavior: 'instant' }); follow() }
    frame = requestAnimationFrame(tick)
  }
  const down = (e: PointerEvent, i: number, list = '') => {
    const el = e.currentTarget as HTMLElement
    const rows = el.closest('li')?.parentElement
    if (e.button !== 0 || drag.value || !rows) return
    boxes = [...rows.children].map((row) => { const r = row.getBoundingClientRect(); return { top: r.top + window.scrollY, h: r.height } })
    pointerY = e.clientY
    startY = e.clientY + window.scrollY
    grip = { el, id: e.pointerId }
    el.setPointerCapture(e.pointerId)
    drag.value = { list, from: i, to: i, dy: 0, h: boxes[i]!.h }
    frame = requestAnimationFrame(tick)
  }
  const move = (e: PointerEvent) => { if (drag.value && e.pointerId === grip?.id) { pointerY = e.clientY; follow() } }
  const end = (keep: boolean) => {
    const d = drag.value
    cancelAnimationFrame(frame)
    if (grip?.el.hasPointerCapture(grip.id)) grip.el.releasePointerCapture(grip.id)
    grip = null
    drag.value = null
    if (d && keep && d.from !== d.to) drop(d.from, d.to, d.list)
  }
  onBeforeUnmount(() => { cancelAnimationFrame(frame); drag.value = null })

  /** Where a row is drawn while another one is held. */
  const shift = (i: number, list = '') => {
    const d = drag.value
    if (!d || d.list !== list) return undefined
    if (i === d.from) return { transform: `translate3d(0, ${d.dy}px, 0)` }
    if (i > d.from && i <= d.to) return { transform: `translate3d(0, ${-d.h}px, 0)` }
    if (i < d.from && i >= d.to) return { transform: `translate3d(0, ${d.h}px, 0)` }
    return undefined
  }
  const held = (i: number, list = '') => drag.value?.list === list && drag.value.from === i

  return { drag, down, move, end, shift, held }
}
