/**
 * Profile editor of the company workspace: the inputs of every section, in the order the public profile reads them.
 * Keys and limits mirror `ListingContent::rules()` on the API (a section is saved as one object, keys relative to it).
 *
 * Labels: `ws.f.<label ?? key>`; a hint under the input when `hint` is set: `ws.h.<label ?? key>`.
 */
import type { ComputedRef, InjectionKey, Ref } from 'vue'
import type { DirectoryOptions, Option, ReviewState } from '~/types/directory'
import type { TaxonomyGroup } from '~/types/enums'

/** Option lists of GET /directory/options the selects draw from. */
export type OptionSource = 'stages' | 'instruments' | 'round_types' | 'entity_types' | 'frequencies' | 'valuation_kinds' | 'vision_tags' | 'categories' | 'member_groups'

export type WsFieldKind =
  | 'bi' // Arabic + optional English (`<key>_ar`, `<key>_en`)
  | 'text' | 'email' | 'tel' | 'url' | 'number' | 'money' | 'percent' | 'date' | 'year'
  | 'select' // one of `options`
  | 'choices' // several of `options`
  | 'term' | 'terms' // taxonomy keys
  | 'bool'
  | 'image'
  | 'tags' // a list of short strings typed comma-separated
  | 'list' // repeatable rows of `fields`

export interface WsField {
  key: string
  kind: WsFieldKind
  label?: string
  /** a label already translated (fact-sheet fields come labelled from the API) */
  text?: string
  hint?: boolean
  long?: boolean
  max?: number
  options?: OptionSource
  group?: TaxonomyGroup
  fields?: WsField[]
  /** a list shown as a table (one row a line) instead of cards */
  table?: boolean
  /** narrow column of the grid */
  half?: boolean
}

const bi = (key: string, extra: Partial<WsField> = {}): WsField => ({ key, kind: 'bi', ...extra })
const asOf: WsField = { key: 'as_of', kind: 'date', hint: true, half: true }
const socials: WsField[] = ['website', 'linkedin', 'x', 'instagram', 'youtube'].map((key) => ({ key, kind: 'url', half: true }))
const indicators: WsField = {
  key: 'indicators', kind: 'list', max: 12, hint: true,
  fields: [
    { key: 'title_ar', kind: 'text', label: 'indicator_title' }, { key: 'title_en', kind: 'text', label: 'title_en' },
    { key: 'unit_ar', kind: 'text', label: 'unit', half: true }, { key: 'frequency', kind: 'select', options: 'frequencies', half: true },
    { key: 'baseline', kind: 'number', half: true }, { key: 'target', kind: 'number', half: true },
    { key: 'current', kind: 'number', half: true }, { key: 'last_reading_on', kind: 'date', half: true },
    { key: 'source_ar', kind: 'text', label: 'source' },
  ],
}
const impact: WsField[] = [
  indicators,
  bi('beneficiaries', { long: true, max: 1000 }),
  { key: 'sdgs', kind: 'terms', group: 'sdgs', max: 17 },
  { key: 'vision_tags', kind: 'choices', options: 'vision_tags', max: 8 },
  asOf,
]
const useOfFunds: WsField = {
  key: 'use_of_funds', kind: 'list', max: 5, table: true, hint: true,
  fields: [{ key: 'item_ar', kind: 'text', label: 'item' }, { key: 'item_en', kind: 'text', label: 'item_en' }, { key: 'percent', kind: 'percent' }],
}
const timeline: WsField = { key: 'timeline', kind: 'list', max: 12, table: true, fields: [{ key: 'date', kind: 'date' }, { key: 'title_ar', kind: 'text', label: 'title' }, { key: 'title_en', kind: 'text', label: 'title_en' }] }
const contact: WsField[] = [
  { key: 'public_email', kind: 'email', half: true, hint: true }, { key: 'phone', kind: 'tel', half: true },
  bi('address', { max: 300 }), { key: 'lat', kind: 'number', half: true }, { key: 'lng', kind: 'number', half: true },
  { key: 'founder_name', kind: 'text', hint: true }, { key: 'founder_email', kind: 'email', half: true }, { key: 'founder_phone', kind: 'tel', half: true },
]

export const STARTUP_SECTIONS: Record<string, WsField[]> = {
  basics: [
    bi('name', { max: 190 }), bi('tagline', { max: 280, hint: true }),
    { key: 'logo', kind: 'image', half: true }, { key: 'cover', kind: 'image', half: true },
    { key: 'sector', kind: 'term', group: 'sectors', half: true }, { key: 'stage', kind: 'select', options: 'stages', half: true },
    { key: 'region', kind: 'term', group: 'regions', half: true }, { key: 'city', kind: 'text', half: true },
    { key: 'founded_year', kind: 'year', half: true }, { key: 'team_size', kind: 'number', half: true },
    { key: 'impact_areas', kind: 'terms', group: 'causes', max: 6 },
    ...socials,
  ],
  overview: [
    bi('about', { long: true, max: 3000 }), bi('problem', { long: true, max: 2000 }), bi('solution', { long: true, max: 2000 }), bi('business_model', { long: true, max: 2000 }),
    { key: 'milestones', kind: 'list', max: 30, table: true, fields: [{ key: 'date', kind: 'date' }, { key: 'title_ar', kind: 'text', label: 'title' }, { key: 'title_en', kind: 'text', label: 'title_en' }] },
  ],
  ask: [
    { key: 'is_raising', kind: 'bool', hint: true },
    { key: 'round_type', kind: 'select', options: 'round_types', half: true }, { key: 'instrument', kind: 'select', options: 'instruments', half: true },
    { key: 'amount_sought', kind: 'money', half: true }, { key: 'amount_committed', kind: 'money', half: true },
    { key: 'min_ticket', kind: 'money', half: true, hint: true }, { key: 'max_ticket', kind: 'money', half: true },
    { key: 'valuation', kind: 'money', half: true }, { key: 'valuation_kind', kind: 'select', options: 'valuation_kinds', half: true },
    { key: 'closes_on', kind: 'date', half: true },
    useOfFunds,
    { key: 'committed_investors', kind: 'list', max: 30, table: true, hint: true, fields: [{ key: 'name', kind: 'text', label: 'investor_name' }, { key: 'consent', kind: 'bool', label: 'name_consent' }] },
    timeline,
    bi('investor_gets', { long: true, max: 1000 }),
    asOf,
  ],
  funding: [
    {
      key: 'rounds', kind: 'list', max: 30, hint: true,
      fields: [
        { key: 'date', kind: 'date', half: true }, { key: 'round_type', kind: 'select', options: 'round_types', half: true },
        { key: 'amount', kind: 'money', half: true }, { key: 'instrument', kind: 'select', options: 'instruments', half: true },
        { key: 'lead_investor', kind: 'text', half: true }, { key: 'investors', kind: 'tags', half: true, hint: true },
        { key: 'investors_consent', kind: 'bool', label: 'name_consent' }, { key: 'source_url', kind: 'url' },
      ],
    },
    { key: 'grants', kind: 'list', max: 30, fields: [{ key: 'name_ar', kind: 'text', label: 'grant' }, { key: 'name_en', kind: 'text', label: 'title_en' }, { key: 'source', kind: 'text', half: true }, { key: 'amount', kind: 'money', half: true }, { key: 'year', kind: 'year', half: true }] },
    { key: 'cap_table', kind: 'list', max: 15, table: true, hint: true, fields: [{ key: 'holder_ar', kind: 'text', label: 'holder' }, { key: 'holder_en', kind: 'text', label: 'title_en' }, { key: 'percent', kind: 'percent' }] },
    asOf,
  ],
  results: [
    {
      key: 'years', kind: 'list', max: 15, table: true, hint: true,
      fields: [
        { key: 'year', kind: 'year' }, { key: 'revenue', kind: 'money' }, { key: 'gross_margin', kind: 'percent' }, { key: 'customers', kind: 'number' },
        { key: 'beneficiaries', kind: 'number', label: 'beneficiaries_count' }, { key: 'burn', kind: 'money' }, { key: 'runway_months', kind: 'number' }, { key: 'note', kind: 'text' },
      ],
    },
    asOf,
  ],
  impact,
  team: [
    {
      key: 'members', kind: 'list', max: 30,
      fields: [
        { key: 'group', kind: 'select', options: 'member_groups', half: true }, { key: 'name', kind: 'text', label: 'person', half: true },
        { key: 'role_ar', kind: 'text', label: 'role', half: true }, { key: 'linkedin', kind: 'url', half: true },
        { key: 'bio_ar', kind: 'text', label: 'bio' }, { key: 'photo', kind: 'image' },
      ],
    },
    { key: 'headcount', kind: 'list', max: 15, table: true, fields: [{ key: 'year', kind: 'year' }, { key: 'count', kind: 'number', label: 'team_size' }] },
    { key: 'jobs', kind: 'list', max: 20, table: true, fields: [{ key: 'title_ar', kind: 'text', label: 'job' }, { key: 'url', kind: 'url' }] },
    asOf,
  ],
  contact,
}

export const OPPORTUNITY_SECTIONS: Record<string, WsField[]> = {
  basics: [
    bi('name', { max: 190 }), bi('tagline', { max: 280, hint: true }),
    { key: 'logo', kind: 'image', half: true }, { key: 'cover', kind: 'image', half: true },
    { key: 'category', kind: 'select', options: 'categories', half: true }, { key: 'entity_type', kind: 'select', options: 'entity_types', half: true },
    { key: 'sector', kind: 'term', group: 'sectors', half: true }, { key: 'stage', kind: 'select', options: 'stages', half: true },
    { key: 'region', kind: 'term', group: 'regions', half: true }, { key: 'city', kind: 'text', half: true },
    { key: 'impact_areas', kind: 'terms', group: 'causes', max: 6 },
    ...socials,
  ],
  overview: [bi('about', { long: true, max: 3000 }), bi('problem', { long: true, max: 2000 }), bi('solution', { long: true, max: 2000 }), bi('added_value', { max: 220, hint: true })],
  ask: [
    { key: 'instrument', kind: 'select', options: 'instruments', half: true }, { key: 'closes_on', kind: 'date', half: true },
    { key: 'amount_sought', kind: 'money', half: true }, { key: 'amount_committed', kind: 'money', half: true },
    { key: 'min_ticket', kind: 'money', half: true, hint: true }, { key: 'max_ticket', kind: 'money', half: true },
    { key: 'expected_return_min', kind: 'percent', half: true }, { key: 'expected_return_max', kind: 'percent', half: true },
    { key: 'tenor_months', kind: 'number', half: true },
    useOfFunds, timeline,
    bi('investor_gets', { long: true, max: 1000 }),
    asOf,
  ],
  // fact_sheet: built from the category's fields (editor.fact_sheet_fields), see factSheetFields()
  financials: [
    bi('structure', { long: true, max: 2000 }), bi('return_profile', { long: true, max: 2000 }), bi('cash_flow', { long: true, max: 2000 }), bi('exit', { long: true, max: 2000 }),
    { key: 'assumptions', kind: 'list', max: 15, table: true, fields: [{ key: 'label_ar', kind: 'text', label: 'assumption' }, { key: 'label_en', kind: 'text', label: 'title_en' }, { key: 'value', kind: 'text' }] },
    asOf,
  ],
  impact,
  entity: [
    bi('name', { label: 'entity_name', max: 190 }), bi('about', { label: 'entity_about', long: true, max: 2000 }), bi('governance', { long: true, max: 1500 }),
    { key: 'license_no', kind: 'text', half: true }, { key: 'registration', kind: 'text', half: true },
    { key: 'past_projects', kind: 'list', max: 15, table: true, fields: [{ key: 'title_ar', kind: 'text', label: 'title' }, { key: 'title_en', kind: 'text', label: 'title_en' }, { key: 'year', kind: 'year' }] },
    asOf,
  ],
  risks: [
    { key: 'items', kind: 'list', label: 'risks', max: 12, hint: true, fields: [{ key: 'risk_ar', kind: 'text', label: 'risk' }, { key: 'mitigation_ar', kind: 'text', label: 'mitigation' }, { key: 'risk_en', kind: 'text', label: 'risk_en' }, { key: 'mitigation_en', kind: 'text', label: 'mitigation_en' }] },
  ],
  location: [bi('address', { max: 300 }), { key: 'lat', kind: 'number', half: true, hint: true }, { key: 'lng', kind: 'number', half: true }],
  contact,
}

/** Fact sheet inputs of the chosen category; `text` facts are bilingual. */
export function factSheetFields(fields: { key: string, kind: string, label: string }[]): WsField[] {
  const out: WsField[] = fields.map((f) => {
    if (f.kind === 'text') return { key: f.key, kind: 'bi', max: 400, text: f.label } satisfies WsField
    if (f.kind === 'choice') return { key: f.key, kind: 'select', half: true, text: f.label } satisfies WsField
    return { key: f.key, kind: (f.kind === 'percent' ? 'percent' : f.kind === 'money' ? 'money' : 'number') as WsFieldKind, half: true, text: f.label }
  })
  return [...out, asOf]
}

export const sectionFields = (type: 'startup' | 'opportunity', section: string): WsField[] => (type === 'startup' ? STARTUP_SECTIONS : OPPORTUNITY_SECTIONS)[section] ?? []

/** An empty row of a list, so new rows carry every key the server checks. */
export const emptyRow = (f: WsField): Record<string, unknown> => Object.fromEntries((f.fields ?? []).map((s) => [s.key, s.kind === 'bool' ? false : s.kind === 'tags' ? [] : null]))

// ---------------------------------------------------------------- form context (editor → fields)

export interface WsFormCtx {
  get: (path: string) => unknown
  set: (path: string, value: unknown) => void
  error: (path: string) => string | undefined
  options: Ref<DirectoryOptions | null | undefined>
  /** choices of the fact-sheet fields of the chosen category */
  facts: ComputedRef<Record<string, Option[]>>
  filesBase: ComputedRef<string>
  upload: (file: File) => Promise<string | null>
  disabled: ComputedRef<boolean>
}
export const WS_FORM: InjectionKey<WsFormCtx> = Symbol('ws-form')

type Bag = Record<string, unknown>
export const getPath = (obj: unknown, path: string): unknown => path.split('.').reduce<unknown>((o, k) => (o == null ? undefined : (o as Bag)[k]), obj)
export function setPath(obj: Bag, path: string, value: unknown) {
  const keys = path.split('.')
  let o: Bag = obj
  keys.slice(0, -1).forEach((k, i) => {
    if (o[k] == null || typeof o[k] !== 'object') o[k] = /^\d+$/.test(keys[i + 1]!) ? [] : {}
    o = o[k] as Bag
  })
  o[keys[keys.length - 1]!] = value
}

const blank = (v: unknown) => v == null || v === '' || v === false || (Array.isArray(v) && !v.length)
/** What is sent for a section: rows of lists left completely empty are not sent (a row just added is not an error yet). */
export function cleanSection(section: Bag): Bag {
  const out: Bag = {}
  for (const [k, v] of Object.entries(section)) {
    out[k] = Array.isArray(v) && v.length && typeof v[0] === 'object' && v[0] !== null
      ? (v as Bag[]).filter((row) => !Object.values(row).every(blank))
      : v === '' ? null : v
  }
  return out
}

/** What the owner reads: «none» (nothing pending) is shown as published when the page is live. */
export const shownState = (l: { review_state: ReviewState, path: string | null }): ReviewState => (l.review_state === 'none' && l.path ? 'published' : l.review_state)
