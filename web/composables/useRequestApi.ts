/**
 * Actions on an investor request, from either side. The server decides what is allowed (`item.can`) and answers with
 * the request as it is now; messages for refusals come localized from the API.
 */
import type { RequestItem, RequestSide } from '~/types/directory'
import { toastApiError } from '~/utils/notify'

export type RequestActionName = 'cancel' | 'accept' | 'decline' | 'propose' | 'confirm' | 'feedback' | 'no-show' | 'follow-up'

export function useRequestApi(side: Exclude<RequestSide, 'council'>) {
  const api = useApi()
  const base = side === 'investor' ? '/investor/directory/requests' : '/me/listing-requests'
  const busy = ref<string | null>(null)
  const load = (id: string) => api.get<{ data: RequestItem }>(`${base}/${id}`).then((r) => r.data)
  const act = async (id: string, action: RequestActionName, body: Record<string, unknown> = {}): Promise<RequestItem | null> => {
    busy.value = action
    try {
      return (await api.post<{ data: RequestItem }>(`${base}/${id}/${action}`, body)).data
    } catch (e) {
      void toastApiError(e)
      return null
    } finally {
      busy.value = null
    }
  }
  return { load, act, busy }
}
