/**
 * Portal notification bell (NTF-01): unread count polled every 60s while the tab is visible, the latest items loaded
 * when the dropdown opens. The list holds what has not been read; opening a notice marks it read, takes it off the list
 * and lowers the count. The read ones stay one press away («السابقة»). Shared state so both bars stay in sync.
 */
export interface PortalNotification {
  id: string
  type?: string
  title?: string
  body?: string
  opportunity_uuid?: string
  /** AGR-03/05 — agreement notices */
  agreement_uuid?: string
  reference_no?: string
  /** the page a notice is about, when the API names it */
  link?: string
  /** the same, as some notices store it */
  url?: string
  read_at: string | null
  created_at: string | null
}

interface NotificationsResponse {
  data: PortalNotification[]
  meta: { unread_count?: number; total?: number }
}

export function useNotifications() {
  const api = useApi()
  const auth = useAuthStore()
  const items = useState<PortalNotification[]>('portal-notifications', () => [])
  const unread = useState<number>('portal-notifications-unread', () => 0)
  const loading = useState<boolean>('portal-notifications-loading', () => false)
  /** the list shows the notices already read */
  const past = useState<boolean>('portal-notifications-past', () => false)

  const refreshCount = async () => {
    if (!auth.isAuthenticated) return
    try {
      const r = await api.get<NotificationsResponse>('/me/notifications', { per_page: 1, unread: 1 })
      unread.value = r.meta?.unread_count ?? r.meta?.total ?? 0
    } catch {
      /* transient — keep the last value */
    }
  }

  const load = async () => {
    loading.value = true
    try {
      const r = await api.get<NotificationsResponse>('/me/notifications', { per_page: past.value ? 20 : 8, unread: past.value ? undefined : 1 })
      items.value = (r.data ?? []).filter((n) => !past.value || n.read_at)
      unread.value = r.meta?.unread_count ?? unread.value
    } catch {
      items.value = []
    } finally {
      loading.value = false
    }
  }

  const markAllRead = async () => {
    await api.post('/me/notifications/read', {})
    items.value = past.value ? items.value : []
    unread.value = 0
  }

  /** One notice was opened: read at once on the screen, then on the server (a failure puts the real count back). */
  const markRead = async (n: PortalNotification) => {
    if (n.read_at) return
    n.read_at = new Date().toISOString()
    unread.value = Math.max(0, unread.value - 1)
    try {
      await api.post('/me/notifications/read', { ids: [n.id] })
    } catch {
      n.read_at = null
    }
    await refreshCount()
  }

  /** Deep link for a notification, depending on the viewer's portal. */
  const linkFor = (n: PortalNotification): string | null => {
    const t = n.type ?? ''
    const own = n.link ?? n.url
    if (own?.startsWith('/app/')) return own
    if (t.startsWith('agreement.') && n.agreement_uuid) return auth.isStaff ? `/app/admin/agreements/${n.agreement_uuid}` : auth.isEntrepreneur ? `/app/entrepreneur/agreements/${n.agreement_uuid}` : `/app/investor/agreements/${n.agreement_uuid}`
    if (n.opportunity_uuid) {
      if (auth.isStaff) return `/app/admin/opportunities/${n.opportunity_uuid}`
      // ENT-04 — completion requests / reminders open the form; anything else (status, evaluation result…) the project journey.
      if (auth.isEntrepreneur) return t.startsWith('opportunity.completion') ? `/app/entrepreneur/opportunities/${n.opportunity_uuid}/edit` : `/app/entrepreneur/opportunities/${n.opportunity_uuid}`
      return `/app/opportunities/${n.opportunity_uuid}`
    }
    if (t.startsWith('membership')) return auth.isStaff ? '/app/admin/memberships' : '/app/investor/profile'
    if (t.startsWith('meeting')) return auth.isStaff ? '/app/admin/meetings' : auth.isEntrepreneur ? '/app/entrepreneur/meetings' : '/app/investor/meetings'
    if (t.startsWith('contact')) return '/app/admin/content?tab=messages'
    if (t.startsWith('info_request')) return auth.isStaff ? '/app/admin/info-requests' : auth.isEntrepreneur ? '/app/entrepreneur/info-requests' : '/app/investor/info-requests'
    return null
  }

  /** Starts polling; call from a component's setup (stops on unmount). */
  const startPolling = () => {
    if (import.meta.server) return
    let timer: ReturnType<typeof setInterval> | null = null
    onMounted(() => {
      refreshCount()
      timer = setInterval(() => {
        if (document.visibilityState === 'visible') refreshCount()
      }, 60_000)
    })
    onBeforeUnmount(() => timer && clearInterval(timer))
  }

  return { items, unread, loading, past, load, markRead, markAllRead, refreshCount, linkFor, startPolling }
}
