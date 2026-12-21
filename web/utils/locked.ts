import type { Gated, Locked, LockReason } from '~/types/directory'

/** A directory value the API withheld from this viewer: `{ locked: true, reason }`. */
export const isLocked = (v: unknown): v is Locked => !!v && typeof v === 'object' && (v as Locked).locked === true
/** The value when the viewer may see it, else null. */
export const openValue = <T>(v: Gated<T> | undefined): T | null => (v === undefined || isLocked(v) ? null : (v as T))
/** The first lock among the values (to label one locked block for a group of fields). */
export const lockOf = (...values: unknown[]): LockReason | null => (values.find(isLocked) as Locked | undefined)?.reason ?? null

/** City of a listing, or its region when the city was only typed in Arabic and the page is in another language. */
export const placeOf = (l: { city?: string | null, region?: { label: string } | null }): string | null => {
  const region = l.region?.label ?? null
  return l.city && !(/[\u0600-\u06ff]/.test(l.city) && region && !/[\u0600-\u06ff]/.test(region)) ? l.city : region
}
