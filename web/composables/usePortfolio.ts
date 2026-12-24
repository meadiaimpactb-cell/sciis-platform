import type { PortfolioMeta, PortfolioProject } from '~/types/api'

/**
 * «مشاريعنا» — the projects of the group's companies in the council's order (GET /public/portfolio, managed in admin →
 * content → «مشاريعنا»). `usePortfolio` is the whole list for the page; `useHomePortfolio` keeps only what the home page
 * section shows (the first `home_limit` chosen projects, none while the section is switched off), so the home page does
 * not carry the rest. Both always resolve, so prerendered pages stay stable when the API is away.
 */
interface Answer { data: PortfolioProject[]; meta: PortfolioMeta }
const EMPTY: Answer = { data: [], meta: { home_limit: 6, home_open: false } }
const ask = () => {
  const api = useApi()
  return () => api.get<Answer>('/public/portfolio').then((r): Answer => (Array.isArray(r?.data) ? { data: r.data, meta: { ...EMPTY.meta, ...r.meta } } : EMPTY)).catch((): Answer => EMPTY)
}

export function usePortfolio() {
  const { locale } = useI18n()
  const fetch = ask()
  return useAsyncData(`portfolio-${locale.value}`, () => fetch().then((r) => r.data), { default: (): PortfolioProject[] => [] })
}

export function useHomePortfolio() {
  const { locale } = useI18n()
  const fetch = ask()
  return useAsyncData(`home-portfolio-${locale.value}`, () => fetch().then(({ data, meta }) => {
    const chosen = meta.home_open ? data.filter((p) => p.is_featured).slice(0, meta.home_limit) : []
    return { items: chosen, total: chosen.length ? data.length : 0 }
  }), { default: () => ({ items: [] as PortfolioProject[], total: 0 }) })
}
