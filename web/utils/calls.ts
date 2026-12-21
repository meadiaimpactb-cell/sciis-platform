/** CALL — the call desk: shapes of the API (see api/app/Services/Calls) and the few rules the screen needs while someone types. */
export type CallAnswer = string | number | string[] | null
export type CallQuestionType = 'one' | 'many' | 'select' | 'text' | 'area' | 'number' | 'date'
export interface CallOption { id: string, label: string, points: number | null, stop: boolean, solo: boolean, required: boolean }
export interface CallCondition { question: string, options: string[], when_empty: boolean }
export interface CallQuestion {
  id: string, text: string, note: string, type: CallQuestionType, required: boolean, active: boolean, judge: boolean
  scoring: 'options' | 'best' | 'answered' | 'required' | null, options: CallOption[], show: CallCondition | null
}
export type CallAxis = 'readiness' | 'feasibility' | 'impact'
export interface CallSection { id: string, title: string, note: string, axis: CallAxis, questions: CallQuestion[] }
export interface CallGuide {
  sections: CallSection[], statuses: { id: string, label: string }[], weights: Record<CallAxis, number>, ready_at: number, application_weights: Record<string, number>
  texts: Record<'intro' | 'promise' | 'closing' | 'follow_up' | 'summary_title' | 'summary_note', string>, faq: { question: string, answer: string }[]
}
export interface CallField { key: string, label: string, max: number, long: boolean }
export type CallVerdict = 'idle' | 'blocked' | 'missing' | 'ready' | 'weak'

/** A lead as the lists show it. */
export interface CallRow {
  id: string, source_row: number | null, name: string, city: string | null, region: string | null, sector: string | null
  contact_name: string | null, contact_role: string | null, phone: string | null, whatsapp: string | null, email: string | null, asset: string
  origin: 'file' | 'manual' | 'site', reference_no: string | null, requested_at: string | null
  priority: 1 | 2 | 3, status: string, next_on: string | null, mark: -1 | 0 | 1, team_marks: number, attempts: number, last_attempt: string | null
  worked_by: string | null, worked_at: string | null, duplicate_of: string | null, application_score: number, application_good: string[], application_gaps: string[]
  started: boolean, score: number, axes: Record<CallAxis, number>, verdict: CallVerdict, verdict_label: string, missing: number, blockers: string[], good: string[], gaps: string[]
  match: { region: string | null, asked_region: string | null, stage: string | null, types: string[], amount: number | null, asset: string | null }
}
/** …and once it is open. */
export interface CallLead extends CallRow {
  fields: Record<string, string>, flags: string[], answers: Record<string, CallAnswer>, notes: string | null
  attempt_log: { id: number, at: string, by: string | null, mine: boolean }[]
  texts: { intro: string, follow_up: string, summary: { text: string, reveals: boolean } }
  account: { since: string, opportunity: { uuid: string, name: string, status: string } | null } | null
}
export interface CallInvestor { id: number, name: string, sectors: string[], regions: string[], min: number | null, max: number | null }
export interface CallDeskData { guide: CallGuide, leads: CallRow[], fields: CallField[], can_edit_guide: boolean }

export const CALL_AXES: CallAxis[] = ['readiness', 'feasibility', 'impact']
/** Fields read before the call, in the order the council reads them. */
export const CALL_KNOWN = ['sector', 'entity_type', 'ownership', 'asset_types', 'asset_count', 'total_value', 'utilisation', 'top_asset', 'description', 'liquidity', 'goals', 'reason', 'team', 'team_commitment', 'data_commitment', 'licence_no', 'founded_on', 'email']
/** An organisation of this sector fits an investor of any sector. */
export const CALL_ANY_SECTOR = 'متعدد المجالات'
export const VERDICT_TONE: Record<CallVerdict, 'ok' | 'wait' | 'bad' | 'off'> = { idle: 'off', blocked: 'bad', missing: 'wait', ready: 'ok', weak: 'wait' }

export const hasAnswer = (v: CallAnswer | undefined): boolean => (Array.isArray(v) ? v.length > 0 : v != null && String(v).trim() !== '')

/** The same rule as CallGuideService::visible(), so a question opens the moment its answer is picked. */
export const isAsked = (q: CallQuestion, answers: Record<string, CallAnswer>): boolean => {
  if (!q.active) return false
  if (!q.show) return true
  const given = answers[q.show.question]
  return hasAnswer(given) ? ([] as string[]).concat(given as string | string[]).some((v) => q.show!.options.includes(String(v))) : q.show.when_empty
}

export const optionsOf = (guide: CallGuide, id: string): CallOption[] => guide.sections.flatMap((s) => s.questions).find((q) => q.id === id)?.options ?? []
export const labelOf = (guide: CallGuide, id: string, option: string | null): string => optionsOf(guide, id).find((o) => o.id === option)?.label ?? ''
export const sectorsOf = (rows: CallRow[]): string[] => [...new Set(rows.map((r) => r.sector).filter((s): s is string => !!s))].sort((a, b) => a.localeCompare(b, 'ar'))
/** Riyadh's today as YYYY-MM-DD, to tell a follow-up that is due. */
export const callToday = (): string => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Riyadh' }).format(new Date())

/** Saves a sheet Excel opens with its Arabic intact; text that begins like a formula stays text. */
export const downloadCsv = (name: string, rows: (string | number | null)[][]) => {
  const cell = (v: string | number | null) => { const s = String(v ?? ''); return `"${(/^[=+\-@]/.test(s) ? `'${s}` : s).replace(/"/g, '""')}"` }
  const url = URL.createObjectURL(new Blob(['\uFEFF' + rows.map((r) => r.map(cell).join(',')).join('\r\n')], { type: 'text/csv' }))
  const a = Object.assign(document.createElement('a'), { href: url, download: name })
  a.click()
  setTimeout(() => URL.revokeObjectURL(url), 5000)
}
