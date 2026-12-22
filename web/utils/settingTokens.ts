/**
 * Figures the council sets in admin → settings and the site's copy quotes: «الفرز خلال 5 أيام عمل», «عرض 10 دقائق».
 * A text names such a figure as a token, `[[workdays:sla_review]]`, and the site fills it in from the settings
 * (plugins/setting-tokens.ts), so the number is written in one place only. Arabic changes the noun with the number
 * («10 دقائق», «15 دقيقة»), which is why a token asks for the whole phrase and not the bare number.
 *
 * Forms: `n` the number alone · `days` · `workdays` · `minutes` · `the_minutes` (Arabic «الـ10 دقائق»).
 */
export type SettingNumberKey = 'sla_review' | 'sla_completion' | 'sla_evaluation' | 'sla_owner_decision' | 'reply_days' | 'pitch' | 'min_completion' | 'max_mb'
export type SettingNumbers = Partial<Record<SettingNumberKey, number | null>>

/** What the texts said before the figures followed the settings: used until the settings arrive, or if they cannot. */
export const SETTING_NUMBER_DEFAULTS: Record<SettingNumberKey, number> = {
  sla_review: 5, sla_completion: 14, sla_evaluation: 10, sla_owner_decision: 7, reply_days: 5, pitch: 10, min_completion: 80, max_mb: 25,
}

type Noun = [one: string, two: string, few: string, many: string]
const AR: Record<string, Noun> = {
  days: ['يوم واحد', 'يومين', 'أيام', 'يومًا'],
  workdays: ['يوم عمل واحد', 'يومَي عمل', 'أيام عمل', 'يوم عمل'],
  minutes: ['دقيقة واحدة', 'دقيقتين', 'دقائق', 'دقيقة'],
}
const EN: Record<string, [one: string, other: string]> = { days: ['day', 'days'], workdays: ['working day', 'working days'], minutes: ['minute', 'minutes'] }

function phrase(form: string, n: number, locale: string): string {
  if (form === 'n') return String(n)
  if (locale !== 'ar') {
    const noun = EN[form === 'the_minutes' ? 'minutes' : form]
    return noun ? `${n} ${n === 1 ? noun[0] : noun[1]}` : String(n)
  }
  if (form === 'the_minutes') return n >= 3 && n <= 10 ? `الـ${n} دقائق` : n === 1 ? 'الدقيقة الواحدة' : n === 2 ? 'الدقيقتين' : `الـ${n} دقيقة`
  const noun = AR[form]
  if (!noun) return String(n)
  return n === 1 ? noun[0] : n === 2 ? noun[1] : n <= 10 ? `${n} ${noun[2]}` : `${n} ${noun[3]}`
}

const TOKEN = /\[\[(n|days|workdays|minutes|the_minutes):([a-z_]+)\]\]/g

/** A text with its tokens filled in; an unknown token is left as written so the mistake is seen, not hidden. */
export function fillSettingTokens(text: string, numbers: SettingNumbers | null | undefined, locale: string): string {
  if (!text.includes('[[')) return text
  return text.replace(TOKEN, (all, form: string, key: string) => {
    if (!(key in SETTING_NUMBER_DEFAULTS)) return all
    const raw = Number(numbers?.[key as SettingNumberKey])
    const n = Number.isFinite(raw) && raw > 0 ? Math.round(raw) : SETTING_NUMBER_DEFAULTS[key as SettingNumberKey]
    return phrase(form, n, locale)
  })
}

export const hasSettingToken = (text: string | null | undefined) => !!text && TOKEN.test(text) && ((TOKEN.lastIndex = 0), true)
