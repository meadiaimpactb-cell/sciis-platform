/**
 * A company or opportunity profile. The prerendered page carries the public fields; a signed-in member's fields are
 * fetched right after the session is known. A real 404 stays a 404; a failed request surfaces as 503.
 */
import type { ListingKind, ListingProfile } from '~/types/directory'

export async function useListingProfile(kind: ListingKind, slug: string) {
  const api = useApi()
  const { locale } = useI18n()
  const load = () => api.get<{ data: ListingProfile }>(`/directory/${kind}/${encodeURIComponent(slug)}`).then((r) => r.data)
  const res = useAsyncData(`profile-${kind}-${slug}-${locale.value}`, () => load().catch(async (e: { status?: number }) => {
    if (e?.status === 404) return null
    await new Promise((r) => setTimeout(r, 1200))
    return load()
  }), { deep: true })
  useMemberRefresh(res.refresh)
  onMounted(() => { api.post(`/directory/${kind}/${encodeURIComponent(slug)}/view`).catch(() => {}) })
  await res
  // Partners-only and members-only profiles answer 404 to the prerenderer and to a visitor whose session is not read yet.
  return { profile: res.data, refresh: res.refresh, error: res.error, pending: res.pending }
}
