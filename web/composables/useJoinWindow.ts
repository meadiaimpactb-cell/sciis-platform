import type { PublicPage } from '~/types/api'

/**
 * What the council saved about the look of the join window (the CMS page `join-window`; JoinChooserModal.vue makes it
 * out, utils/joinWindow.ts). The public layout reads it with the page, so the window opens in its own colours at once;
 * an open page reads it again when something is saved (plugins/static-refresh.ts).
 */
export function useJoinWindow() {
  const api = useApi()
  const nuxtApp = useNuxtApp()
  const { data } = useAsyncData('join-window', () => api.get<{ data: PublicPage }>('/public/pages/join-window')
    .then((r) => r.data?.meta?.window ?? {})
    // not saved yet: the site's own look; the API out of reach: keep the one that is known
    .catch((e: { status?: number, statusCode?: number }) => ((e?.status ?? e?.statusCode) === 404 ? {} : nuxtApp.payload.data['join-window'] ?? {})))
  return data
}
