/**
 * How many requests for a meeting about a project nobody answered yet: the badge beside «طلبات اللقاءات التعريفية» in the
 * side menu (shared state). Read by the staff who can open that screen only. Call it during setup (it captures the
 * API client); `refresh()` can then run from any handler.
 */
export const useProjectMeetingsNew = () => {
  const count = useState<number>('sciis-project-meetings-new', () => 0)
  const api = useApi()
  const auth = useAuthStore()
  const enabled = computed(() => !!auth.me && auth.isStaff && auth.canAny('settings.manage', 'calls.manage'))

  const refresh = async () => {
    if (!import.meta.client || !enabled.value) return
    try {
      const r = await api.get<{ data: { new: number } }>('/admin/project-meetings/count')
      count.value = Number(r.data?.new) || 0
    } catch {
      /* the badge is a hint only: keep the last value */
    }
  }

  return { count, enabled, refresh }
}
