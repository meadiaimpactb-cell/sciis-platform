/**
 * Every date and time on the platform is Riyadh time: what the API keeps, what the e-mails say, and what every page
 * shows, whatever the visitor's device is set to. One rule also keeps the pre-built pages and the browser in
 * agreement (a time formatted in the device's own zone differs from the one the server wrote).
 */
export const PLATFORM_TZ = 'Asia/Riyadh'
/** Riyadh keeps the same offset all year. */
const OFFSET = '+03:00'
const OFFSET_MS = 3 * 3600_000

/** Value of a `datetime-local` or `date` field (Riyadh wall time) → the moment, as ISO with the Riyadh offset. */
export const fieldToMoment = (v?: string | null): string => {
  const s = (v ?? '').trim()
  if (!s) return ''
  if (s.length === 10) return `${s}T00:00:00${OFFSET}`
  return `${s.length === 16 ? `${s}:00` : s}${OFFSET}`
}

/** A moment → the value of a `datetime-local` field, as Riyadh wall time. */
export const momentToField = (iso?: string | null): string => {
  if (!iso) return ''
  const d = new Date(iso)
  return Number.isNaN(d.getTime()) ? '' : new Date(d.getTime() + OFFSET_MS).toISOString().slice(0, 16)
}

/** Riyadh's today as YYYY-MM-DD (the value of a `date` field). */
export const platformToday = (): string => new Date(Date.now() + OFFSET_MS).toISOString().slice(0, 10)
