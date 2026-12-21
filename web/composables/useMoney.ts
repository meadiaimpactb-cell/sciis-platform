/**
 * Amounts in Saudi riyals, shortened the same way everywhere: «1.2 مليون» with the riyal symbol in Arabic (<Money>),
 * `SAR 1.2M` in English. `moneyText` gives the plain-text form for sentences, labels and charts.
 */
const STEPS = [[1e9, 'b'], [1e6, 'm'], [1e3, 'k']] as const

export function useMoney() {
  const { number } = useFormat()
  const { t, locale } = useI18n()

  const parts = (v: number | null | undefined, compact = true): { value: string, unit: string } => {
    if (v == null || Number.isNaN(v)) return { value: '—', unit: '' }
    const abs = Math.abs(v)
    // below 10,000 the exact figure is as short as the rounded one
    const step = compact && abs >= 10_000 ? STEPS.find(([n]) => abs >= n) : undefined
    if (!step) return { value: number(v, { maximumFractionDigits: 0 }), unit: '' }
    const n = v / step[0]
    return { value: number(n, { maximumFractionDigits: Math.abs(n) >= 100 ? 0 : Math.abs(n) >= 10 ? 1 : 2 }), unit: t(`directory.money.${step[1]}`) }
  }
  const amount = (v: number | null | undefined, compact = true) => {
    const p = parts(v, compact)
    return locale.value === 'ar' ? [p.value, p.unit].filter(Boolean).join(' ') : `${p.value}${p.unit}`
  }
  const moneyText = (v: number | null | undefined, compact = true) => (v == null ? '—' : locale.value === 'ar' ? `${amount(v, compact)} ${t('common.sar')}` : `SAR ${amount(v, compact)}`)
  /** A ticket band shown to visitors instead of the exact minimum. */
  const bandText = (b: { min: number, max: number | null } | null | undefined) => {
    if (!b) return '—'
    if (b.max == null) return t('directory.money.over', { a: moneyText(b.min) })
    if (!b.min) return t('directory.money.upTo', { a: moneyText(b.max) })
    return t('directory.money.between', { a: locale.value === 'ar' ? amount(b.min) : moneyText(b.min), b: locale.value === 'ar' ? moneyText(b.max) : amount(b.max) })
  }
  const rangePercent = (r: { min: number | null, max: number | null } | null | undefined) => {
    if (!r || (r.min == null && r.max == null)) return '—'
    const one = (v: number) => number(v, { maximumFractionDigits: 1 })
    if (r.min != null && r.max != null && r.min !== r.max) return `${one(r.min)}–${one(r.max)}%`
    return `${one((r.max ?? r.min) as number)}%`
  }
  return { parts, amount, moneyText, bandText, rangePercent }
}
