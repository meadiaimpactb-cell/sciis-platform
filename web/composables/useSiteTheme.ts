/**
 * Theme for the public site and the portals. Without a choice each page keeps its own mode — night on the introduction
 * pages, light elsewhere (utils/pageMode.ts). A choice (light, dark, or following the device) applies to every page: it
 * lives on <html data-theme> and in localStorage ('scii-theme'); nuxt.config applies it before the first paint. Deliberately not managed by useHead, which would put the server default back on hydration.
 * Signed-in users keep the choice on their account too (PATCH /me/preferences), so it follows them across devices.
 */
import type { DisplayPreferences, ThemePref } from '~/types/platform'

type SiteTheme = 'dark' | 'light'
const STORAGE_KEY = 'scii-theme'

const resolve = (p: ThemePref): SiteTheme => (p === 'system' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : p)

export function useSiteTheme() {
  const theme = useState<SiteTheme>('site-theme', () => 'light')
  const pref = useState<ThemePref>('site-theme-pref', () => 'light')
  const auth = useAuthStore()
  const api = useApi()

  const sync = () => {
    const el = document.documentElement
    const chosen = el.getAttribute('data-theme')
    theme.value = chosen ? (chosen === 'dark' ? 'dark' : 'light') : el.getAttribute('data-mode') === 'night' ? 'dark' : 'light'
    try {
      const saved = localStorage.getItem(STORAGE_KEY)
      if (saved === 'system' || saved === 'light' || saved === 'dark') pref.value = saved
    } catch {
      /* storage blocked */
    }
  }

  /** Applies a choice to this page and browser only. */
  const apply = (p: ThemePref) => {
    pref.value = p
    theme.value = resolve(p)
    document.documentElement.setAttribute('data-theme', theme.value)
    try {
      localStorage.setItem(STORAGE_KEY, p)
    } catch {
      /* storage blocked: the choice lasts for this page view */
    }
  }

  /** The visitor's choice — also saved on the account when signed in. */
  const set = async (p: ThemePref) => {
    apply(p)
    const me = auth.me
    if (!me || me.preferences?.theme === p) return
    me.preferences = { calendar: me.preferences?.calendar ?? 'gregorian', theme: p }
    try {
      const r = await api.patch<{ data: { preferences: DisplayPreferences } }>('/me/preferences', { theme: p })
      if (auth.me) auth.me.preferences = r.data.preferences
    } catch {
      /* kept for this browser; the account keeps its previous value */
    }
  }

  const toggle = () => set(theme.value === 'dark' ? 'light' : 'dark')

  return { theme, pref, sync, apply, set, toggle }
}
