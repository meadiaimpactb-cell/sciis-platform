/**
 * Admin → settings: how each stored setting is shown to the person who fills it in.
 *
 * The database keeps a technical key (`sla.review_days`) and a raw value. This catalogue gives every key a place on the
 * page (a section and an optional sub-heading) and the control that fits its value. Its name, help line and option
 * labels live in the locale files under `admin.settingText.<key with dots as underscores>` so the council can reword
 * them from «النصوص». The limits mirror `UpdateSettingsRequest` on the API.
 *
 * A key that is not listed here still shows up (section «other»): its stored description becomes the name and the
 * control follows the type of its value.
 */

export type SettingControl = 'toggle' | 'number' | 'choice' | 'text' | 'email' | 'url' | 'phone' | 'days' | 'files' | 'roles' | 'staff' | 'json'
export type SettingUnit = 'days' | 'workdays' | 'hours' | 'minutes' | 'sar' | 'percent' | 'points' | 'mb' | 'perMonth'

export interface SettingSpec {
  kind: SettingControl
  unit?: SettingUnit
  min?: number
  max?: number
  /** choice — the stored values, in display order */
  options?: readonly string[]
  /** text — the value cannot be left empty */
  required?: boolean
  maxLength?: number
  /** text — the value is Latin (a code, an address): typed left to right */
  ltr?: boolean
  pattern?: RegExp
  /** days — limits of each number and how many are allowed */
  each?: { min: number, max: number }
  maxItems?: number
  /** the first row of a sub-group: `admin.settings.heads.<head>` */
  head?: string
  /** a switch or a choice whose change is confirmed first, because visitors or members see it at once */
  confirm?: boolean
}

/** What saving one setting came to; `message` is the reason to show under its field. */
export interface SettingSaveResult { ok: boolean, message?: string }

export interface SettingsSectionDef { id: string, icon: string, keys: readonly string[] }

const days = (min: number, max: number, extra: Partial<SettingSpec> = {}): SettingSpec => ({ kind: 'number', unit: 'days', min, max, ...extra })
const amount = (unit: SettingUnit, min: number, max: number, extra: Partial<SettingSpec> = {}): SettingSpec => ({ kind: 'number', unit, min, max, ...extra })
/** A plain count: its name already says what is counted. */
const count = (min: number, max: number, extra: Partial<SettingSpec> = {}): SettingSpec => ({ kind: 'number', min, max, ...extra })
const toggle = (extra: Partial<SettingSpec> = {}): SettingSpec => ({ kind: 'toggle', ...extra })
const code = (maxLength: number, extra: Partial<SettingSpec> = {}): SettingSpec => ({ kind: 'text', ltr: true, required: true, maxLength, ...extra })

export const SETTING_SPECS: Readonly<Record<string, SettingSpec>> = {
  // ------------------------------------------------------------ the platform's own details
  'platform.name_ar': { kind: 'text', required: true, maxLength: 190, head: 'names' },
  'platform.name_en': { kind: 'text', required: true, maxLength: 190, ltr: true },
  'platform.short_name': code(20),
  'platform.official_email': { kind: 'email', required: true, head: 'reach' },
  'platform.official_phone': { kind: 'phone' },
  'platform.whatsapp': { kind: 'phone' },
  'platform.email_investors': { kind: 'email' },
  'platform.email_entrepreneurs': { kind: 'email' },
  'platform.social.x': { kind: 'url', head: 'social' },
  'platform.social.linkedin': { kind: 'url' },
  'platform.social.instagram': { kind: 'url' },
  'platform.social.youtube': { kind: 'url' },

  // ------------------------------------------------------------ sections of the site
  'modules.opportunities': toggle({ confirm: true }),
  'modules.startups': toggle({ confirm: true }),
  'modules.membership': toggle({ confirm: true }),
  'modules.portfolio': toggle({ confirm: true }),
  'modules.portfolio_home': toggle({ confirm: true }),
  'modules.requests': toggle({ confirm: true }),
  'modules.network': toggle({ confirm: true }),
  'directory.startups_public': toggle({ confirm: true }),
  'public.featured_public': toggle({ confirm: true }),

  // ------------------------------------------------------------ membership
  'membership.founding_free': toggle({ confirm: true, head: 'fees' }),
  'membership.affiliate_fee': amount('sar', 0, 10000000),
  'membership.partner_minimum': amount('sar', 0, 1000000000),
  'membership.fee_sar': amount('sar', 0, 10000000),
  'membership.founding_seats': count(0, 100, { head: 'founding' }),
  'membership.founding_seats_min': count(0, 100),
  'membership.min_completion': amount('percent', 0, 100, { head: 'joining' }),
  'membership.requires_prior_investments': count(0, 100),
  'membership.benefits_approved': toggle({ confirm: true }),
  'network.affiliate_limit': count(0, 1000, { head: 'members' }),
  'investor.profile_reminder_days': days(0, 730),

  // ------------------------------------------------------------ directory of companies and opportunities
  'opportunity.access_policy': { kind: 'choice', options: ['nomination_only', 'browse_all', 'both'], confirm: true },
  'opportunity.funding_display': { kind: 'choice', options: ['band', 'exact', 'hidden'], confirm: true },
  'directory.early_access_days': days(0, 60),
  'directory.closing_soon_days': days(0, 90),
  'directory.stale_after_days': days(0, 730),
  'directory.updates_require_review': toggle(),

  // ------------------------------------------------------------ investor requests
  'requests.pitch_review': { kind: 'choice', options: ['all', 'affiliate', 'none'], head: 'handling' },
  'requests.reply_working_days': amount('workdays', 1, 60),
  'requests.rerequest_days': days(0, 730),
  'requests.affiliate_deck_quota': amount('perMonth', 0, 500, { head: 'quota' }),
  'requests.affiliate_pitch_quota': amount('perMonth', 0, 500),
  'requests.deck_access_days': days(1, 365),
  'requests.pitch_minutes': amount('minutes', 5, 60, { head: 'slots' }),
  'requests.slot_minutes': amount('minutes', 10, 180),
  'requests.slots_days_ahead': days(3, 90),
  'requests.reschedule_hours': amount('hours', 0, 168),
  'requests.consent_version': code(20, { head: 'consent' }),

  // ------------------------------------------------------------ matching and nomination
  'opportunity.max_nominations_per_opportunity': count(1, 50, { head: 'nomination' }),
  'matching.alert_min_score': amount('percent', 1, 100),
  'matching.weight_sector': amount('points', 0, 100, { head: 'weights' }),
  'matching.weight_stage': amount('points', 0, 100),
  'matching.weight_region': amount('points', 0, 100),
  'matching.weight_type': amount('points', 0, 100),
  'matching.weight_range': amount('points', 0, 100),
  'matching.weight_impact': amount('points', 0, 100),
  'matching.engagement_bonus': amount('points', 0, 50, { head: 'history' }),
  'matching.decline_penalty': amount('points', 0, 50),

  // ------------------------------------------------------------ how long each stage may take
  'sla.review_days': days(1, 90, { head: 'stages' }),
  'sla.completion_days': days(1, 180),
  'sla.evaluation_days': days(1, 90),
  'sla.matching_days': days(1, 365),
  'sla.owner_decision_days': days(1, 60),
  'sla.connection_days': days(1, 365),
  'sla.negotiation_days': days(1, 365),
  'sla.completion_reminder_days': { kind: 'days', each: { min: 0, max: 60 }, maxItems: 5, head: 'completion' },
  'sla.completion_auto_close_days': days(0, 365),

  // ------------------------------------------------------------ reviewing and evaluating projects
  'assignment.auto_assign_reviewer': toggle(),
  'assignment.reviewer_strategy': { kind: 'choice', options: ['least_workload', 'round_robin'] },
  'evaluation.score_diff_threshold': amount('points', 1, 4),

  // ------------------------------------------------------------ follow-up and impact
  'follow_up.report_frequency': { kind: 'choice', options: ['monthly', 'quarterly', 'semiannual', 'annual'] },
  'follow_up.report_grace_days': days(0, 90),
  'follow_up.report_reminder_days': { kind: 'days', each: { min: 0, max: 60 }, maxItems: 5 },
  'follow_up.report_overdue_reminder_days': { kind: 'days', each: { min: 1, max: 180 }, maxItems: 5 },
  'follow_up.stalled_after_days': days(1, 365),
  'follow_up.updates_require_review': toggle(),

  // ------------------------------------------------------------ messages and notifications
  'contact.routing.investor': { kind: 'staff', head: 'routing' },
  'contact.routing.entrepreneur': { kind: 'staff' },
  'contact.routing.partnership': { kind: 'staff' },
  'contact.routing.media': { kind: 'staff' },
  'contact.routing.other': { kind: 'staff' },
  'notifications.weekly_digest': toggle({ head: 'sending' }),
  'notifications.sms_sender': code(11, { pattern: /^[A-Za-z0-9 ]{1,11}$/ }),

  // ------------------------------------------------------------ files and reports
  'documents.allowed_mimes': { kind: 'files', head: 'uploads' },
  'documents.max_size_mb': amount('mb', 1, 200),
  'reports.allowed_export_roles': { kind: 'roles', head: 'exports' },
  'reports.max_export_rows': count(100, 50000),

  // ------------------------------------------------------------ privacy and security
  'security.idle_timeout_minutes': amount('minutes', 0, 1440, { head: 'session' }),
  'privacy.retention_days.inactive': days(30, 3650, { head: 'retention' }),
  'privacy.retention_days.rejected': days(30, 3650),
  'privacy.retention_days.withdrawn': days(30, 3650),
  'legal.terms_version': code(20, { head: 'versions' }),
  'legal.privacy_policy_version': code(20),
  'legal.nda_version': code(20),
  'analytics.ga4_measurement_id': { kind: 'text', ltr: true, maxLength: 20, pattern: /^G-[A-Z0-9]{4,16}$/, head: 'stats' },

  // ------------------------------------------------------------ for the technical team
  'directory.visibility_limits': { kind: 'json' },
  'workflow.transition_permissions': { kind: 'json' },
}

/** The order of the page. A section lists its keys in the order they are read. */
export const SETTINGS_SECTIONS: readonly SettingsSectionDef[] = [
  { id: 'platform', icon: 'home', keys: ['platform.name_ar', 'platform.name_en', 'platform.short_name', 'platform.official_email', 'platform.official_phone', 'platform.whatsapp', 'platform.email_investors', 'platform.email_entrepreneurs', 'platform.social.x', 'platform.social.linkedin', 'platform.social.instagram', 'platform.social.youtube'] },
  { id: 'site', icon: 'layers', keys: ['modules.opportunities', 'modules.startups', 'modules.membership', 'modules.portfolio', 'modules.portfolio_home', 'modules.requests', 'modules.network', 'directory.startups_public', 'public.featured_public'] },
  { id: 'membership', icon: 'users', keys: ['membership.founding_free', 'membership.affiliate_fee', 'membership.partner_minimum', 'membership.fee_sar', 'membership.founding_seats', 'membership.founding_seats_min', 'membership.min_completion', 'membership.requires_prior_investments', 'membership.benefits_approved', 'network.affiliate_limit', 'investor.profile_reminder_days'] },
  { id: 'directory', icon: 'folder', keys: ['opportunity.access_policy', 'opportunity.funding_display', 'directory.early_access_days', 'directory.closing_soon_days', 'directory.stale_after_days', 'directory.updates_require_review'] },
  { id: 'requests', icon: 'inbox', keys: ['requests.pitch_review', 'requests.reply_working_days', 'requests.rerequest_days', 'requests.affiliate_deck_quota', 'requests.affiliate_pitch_quota', 'requests.deck_access_days', 'requests.pitch_minutes', 'requests.slot_minutes', 'requests.slots_days_ahead', 'requests.reschedule_hours', 'requests.consent_version'] },
  { id: 'matching', icon: 'target', keys: ['opportunity.max_nominations_per_opportunity', 'matching.alert_min_score', 'matching.weight_sector', 'matching.weight_stage', 'matching.weight_region', 'matching.weight_type', 'matching.weight_range', 'matching.weight_impact', 'matching.engagement_bonus', 'matching.decline_penalty'] },
  { id: 'sla', icon: 'clock', keys: ['sla.review_days', 'sla.completion_days', 'sla.evaluation_days', 'sla.matching_days', 'sla.owner_decision_days', 'sla.connection_days', 'sla.negotiation_days', 'sla.completion_reminder_days', 'sla.completion_auto_close_days'] },
  { id: 'review', icon: 'check', keys: ['assignment.auto_assign_reviewer', 'assignment.reviewer_strategy', 'evaluation.score_diff_threshold'] },
  { id: 'follow_up', icon: 'trend', keys: ['follow_up.report_frequency', 'follow_up.report_grace_days', 'follow_up.report_reminder_days', 'follow_up.report_overdue_reminder_days', 'follow_up.stalled_after_days', 'follow_up.updates_require_review'] },
  { id: 'messages', icon: 'message', keys: ['contact.routing.investor', 'contact.routing.entrepreneur', 'contact.routing.partnership', 'contact.routing.media', 'contact.routing.other', 'notifications.weekly_digest', 'notifications.sms_sender'] },
  { id: 'files', icon: 'file', keys: ['documents.allowed_mimes', 'documents.max_size_mb', 'reports.allowed_export_roles', 'reports.max_export_rows'] },
  { id: 'privacy', icon: 'shield', keys: ['security.idle_timeout_minutes', 'privacy.retention_days.inactive', 'privacy.retention_days.rejected', 'privacy.retention_days.withdrawn', 'legal.terms_version', 'legal.privacy_policy_version', 'legal.nda_version', 'analytics.ga4_measurement_id'] },
  { id: 'advanced', icon: 'settings', keys: ['directory.visibility_limits', 'workflow.transition_permissions'] },
]

/** Stored rows with a screen of their own in the content hub, named by the start of their key: here they would only be raw data. */
export const SETTINGS_ELSEWHERE: readonly string[] = ['media.publishers', 'directory.filters.', 'calls.request_open']

/** Stored rows that nothing in the platform reads; showing them would promise a switch that does nothing. */
export const SETTINGS_UNUSED: readonly string[] = ['features.payments', 'features.english', 'features.browse_all', 'features.watermark', 'features.dark_mode', 'legal.nda_text']

/** The file types the upload fields know, by the name people call them. */
export const SETTING_FILE_TYPES: readonly { id: string, mime: string }[] = [
  { id: 'pdf', mime: 'application/pdf' },
  { id: 'word', mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' },
  { id: 'excel', mime: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' },
  { id: 'powerpoint', mime: 'application/vnd.openxmlformats-officedocument.presentationml.presentation' },
  { id: 'jpeg', mime: 'image/jpeg' },
  { id: 'png', mime: 'image/png' },
]

/** Locale path of a key's texts: dots are not allowed inside a message key. */
export const settingTextKey = (key: string): string => `admin.settingText.${key.replace(/\./g, '_')}`

/** The control of a key the catalogue does not know, from the type of its stored value. */
export const settingSpecOf = (key: string, value: unknown): SettingSpec => {
  const known = SETTING_SPECS[key]
  if (known) return known
  if (typeof value === 'boolean') return { kind: 'toggle' }
  if (typeof value === 'number') return { kind: 'number' }
  if (value !== null && typeof value === 'object') return { kind: 'json' }
  return { kind: 'text' }
}
