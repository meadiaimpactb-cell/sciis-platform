/**
 * Impact directory — shared data access: fixed lists, signed-in viewer detection, save / follow.
 * Directory pages are prerendered with public fields only; `useMemberRefresh` reloads them for a signed-in member.
 */
import type { DirectoryOptions, ListingCard } from '~/types/directory'
import { toastApiError, toastSuccess } from '~/utils/notify'

/** Labels of every fixed list (stages, instruments, topics …), one request per language. */
export function useDirectoryOptions() {
  const api = useApi()
  const { locale } = useI18n()
  return useAsyncData(`directory-options-${locale.value}`, () => api.get<{ data: DirectoryOptions }>('/directory/options').then((r) => r.data).catch(() => null), { dedupe: 'defer' })
}

/**
 * Runs `refresh` once the session is known when the page was rendered without it (static build), and again when the
 * visitor signs in or out: the same address answers with the fields that viewer may see.
 */
export function useMemberRefresh(refresh: () => unknown) {
  const auth = useAuthStore()
  const staticBuild = useRuntimeConfig().public.staticMode === 'true'
  onMounted(() => {
    let seen: string | number | null = staticBuild ? null : (auth.me?.id ?? null)
    watch(() => auth.me?.id ?? null, (id) => {
      if (id === seen) return
      seen = id
      void refresh()
    }, { immediate: true })
  })
}

/**
 * What a component fetched by itself, outside useAsyncData, read again when the page reads its data again: something was
 * saved in the panel while the page is open (plugins/static-refresh.ts).
 */
export function useContentRefresh(again: () => unknown) {
  if (import.meta.server) return
  onScopeDispose(useNuxtApp().hook('app:data:refresh', async (keys) => { if (!keys) await again() }))
}

/** «حفظ» (opportunities) and «متابعة» (startups). Visitors are sent to sign in and come back to the same page. */
export function useBookmark() {
  const api = useApi()
  const auth = useAuthStore()
  const { t } = useI18n()
  const localePath = useLocalePath()
  const route = useRoute()
  const { track } = useTrack()
  const busy = ref<string | null>(null)

  const toggle = async (card: Pick<ListingCard, 'id' | 'saved' | 'followed' | 'type'>, kind: 'save' | 'follow') => {
    if (!auth.isAuthenticated) {
      await navigateTo({ path: localePath('/auth/login'), query: { redirect: route.fullPath } })
      return
    }
    const field = kind === 'save' ? 'saved' : 'followed'
    const on = !card[field]
    busy.value = `${card.id}:${kind}`
    card[field] = on
    try {
      if (on) await api.put(`/directory/listings/${card.id}/bookmark`, { kind })
      else await api.request(`/directory/listings/${card.id}/bookmark`, { method: 'DELETE', query: { kind } })
      track('save_toggled', { kind, on, type: card.type })
      void toastSuccess(t(`directory.bookmark.${kind}${on ? 'On' : 'Off'}`))
    } catch (e) {
      card[field] = !on
      void toastApiError(e)
    } finally {
      busy.value = null
    }
  }
  return { toggle, busy }
}
