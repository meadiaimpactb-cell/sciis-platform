/** Meeting times are always shown in Riyadh time, whatever the visitor's device is set to. */
const TZ = 'Asia/Riyadh'

export function useMeetingTime() {
  const { date } = useFormat()
  const time = (iso?: string | null) => date(iso, { hour: 'numeric', minute: '2-digit', timeZone: TZ })
  const day = (iso?: string | null) => date(iso, { weekday: 'long', day: 'numeric', month: 'long', timeZone: TZ })
  const shortDay = (iso?: string | null) => date(iso, { weekday: 'short', day: 'numeric', month: 'short', timeZone: TZ })
  const full = (iso?: string | null) => (iso ? `${day(iso)} | ${time(iso)}` : '—')
  /** Value of a `datetime-local` field (Riyadh wall time) → ISO with the Riyadh offset. */
  const fromField = (v: string) => (v ? `${v.length === 16 ? `${v}:00` : v}+03:00` : '')
  return { time, day, shortDay, full, fromField }
}
