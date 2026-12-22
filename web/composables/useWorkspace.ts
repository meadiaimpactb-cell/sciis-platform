/**
 * Portal places of the signed-in account: the workspace of a startup (/app/startup/*) or an opportunity owner
 * (/app/owner/*), and the four tabs of the phone bar (home, opportunities, startups, requests).
 */
export function useWorkspace() {
  const auth = useAuthStore()
  // A directory the council closed (admin → settings → «أقسام الموقع») leaves the bar.
  const { moduleOpen } = usePlatformContact()
  const base = computed(() => {
    if (auth.isInvestor) return '/app/investor'
    const w = auth.me?.workspace
    return w === 'startup' || w === 'owner' ? `/app/${w}` : null
  })
  const requestsPath = computed(() => (base.value ? `${base.value}/requests` : null))
  const tabs = computed(() => {
    if (!auth.me || auth.isStaff) return []
    return [
      { key: 'home', to: auth.homePath, icon: 'home' },
      { key: 'opportunities', to: '/opportunities', icon: 'layers' },
      { key: 'startups', to: '/startups', icon: 'rocket' },
      ...(requestsPath.value ? [{ key: 'requests', to: requestsPath.value, icon: 'inbox' }] : []),
    ].filter((tab) => moduleOpen(tab.to))
  })
  return { base, requestsPath, tabs }
}
