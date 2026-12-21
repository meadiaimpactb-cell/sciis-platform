/**
 * The filters of a directory with their names and choices, split the way the council arranged them in admin → content →
 * «التصفية وطلب الاتصال»: `quick` (ListingFinder, at the top of the page), `bar` (ListingFilterBar), and `applied`, the
 * ones the finder does not show — a hidden filter that arrives in a shared link can still be seen and removed.
 */
import type { FacetOption } from '~/types/directory'
import type { ListingList, ListParam } from '~/composables/useListingList'

export interface ListingFilter { key: string, label: string, kind: 'multi' | 'single' | 'years' | 'toggle', param?: ListParam, options?: { key: string, label: string, count?: number }[] }

export function useListingFilters(l: ListingList) {
  const { t } = useI18n()
  const { moneyText } = useMoney()
  const startups = l.kind === 'startups'
  const f = computed(() => l.facets.value)

  const all = computed<ListingFilter[]>(() => {
    const x = f.value
    if (!x) return []
    const steps = (values: number[], label: (v: number) => string) => values.map((v) => ({ key: String(v), label: label(v) }))
    const upTo = (v: number) => t('directory.filter.upTo', { v: moneyText(v) })
    const multi = (param: ListParam, options: FacetOption[]): ListingFilter => ({ key: param, param, kind: 'multi', label: t(`directory.filter.${param}`), options })
    const single = (param: ListParam, options: ListingFilter['options'], label: string = param): ListingFilter => ({ key: param, param, kind: 'single', label: t(`directory.filter.${label}`), options })
    const toggle = (param: ListParam): ListingFilter => ({ key: param, param, kind: 'toggle', label: t(`directory.filter.${param}`) })
    return [
      ...(startups ? [multi('sector', x.sectors), toggle('raising'), multi('round_type', x.round_types)] : [...(l.fixed.category ? [] : [multi('category', x.categories)]), multi('instrument', x.instruments), multi('entity_type', x.entity_types), multi('status', x.statuses)]),
      multi('region', x.regions), multi('stage', x.stages), multi('impact_area', x.impact_areas),
      single('min_ticket_lte', steps(x.ticket_bounds, upTo)),
      single('amount_lte', steps(startups ? [1e6, 2.5e6, 5e6, 1e7, 2.5e7] : [5e6, 1e7, 2.5e7, 5e7, 1e8, 2.5e8], upTo), startups ? 'amount_sought' : 'amount_lte'),
      ...(startups
        ? [single('score_gte', steps([3, 3.5, 4, 4.5], (v) => t('directory.filter.atLeast', { v: `${v} / 5` }))), { key: 'founded', kind: 'years', label: t('directory.filter.founded') } as ListingFilter]
        : [single('return_gte', steps([4, 6, 8, 10, 12], (v) => t('directory.filter.atLeast', { v: `${v}%` })))]),
      ...(x.can_match ? [toggle('matches')] : []),
    ]
  })
  const find = (key: string) => all.value.find((i) => i.key === key)
  const usable = (i: ListingFilter | undefined): i is ListingFilter => !!i && (i.kind !== 'multi' || (i.options?.length ?? 0) > 0)

  const quick = computed(() => (f.value?.layout?.quick ?? []).map((q) => { const i = find(q.key); return i && q.options.length ? { ...i, options: q.options } : i }).filter(usable))
  const bar = computed(() => (f.value?.layout?.bar ?? all.value.map((i) => i.key)).map(find).filter(usable))
  const applied = computed(() => { const shown = quick.value.map((i) => i.key); return all.value.filter((i) => !shown.includes(i.key)) })
  /** Whether anything at all is listed in this directory (null: not known). */
  const listed = computed(() => (f.value ? f.value.total > 0 : null))

  return { quick, bar, applied, listed }
}
