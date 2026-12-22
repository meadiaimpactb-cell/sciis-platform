import type { CallAnswer, CallLead, CallOutcome } from '~/utils/calls'
import { toastApiError } from '~/utils/notify'

interface Patch {
  answers?: Record<string, CallAnswer>, status?: string, next_on?: string | null, notes?: string | null
  outcome?: CallOutcome | null, exceptional?: boolean, account_manager?: string | null, meeting_notes?: string | null
}
const DELAY = 600
const RETRY = 5000

/**
 * CALL — one open lead with autosave: only what changed is sent, shortly after the typing stops, so two callers can work on
 * the same organisation. What could not be sent stays on the screen and is tried again.
 */
export const useCallLead = (onSaved: (lead: CallLead) => void) => {
  const api = useApi()
  const lead = ref<CallLead | null>(null)
  const answers = ref<Record<string, CallAnswer>>({})
  const call = reactive({ status: '', next_on: '', notes: '', outcome: null as CallOutcome | null, exceptional: false, account_manager: '', meeting_notes: '' })
  const loading = ref(false)
  const error = ref(false)
  const state = ref<'idle' | 'saving' | 'saved' | 'failed'>('idle')
  let pending: Patch = {}
  let running: Promise<boolean> | null = null
  let timer: ReturnType<typeof setTimeout> | undefined

  const dirty = () => Object.keys(pending).length > 0
  // the server trims: keep what is on the screen while it only differs by a space being typed
  const keep = <T>(mine: T, theirs: T): T => (typeof mine === 'string' && typeof theirs === 'string' && mine.trim() === theirs.trim() ? mine : theirs)

  const take = (next: CallLead) => {
    const same = lead.value?.id === next.id
    answers.value = {
      ...Object.fromEntries(Object.entries(next.answers).map(([k, v]) => [k, same ? keep(answers.value[k], v) : v])),
      ...pending.answers,
    }
    call.status = pending.status ?? next.status
    call.next_on = (pending.next_on !== undefined ? pending.next_on : next.next_on) ?? ''
    call.notes = (pending.notes !== undefined ? pending.notes : same ? keep(call.notes, next.notes ?? '') : next.notes) ?? ''
    call.outcome = pending.outcome !== undefined ? pending.outcome : next.outcome
    call.exceptional = pending.exceptional ?? next.exceptional
    call.account_manager = (pending.account_manager !== undefined ? pending.account_manager : same ? keep(call.account_manager, next.account_manager ?? '') : next.account_manager) ?? ''
    call.meeting_notes = (pending.meeting_notes !== undefined ? pending.meeting_notes : next.meeting_notes) ?? ''
    lead.value = next
    onSaved(next)
  }

  const send = async (): Promise<boolean> => {
    const id = lead.value!.id
    const sent = pending
    pending = {}
    state.value = 'saving'
    try {
      const { data } = await api.patch<{ data: CallLead }>(`/admin/calls/${id}`, sent)
      if (lead.value?.id === id) take(data)
      else onSaved(data)
      if (!dirty()) state.value = 'saved'
      return true
    } catch (e) {
      const status = (e as { status?: number }).status ?? 0
      if (status >= 400 && status < 500 && ![401, 408, 419, 429].includes(status)) {
        // refused: say why, and show what is really stored
        void toastApiError(e)
        state.value = 'idle'
        if (lead.value?.id === id) await load(id)
        return true
      }
      pending = { ...sent, ...pending, ...(sent.answers || pending.answers ? { answers: { ...sent.answers, ...pending.answers } } : {}) }
      state.value = 'failed'
      clearTimeout(timer)
      timer = setTimeout(() => void flush(), RETRY)
      return false
    }
  }

  /** Sends what is waiting; false when it could not be saved. */
  const flush = async (): Promise<boolean> => {
    clearTimeout(timer)
    if (running) await running
    if (!dirty() || !lead.value) return true
    running = send()
    try { return await running } finally { running = null }
  }

  const change = (patch: Patch) => {
    pending = { ...pending, ...patch, ...(patch.answers ? { answers: { ...pending.answers, ...patch.answers } } : {}) }
    clearTimeout(timer)
    timer = setTimeout(() => void flush(), DELAY)
  }
  const answer = (id: string, value: CallAnswer) => {
    answers.value = { ...answers.value, [id]: value }
    change({ answers: { [id]: value } })
  }
  const setCall = (key: 'status' | 'next_on' | 'notes' | 'account_manager' | 'meeting_notes', value: string) => {
    call[key] = value
    change(key === 'status' ? { status: value } : { [key]: value || null })
  }
  /** A conclusion is one press, not typing: it is sent at once, with whatever else was waiting. */
  const classify = (patch: { outcome?: CallOutcome | null, exceptional?: boolean }) => {
    Object.assign(call, patch)
    change(patch)
    return flush()
  }

  const load = async (id: string) => {
    loading.value = true
    error.value = false
    try {
      const { data } = await api.get<{ data: CallLead }>(`/admin/calls/${id}`)
      take(data)
    } catch { error.value = true } finally { loading.value = false }
  }
  const open = async (id: string) => {
    if (lead.value && lead.value.id !== id && !(await flush())) return false
    if (lead.value?.id !== id) { lead.value = null; state.value = 'idle' }
    await load(id)
    return true
  }

  const warn = (e: BeforeUnloadEvent) => { if (dirty() || running) { void flush(); e.preventDefault() } }
  onMounted(() => window.addEventListener('beforeunload', warn))
  onBeforeUnmount(() => { window.removeEventListener('beforeunload', warn); void flush() })

  return { lead, answers, call, loading, error, state, take, flush, answer, setCall, classify, load, open, dirty }
}
