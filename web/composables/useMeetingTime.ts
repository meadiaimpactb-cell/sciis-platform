/** Meeting times are always shown in Riyadh time, whatever the visitor's device is set to (utils/platformTime). */
const TZ = PLATFORM_TZ

export function useMeetingTime() {
  const { date } = useFormat()
  const time = (iso?: string | null) => date(iso, { hour: 'numeric', minute: '2-digit', timeZone: TZ })
  const day = (iso?: string | null) => date(iso, { weekday: 'long', day: 'numeric', month: 'long', timeZone: TZ })
  const shortDay = (iso?: string | null) => date(iso, { weekday: 'short', day: 'numeric', month: 'short', timeZone: TZ })
  const full = (iso?: string | null) => (iso ? `${day(iso)} | ${time(iso)}` : '—')
  /** Value of a `datetime-local` field (Riyadh wall time) → ISO with the Riyadh offset. */
  const fromField = (v: string) => fieldToMoment(v)
  return { time, day, shortDay, full, fromField }
}
