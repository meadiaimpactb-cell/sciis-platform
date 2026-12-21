/**
 * Company workspace (/app/startup/*, /app/owner/*): the profiles of the signed-in account and the one being worked on
 * (`?l=<id>` when the account has more than one). Loaded once per session; `load(true)` after creating a profile.
 */
import type { WsListing } from '~/types/directory'

export interface WsApplication { id: string, name: string, reference_no: string | null, status: string, status_label: string }

export function useCompany() {
  const api = useApi()
  const route = useRoute()
  const state = useState<{ listings: WsListing[], applications: WsApplication[], loaded: boolean, failed: boolean }>('ws-listings', () => ({ listings: [], applications: [], loaded: false, failed: false }))
  const loading = useState('ws-listings-loading', () => false)
  const load = async (force = false) => {
    if ((state.value.loaded && !force) || loading.value) return
    loading.value = true
    try {
      const r = await api.get<{ data: { listings: WsListing[], applications: WsApplication[] } }>('/me/listings')
      state.value = { ...r.data, loaded: true, failed: false }
    } catch {
      state.value = { ...state.value, failed: true }
    } finally {
      loading.value = false
    }
  }
  const current = computed<WsListing | null>(() => {
    const id = typeof route.query.l === 'string' ? route.query.l : null
    return state.value.listings.find((l) => l.id === id) ?? state.value.listings[0] ?? null
  })
  /** API path of the current profile: `/me/listings/<id><sub>`. */
  const path = (sub = '') => (current.value ? `/me/listings/${current.value.id}${sub}` : '')
  /** Replaces the cached line of a profile after an action returned it. */
  const patch = (row: Partial<WsListing> & { id: string }) => {
    const i = state.value.listings.findIndex((l) => l.id === row.id)
    if (i >= 0) state.value.listings[i] = { ...state.value.listings[i], ...row }
  }
  return { state, loading, load, current, path, patch }
}
