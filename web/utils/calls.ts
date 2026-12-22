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
export type CallOrigin = 'file' | 'manual' | 'site'
/** What the team concluded about an opportunity; «exceptional» is a mark of its own beside either. */
export type CallOutcome = 'info' | 'ready'
/** The colour an opportunity wears, by what matters most: exceptional, then the conclusion, then this caller's own list. */
export type CallCategory = 'exc' | 'ready' | 'info' | 'star' | 'rej'
/** The filter above the tabs. */
export type CallTriage = CallOutcome | 'exc'
/** The form that adds an opportunity by hand: choices of each field, the cities of each region. */
export interface CallFormSpec { required: string[], choices: Record<string, string[]>, many: string[], long: string[], cities: Record<string, string[]> }

/** A lead as the lists show it. */
export interface CallRow {
  id: string, source_row: number | null, name: string, city: string | null, region: string | null, sector: string | null
  contact_name: string | null, contact_role: string | null, phone: string | null, whatsapp: string | null, email: string | null, asset: string
  origin: CallOrigin, reference_no: string | null, requested_at: string | null, added_at: string | null, added_by: string | null
  outcome: CallOutcome | null, exceptional: boolean, account_manager: string | null, todo: string | null
  priority: 1 | 2 | 3, status: string, next_on: string | null, mark: -1 | 0 | 1, team_marks: number, attempts: number, last_attempt: string | null
  worked_by: string | null, worked_at: string | null, duplicate_of: string | null, application_score: number, application_good: string[], application_gaps: string[]
  started: boolean, score: number, axes: Record<CallAxis, number>, verdict: CallVerdict, verdict_label: string, missing: number, blockers: string[], good: string[], gaps: string[]
  match: { region: string | null, asked_region: string | null, stage: string | null, types: string[], amount: number | null, asset: string | null }
}
/** …and once it is open. */
export interface CallLead extends CallRow {
  fields: Record<string, string>, flags: string[], answers: Record<string, CallAnswer>, notes: string | null
  meeting_notes: string | null, meeting_notes_at: string | null, meeting_notes_by: string | null
  attempt_log: { id: number, at: string, by: string | null, mine: boolean }[]
  texts: { intro: string, follow_up: string, summary: { text: string, reveals: boolean } }
  account: { since: string, opportunity: { uuid: string, name: string, status: string } | null } | null
}
export interface CallInvestor { id: number, name: string, sectors: string[], regions: string[], min: number | null, max: number | null }
export interface CallDeskData { guide: CallGuide, leads: CallRow[], fields: CallField[], form: CallFormSpec, can_edit_guide: boolean }

export const CALL_AXES: CallAxis[] = ['readiness', 'feasibility', 'impact']
/** Fields read before the call, in the order the council reads them. */
export const CALL_KNOWN = ['sector', 'entity_type', 'ownership', 'asset_types', 'asset_count', 'total_value', 'utilisation', 'top_asset', 'description', 'liquidity', 'goals', 'reason', 'team', 'team_commitment', 'data_commitment', 'licence_no', 'founded_on', 'email']
/** An organisation of this sector fits an investor of any sector. */
export const CALL_ANY_SECTOR = 'متعدد المجالات'
export const VERDICT_TONE: Record<CallVerdict, 'ok' | 'wait' | 'bad' | 'off'> = { idle: 'off', blocked: 'bad', missing: 'wait', ready: 'ok', weak: 'wait' }

export const CALL_CATEGORIES: CallCategory[] = ['exc', 'ready', 'info', 'star', 'rej']
export const CALL_TRIAGE: CallTriage[] = ['info', 'ready', 'exc']
export const CALL_ORIGINS: CallOrigin[] = ['file', 'manual', 'site']
export const callCategory = (r: Pick<CallRow, 'exceptional' | 'outcome' | 'mark'>): CallCategory | null =>
  (r.exceptional ? 'exc' : r.outcome ?? (r.mark > 0 ? 'star' : r.mark < 0 ? 'rej' : null))
export const inTriage = (r: Pick<CallRow, 'exceptional' | 'outcome'>, f: CallTriage | ''): boolean => !f || (f === 'exc' ? r.exceptional : r.outcome === f)

const RICH_TAGS = new Set(['p', 'div', 'br', 'span', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'font', 'ul', 'ol', 'li', 'h3', 'h4', 'blockquote', 'hr', 'a'])
const RICH_REMOVED = 'script,style,iframe,frame,object,embed,applet,link,meta,base,head,title,form,input,button,textarea,select,option,img,picture,source,svg,math,video,audio,canvas,template,noscript'
const RICH_STYLES = new Set(['color', 'background-color', 'font-family', 'font-size', 'font-weight', 'font-style', 'text-decoration', 'text-decoration-line', 'text-align'])
const richStyle = (css: string): string | null => {
  const kept = new Map<string, string>()
  for (const rule of css.split(';')) {
    const at = rule.indexOf(':')
    const property = rule.slice(0, Math.max(at, 0)).trim().toLowerCase()
    const value = rule.slice(at + 1).trim()
    if (RICH_STYLES.has(property) && /^[#\w\s,.%()'"-]{1,120}$/u.test(value) && !/url|expression|image|var\s*\(|attr\s*\(|env\s*\(/i.test(value)) kept.set(property, `${property}: ${value}`)
  }
  return kept.size ? [...kept.values()].join('; ') : null
}
const richAttribute = (tag: string, name: string, value: string): string | null => {
  const low = value.toLowerCase()
  switch (name) {
    case 'style': return richStyle(value)
    case 'href': return tag === 'a' && /^(https?:\/\/|mailto:|tel:)[^\s"'<>]{1,500}$/i.test(value) ? value : null
    case 'dir': return ['rtl', 'ltr', 'auto'].includes(low) ? low : null
    case 'align': return ['right', 'left', 'center', 'justify'].includes(low) ? low : null
    case 'size': return /^[1-7]$/.test(value) ? value : null
    case 'color': return /^(#[0-9a-f]{3,8}|[a-z]{3,20})$/i.test(value) ? value : null
    case 'face': return /^[\w ,'"-]{1,80}$/u.test(value) ? value : null
    default: return null
  }
}
/**
 * Formatted notes before they go into the page: only the tags, attributes and style properties the notes editor makes
 * are kept, anything else loses its wrapper, and what can run or load something goes with its content. The API cleans
 * what it stores by the same rules (App\Support\RichText). `plain` also drops the look (for text pasted from elsewhere).
 */
export const cleanRichText = (html: string, plain = false): string => {
  const body = new DOMParser().parseFromString(`<body>${html}</body>`, 'text/html').body
  body.querySelectorAll(RICH_REMOVED).forEach((n) => n.remove())
  // deepest first, so a wrapper that goes leaves its cleaned children in its place
  for (const el of [...body.querySelectorAll('*')].reverse()) {
    const tag = el.tagName.toLowerCase()
    if (!RICH_TAGS.has(tag)) { el.replaceWith(...el.childNodes); continue }
    for (const a of [...el.attributes]) {
      const name = a.name.toLowerCase()
      const kept = plain && name !== 'href' ? null : richAttribute(tag, name, a.value.trim())
      if (kept === null) el.removeAttribute(a.name)
      else el.setAttribute(a.name, kept)
    }
  }
  const comments: Node[] = []
  for (let w = document.createTreeWalker(body, NodeFilter.SHOW_COMMENT), n = w.nextNode(); n; n = w.nextNode()) comments.push(n)
  comments.forEach((c) => c.parentNode?.removeChild(c))
  return body.innerHTML
}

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
