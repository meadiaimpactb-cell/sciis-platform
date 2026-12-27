/**
 * Impact directory: startups, impact opportunities and the requests investors send them (API routes/directory.php).
 * A value the viewer may not see arrives as `{ locked: true, reason }` — check it with `isLocked()` / `openValue()`
 * (utils/locked.ts).
 */
export type LockReason = 'members' | 'pending' | 'partners' | 'request'
export interface Locked { locked: true, reason: LockReason }
export type Gated<T> = T | Locked

export interface Option { key: string, label: string }
export interface FacetOption extends Option { count: number }
export type ListingKind = 'startups' | 'opportunities'
export type ViewerTier = 'visitor' | 'registered' | 'affiliate' | 'partner' | 'staff'

export interface Evaluation { overall: number, readiness: number | null, feasibility: number | null, impact: number | null, date: string | null }
export interface DirIndicator {
  title: string | null
  unit: string | null
  baseline: number | null
  target: number | null
  current: number | null
  source: string | null
  frequency: Option | null
  last_reading_on: string | null
  verified?: boolean
}
/** Source of a group of numbers: verified by the council or declared by the entity, and the date it refers to. */
export interface SourceMeta { verified: boolean, verified_on: string | null, as_of: string | null }
export interface RoundInfo { type: Option | null, amount: number | null, date: string }
export interface MoneyRange { min: number | null, max: number | null }
export type DealStatus = 'coming_soon' | 'open' | 'closing_soon' | 'negotiating' | 'paused' | 'funded' | 'closed' | 'cancelled'

export interface ListingCard {
  id: string
  type: 'startup' | 'opportunity'
  slug: string | null
  path: string | null
  name: Gated<string>
  tagline: string | null
  logo_url: string | null
  cover_url: string | null
  category: { key: string, slug: string, label: string } | null
  sector: Option | null
  region: Option | null
  city: string | null
  stage: Option | null
  evaluation: Evaluation | null
  impact: DirIndicator | null
  is_raising: boolean
  saved: boolean
  followed: boolean
  published_at: string | null
  updated_at: string | null
  early_access: boolean
  partners_only: boolean
  ask_verified: boolean
  min_ticket: Gated<number | null>
  amount_sought: Gated<number | null>
  closes_on: Gated<string | null>
  // startups
  founded_year?: number | null
  team_size?: number | null
  round_type?: Gated<Option | null>
  total_raised?: Gated<number | null>
  last_round?: Gated<RoundInfo | null>
  // opportunities
  status?: { key: DealStatus, label: string }
  /** The day an opportunity announced as «قريبًا» opens. */
  opens_on?: string | null
  entity_type?: Option | null
  entity_name?: Gated<string | null>
  ticket_band?: { min: number, max: number | null } | null
  amount_committed?: Gated<number | null>
  expected_return?: Gated<MoneyRange | null>
  instrument?: Gated<Option | null>
  added_value?: Gated<string | null>
  // matches and saved lists
  match_score?: number
  match_reasons?: Option[]
  changes?: { label: string, at: string | null }[]
}
export interface ListMeta { current_page: number, last_page: number, per_page: number, total: number, viewer: ViewerTier }

export interface Facets {
  total: number
  sectors: FacetOption[]
  regions: FacetOption[]
  stages: FacetOption[]
  categories: FacetOption[]
  entity_types: FacetOption[]
  impact_areas: FacetOption[]
  statuses: FacetOption[]
  instruments: FacetOption[]
  round_types: FacetOption[]
  founded: { min: number | null, max: number | null }
  ticket_bounds: number[]
  money_filters: boolean
  can_match: boolean
  /** the council's arrangement: criteria of the quick search with their choices, and the filters of the bar */
  layout?: { quick: { key: string, options: FacetOption[] }[], bar: string[] }
}

export interface CategorySummary { key: string, slug: string, label: string, open_count: number, lowest_ticket: number | null, total_sought: number }
export interface OpportunitySummary {
  open_count: number
  total_sought: number
  entities_count: number
  categories: CategorySummary[]
  new_this_month?: ListingCard[]
  viewer?: ViewerTier
  subscribed?: string[]
}
export interface StartupSummary { listed_count: number, raising_count: number, total_raised: number, recently_funded?: ListingCard[], new_listings?: ListingCard[], viewer?: ViewerTier }
export interface DirectoryHome { opportunities: ListingCard[], startups: ListingCard[], summary: OpportunitySummary, startup_summary: StartupSummary, viewer: ViewerTier }

export interface FactField { key: string, label: string, kind: string, choices?: Option[] }
export interface DirectoryOptions {
  categories: { key: string, slug: string, label: string, fact_sheet: FactField[] }[]
  focus_areas: Option[]
  stages: Option[]
  instruments: Option[]
  round_types: Option[]
  entity_types: Option[]
  investor_kinds: Option[]
  tiers: Option[]
  frequencies: Option[]
  update_types: Option[]
  document_types: Option[]
  feedback_outcomes: Option[]
  topics: Option[]
  formats: Option[]
  vision_tags: Option[]
  valuation_kinds: Option[]
  dismiss_reasons: Option[]
  ticket_bands: number[]
  founding: { seats: number, min: number, taken: number }
  membership: { affiliate_fee: number, partner_minimum: number, founding_free: boolean, benefits_approved: boolean }
}

// ------------------------------------------------------------------ profile
export interface AskTerms {
  round_type: Option | null
  instrument: Option | null
  amount_sought: number | null
  amount_committed: number | null
  committed_percent: number
  min_ticket: number | null
  max_ticket: number | null
  expected_return: MoneyRange | null
  tenor_months: number | null
  closes_on: string | null
  days_left: number | null
  investor_gets: string | null
  timeline: { date: string | null, title: string | null }[]
}
export interface Ask {
  is_raising: boolean
  terms: Gated<AskTerms> | null
  use_of_funds: Gated<{ item: string | null, percent: number }[]>
  valuation: Gated<{ amount: number, kind: string, kind_label: string }> | null
  committed_investors: Gated<{ name: string }[]>
  last_round: Gated<RoundInfo | null> | null
  meta: SourceMeta
}
export interface NewsItem {
  id: string
  type: string
  type_label: string
  title: string
  summary: string | null
  outlet: string | null
  url: string | null
  external: boolean
  published_on: string | null
}
export interface Overview {
  about: Gated<string | null>
  problem: Gated<string | null>
  solution: Gated<string | null>
  business_model: Gated<string | null>
  milestones: Gated<{ date: string | null, title: string | null }[]>
  highlights: {
    total_raised: Gated<number | null>
    last_round: Gated<RoundInfo | null>
    last_revenue: Gated<{ year: number, amount: number } | null>
    customers: Gated<{ year: number, customers: number | null, beneficiaries: number | null } | null>
    team_size: number | null
  } | null
  featured_indicator: DirIndicator | null
  latest_news: NewsItem[]
  meta: { funding: SourceMeta, results: SourceMeta, team: SourceMeta }
}
export type RequestType = 'deck' | 'pitch' | 'interest'
export interface RequestAction {
  type: RequestType
  state: 'available' | 'open' | 'waiting' | 'closed' | 'quota' | 'locked' | 'hidden'
  reason: LockReason | null
  request: { id: string, status: RequestStatus, status_label: string } | null
  quota: { limit: number | null, used: number, remaining: number | null } | null
  available_on: string | null
}
export interface ImpactSection {
  indicators: Gated<DirIndicator[]>
  beneficiaries: Gated<string | null>
  sdgs: Option[]
  vision_tags: string[]
  impact_areas: Option[]
  meta: SourceMeta
}
export interface FactRow { key: string, label: string, kind: string, value: string | number | boolean | null }
export interface FactSheet { labels: string[], rows: Gated<FactRow[]>, meta: SourceMeta }
export interface FinancialData { structure: string | null, return_profile: string | null, cash_flow: string | null, exit: string | null, assumptions: { label: string | null, value: string | null }[] }
export interface Financials { data: Gated<FinancialData>, meta: SourceMeta }
export interface EntityData { name: string | null, about: string | null, license_no: string | null, registration: string | null, governance: string | null, past_projects: { title: string | null, year: number | string | null }[] }
export interface EntityInfo { type: Option | null, data: Gated<EntityData>, meta: SourceMeta }
export interface GeoPoint { text: string | null, lat: number | null, lng: number | null }
export interface ListingProfile extends ListingCard {
  name_ar: string
  name_en: string | null
  links: Partial<Record<'website' | 'linkedin' | 'x' | 'instagram' | 'youtube', string>>
  ask: Ask
  overview: Overview
  stale: boolean
  tabs: { news: number, documents: number, team: number, impact: number }
  contact_revealed: boolean
  viewer: ViewerTier
  actions: { enabled: boolean, is_owner: boolean, items: RequestAction[] }
  similar: ListingCard[]
  match: { score: number, matched: string[], is_match: boolean, reasons: Option[] } | null
  my_requests: RequestItem[]
  consents: { confidentiality: boolean, identity: boolean } | null
  // opportunities
  fact_sheet?: FactSheet
  financials?: Financials
  impact_section?: ImpactSection
  entity?: EntityInfo
  evaluation_section?: { badge: Evaluation | null, summary: Gated<string | null> }
  risks?: Gated<{ risk: string | null, mitigation: string | null }[]>
  location?: Gated<GeoPoint> | null
}

export interface FundingRound { date: string | null, round_type: Option | null, amount: number | null, instrument: Option | null, lead_investor: string | null, investors: string[], undisclosed: boolean, source_url: string | null }
export interface FundingTab {
  totals: Gated<{ total_raised: number | null, rounds_count: number }>
  rounds: Gated<FundingRound[]>
  investors: Gated<string[]>
  grants: Gated<{ name: string | null, source: string | null, amount: number | null, year: number | string | null }[]>
  cap_table: Gated<{ holder: string | null, percent: number }[]> | null
  meta: SourceMeta
}
export interface ResultsTab {
  empty: boolean
  years: number[]
  revenue: Gated<{ year: number, note: string | null, revenue: number | null, growth: number | null }[]>
  customers: Gated<{ year: number, note: string | null, customers: number | null, beneficiaries: number | null }[]>
  margin: Gated<{ year: number, note: string | null, gross_margin: number | null }[]>
  burn: Gated<{ year: number, note: string | null, burn: number | null, runway_months: number | null }[]> | null
  meta: SourceMeta
}
export interface Person { name: string, role: string | null, bio: string | null, photo_url: string | null, linkedin: string | null }
export interface TeamTab {
  founders: Gated<Person[]>
  board: Gated<Person[]>
  advisors: Gated<Person[]>
  headcount: Gated<{ year: number, count: number }[]>
  jobs: Gated<{ title: string | null, url: string | null }[]>
  meta: SourceMeta
}
export interface NewsTab { items: NewsItem[], types: string[], years: number[] }
export interface DocumentRow {
  id: string
  type: string
  type_label: string
  title: string
  version: number
  size_bytes: number | null
  uploaded_on: string | null
  access: 'members' | 'request'
  state: 'open' | 'locked'
  reason: LockReason | null
  share_id: string | null
  expires_at: string | null
}
export interface ContactTab {
  website: Gated<string | null>
  email: Gated<string | null>
  phone: Gated<string | null>
  address: Gated<GeoPoint>
  socials: Gated<Record<string, string>>
  founder: Gated<{ name: string | null, email: string | null, phone: string | null }>
}

// ------------------------------------------------------------------ requests
export type RequestStatus = 'submitted' | 'in_review' | 'awaiting_startup' | 'accepted' | 'scheduled' | 'completed' | 'rejected' | 'declined' | 'expired' | 'cancelled' | 'no_show'
export type RequestSide = 'investor' | 'company' | 'council'
export type StateTone = 'ok' | 'wait' | 'bad' | 'off'
export interface InvestorSummary { tier: Option | null, kind: string | null, focus: string[], sectors: string[], regions: string[], ticket: number | string | { min: number, max: number | null } | null }
export interface Feedback { outcome: Option, next_step: string | null, created_at: string | null, private_note?: string | null, share_outcome?: boolean }
export interface TimelineEvent { event: string, label: string, actor: string | null, note: string | null, at: string | null, start: string | null, consent: { label: string, version: string | null } | null }
export interface DeckShare {
  id: string
  title: string | null
  active: boolean
  expires_at: string
  revoked: boolean
  allow_download: boolean
  first_opened_at: string | null
  last_opened_at?: string | null
  open_count?: number
  pages_viewed?: number
  page_views_total?: number
}
export interface RequestItem {
  id: string
  type: RequestType
  type_label: string
  status: RequestStatus
  status_label: string
  tone: string
  is_open: boolean
  is_priority: boolean
  created_at: string
  updated_at: string
  expires_at: string | null
  responded_at: string | null
  next: Option
  listing: { id: string, type: 'startup' | 'opportunity', name: string, path: string | null, logo_url: string | null, sector: string | null }
  note: string | null
  ticket_amount: number | null
  format: Option | null
  topics: Option[]
  slots: string[]
  proposed_start: string | null
  awaiting_party: RequestSide | null
  meeting: { starts_at: string, ends_at: string | null, url: string | null, location: string | null, pitch_minutes: number } | null
  decline: { reason: string | null, note: string | null } | null
  investor: { summary: InvestorSummary, identity: { name: string, email: string, phone: string | null, organization: string | null, job_title: string | null, city: string | null, linkedin: string | null } | null } | null
  company_contact: { name: string | null, email: string | null, phone: string | null } | null
  deck: DeckShare | null
  opportunity_file: { path: string } | null
  feedback: { mine: Feedback | null, theirs: Feedback | null }
  connected_at: string | null
  follow_up_of: string | null
  timeline: TimelineEvent[]
  can: Record<'cancel' | 'accept' | 'decline' | 'propose' | 'confirm' | 'feedback' | 'no_show' | 'follow_up' | 'review', boolean>
}
export interface SlotDays { days: { date: string, slots: string[] }[], formats: string[], is_default: boolean, timezone: string, slot_minutes: number, pitch_minutes: number }

// ------------------------------------------------------------------ investor workspace
export interface InvestorHome {
  membership: {
    status: string
    status_label: string
    approved: boolean
    tier: 'partner' | 'affiliate' | null
    tier_label: string | null
    tier_requested: string | null
    tier_requested_label: string | null
    is_founding_partner: boolean
    renews_on: string | null
    submitted_at: string | null
    note: string | null
    expected_by: string | null
  }
  profile: { percent: number, required: number, missing: string[] }
  matches: ListingCard[]
  matches_total: number
  requests: RequestItem[]
  requests_open: number
  next_meeting: RequestItem | null
  saved: number
  following: number
  impact: { projects: number, indicators: number, on_track: number, connections: number } | null
  events: { slug: string, title: string, starts_at: string | null, location: string | null, audience: string }[]
  manager: { name: string, email: string, phone: string | null } | null
}

// ------------------------------------------------------------------ company workspace (/app/startup, /app/owner)
export type ReviewState = 'none' | 'draft' | 'in_review' | 'changes_requested' | 'published'
export type VisibilityLevel = 'public' | 'members' | 'request'
export interface MissingItem { key: string, section: string, label: string }
export interface WsListing {
  id: string
  type: 'startup' | 'opportunity'
  workspace: 'startup' | 'owner'
  category: { key: string, label: string, slug: string } | null
  name: string
  logo_url: string | null
  status: string
  status_label: string
  review_state: ReviewState
  review_note: string | null
  submitted_at: string | null
  published_at: string | null
  path: string | null
  deal_status: string
  deal_status_label: string
  opens_on: string | null
  /** «قريبًا» needs less than an open opportunity. */
  announce: { allowed: boolean, missing: MissingItem[] }
  /** Its opening day has come, and the file is not complete or approved yet. */
  opening_late: boolean
  is_raising: boolean
  closes_on: string | null
  is_stale: boolean
  data_updated_at: string | null
  completeness: { percent: number, missing: MissingItem[] }
  application: { id: string, reference_no: string | null, status: string, status_label: string }
  is_eligible: boolean
}
export interface WsSection { key: string, label: string, changed: boolean, missing: number, verifiable: boolean, verified_on: string | null }
export interface WsVisibility { key: string, section: string, label: string, level: VisibilityLevel, limit: VisibilityLevel, options: VisibilityLevel[] }
export interface WsEditor extends WsListing {
  document: Record<string, Record<string, unknown>>
  files_base: string
  sections: WsSection[]
  visibility: WsVisibility[]
  fact_sheet_fields: FactField[]
  can: { edit: boolean, submit: boolean, close_round: boolean, confirm_data: boolean }
}
export interface WsTask { key: string, label: string, to: string, count: number | null }
export interface ResponseSpeed { median_hours: number | null, answered_rate: number | null, waiting: number }
export interface WsDashboard {
  listing: WsListing
  application: { checklist: { percent?: number, missing?: unknown[] } & Record<string, unknown>, is_editable: boolean }
  requests: { waiting: number, items: RequestItem[] }
  next_meeting: RequestItem | null
  views: { this_month: number, last_month: number }
  response: ResponseSpeed
  tasks: WsTask[]
}
export interface WsDocument {
  id: string
  type: string
  type_label: string
  title: string | null
  version: number | null
  mime: string | null
  size_bytes: number | null
  uploaded_at: string | null
  scan: string | null
  ready: boolean
  is_current: boolean
  access: 'members' | 'request'
  allow_download: boolean
  access_days: number | null
}
export interface WsShare extends DeckShare { investor: string | null, request_id: string | null, shared_at: string | null }
export interface WsUpdate {
  id: number | string
  type: string
  type_label?: string
  title_ar: string
  title_en: string | null
  body_ar: string | null
  body_en: string | null
  outlet?: string | null
  url?: string | null
  published_on?: string | null
  status: 'pending' | 'published' | 'rejected'
  status_label: string
  review_note: string | null
  for_media_centre: boolean
  in_media_centre: boolean
  created_at: string | null
}
export interface WsAvailability {
  days: { weekday: number, from: string, to: string }[]
  formats: string[]
  address: string | null
  meeting_url: string | null
  is_default: boolean
  timezone: string
  slot_minutes: number
  next_slots: { date: string, slots: string[] }[]
}
export interface WsInsights {
  days: number
  totals: { views: number, saves: number, follows: number, requests: number }
  series: { date: string, views: number, requests: number }[]
  by_type: { key: string, label: string, count: number }[]
  by_tier: { key: string, label: string, count: number | null }[]
  by_focus: { key: string, label: string, count: number | null }[]
  min_group: number
}

// ---------------------------------------------------------------- council (/app/admin/listings, /app/admin/listing-requests)

export interface AdminListing extends WsListing { owner: string | null, sector: string | null, audience: ListingAudience, score: number | null, deal_choice: string | null }
export type ListingAudience = 'all_members' | 'partners_only'
export interface AdminListingCounts { in_review: number, published: number, updates: number, stale: number }
export interface ListingControls {
  audience: ListingAudience
  deal_status: string
  opens_on: string | null
  verified: string[]
  listed: boolean
  early_access_until: string | null
  evaluation_summary_ar: string | null
  evaluation_summary_en: string | null
}
export interface AdminListingDetail extends WsEditor {
  published_document: Record<string, Record<string, unknown>> | null
  owner: { id: number, name: string, email: string, phone: string | null } | null
  owner_approved_at: string | null
  controls: ListingControls
  evaluation: { score: number | null, readiness: number | null, feasibility: number | null, impact: number | null, on: string | null }
  documents: WsDocument[]
  updates: WsUpdate[]
  requests_total: number
  requests_open: number
}
export interface AdminUpdate extends WsUpdate { listing: { id: string, name: string } }
export interface Introduction {
  id: string
  requester: { name: string, email: string, phone: string | null } | null
  target: { name: string, email: string, phone: string | null } | null
  note: string | null
  status: string
  status_label: string
  council_note: string | null
  created_at: string | null
}
