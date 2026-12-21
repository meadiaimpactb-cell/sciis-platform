/**
 * Arabic counting: "none | one | two | 3–10 | 11+" (the library only knows three forms and would say «يومان» for 5).
 * Shorter lists keep the library's own behaviour.
 */
function arabicPlural(choice: number, forms: number): number {
  const n = Math.abs(choice)
  if (forms === 2) return n === 1 ? 0 : 1
  if (forms < 5) return n ? Math.min(n, forms - 1) : 0
  if (n <= 2) return n
  const rest = n % 100
  return rest >= 3 && rest <= 10 ? 3 : 4
}

export default defineI18nConfig(() => ({
  legacy: false,
  fallbackLocale: 'ar',
  missingWarn: false,
  fallbackWarn: false,
  warnHtmlMessage: false,
  pluralRules: { ar: arabicPlural },
  numberFormats: {
    // Latin digits in Arabic too (platform rule: no Arabic-Indic numerals anywhere).
    ar: {
      decimal: { style: 'decimal', maximumFractionDigits: 2, numberingSystem: 'latn' },
      percent: { style: 'percent', maximumFractionDigits: 0, numberingSystem: 'latn' },
    },
    en: {
      decimal: { style: 'decimal', maximumFractionDigits: 2 },
      percent: { style: 'percent', maximumFractionDigits: 0 },
    },
  },
}))
