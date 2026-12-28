/**
 * Admin → content → «المركز الإعلامي»: moving an article among the articles of its section. The list changes at once; the
 * requests leave one after the other, and quick steps with the arrow keys leave as one. What is sent is the neighbour
 * the article now stands beside, so it is right whatever page or filter is on the screen.
 */
import type { ContentItem } from '~/types/api'

export interface MediaSection { key: string; name: string | null; total: number; manual: boolean }
export interface MediaMoved { section: string; from: number; place: number; total: number }

/** Articles and dated ones are numbered apart: the address of an item needs both. */
export const mediaRef = (c: Pick<ContentItem, 'id' | 'kind'>) => `${c.kind === 'events' ? 'events' : 'news'}/${c.id}`

export function useMediaOrder(o: {
  items: Ref<ContentItem[] | null>
  sections: () => MediaSection[]
  state: () => string | undefined
  done: (ref: string, moved: MediaMoved) => void
  failed: (e: unknown) => void
}) {
  const api = useApi()
  let queue: Promise<unknown> = Promise.resolve()
  let waiting: string | null = null
  let timer: ReturnType<typeof setTimeout> | undefined

  const send = (item: string, to: { after?: string; before?: string; place?: number }) => {
    const state = o.state()
    queue = queue
      .then(() => api.put<{ data: MediaMoved }>('/admin/content/media/order', { item, ...to, state }))
      .then((r) => { if (!waiting) o.done(item, r.data) }, o.failed)
    return queue
  }
  /** Sends the step that is still waiting; settled once everything on its way was answered. */
  const settle = () => {
    clearTimeout(timer)
    const list = o.items.value ?? []
    const i = list.findIndex((c) => mediaRef(c) === waiting)
    waiting = null
    const me = list[i]
    if (!me) return queue
    const [above, below] = [list[i - 1], list[i + 1]]
    if (above?.section === me.section) return send(mediaRef(me), { after: mediaRef(above!) })
    if (below?.section === me.section) return send(mediaRef(me), { before: mediaRef(below!) })
    return queue
  }
  onBeforeUnmount(() => { void settle() })

  /** From one row to another of the same section on this page; `wait` gathers the steps that follow. */
  const step = (section: string, from: number, to: number, wait = 0): ContentItem | null => {
    const rows = (o.items.value ?? []).filter((c) => c.section === section)
    if (from === to || !rows[from] || !rows[to]) return null
    if (waiting && waiting !== mediaRef(rows[from]!)) void settle()
    const places = rows.map((c) => c.place)
    rows.splice(to, 0, ...rows.splice(from, 1))
    let n = 0
    o.items.value = o.items.value!.map((c) => (c.section === section ? { ...rows[n]!, place: places[n++] } : c))
    const of = o.sections().find((s) => s.key === section)
    if (of) of.manual = true
    waiting = mediaRef(rows[to]!)
    clearTimeout(timer)
    if (wait) timer = setTimeout(settle, wait)
    else void settle()
    return { ...rows[to]!, place: places[to] }
  }
  /** To a place typed as a number, on this page or another one: the list is read again afterwards. */
  const toPlace = async (c: ContentItem, place: number) => {
    void settle()
    await send(mediaRef(c), { place })
  }

  return { step, toPlace, settle }
}
