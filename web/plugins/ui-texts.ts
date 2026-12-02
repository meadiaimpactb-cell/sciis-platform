// CMS — text overrides (admin → content → «النصوص», utils/uiTexts.ts) merged over the locale messages. The server
// (and the static prerender) fetches them once and hands them to the browser in the payload, so the first render and
// hydration agree. Loading a locale's messages (first visit, route locale detection, language switch) merges the
// original texts again, so the loader is wrapped to re-apply the overrides after every load; `$uiTexts.refresh()`
// re-reads them — the static site calls it when the public content changed.
import type { PublicPage } from '~/types/api'
import { uiTextMessages, type UiTextEntry } from '~/utils/uiTexts'

export default defineNuxtPlugin({
  name: 'ui-texts',
  dependsOn: ['i18n:plugin'],
  async setup(nuxtApp) {
    const api = useApi()
    const i18n = useNuxtApp().$i18n
    const entries = useState<UiTextEntry[] | null>('ui-texts', () => null)
    const fetchEntries = () => api.get<{ data: PublicPage }>('/public/pages/ui-texts')
      .then((r) => (Array.isArray(r.data?.meta?.texts) ? (r.data.meta.texts as UiTextEntry[]) : []))
      .catch(() => [] as UiTextEntry[])

    const apply = (lang: string) => {
      if (lang !== 'ar' && lang !== 'en') return
      const messages = uiTextMessages(entries.value ?? [], lang, (key) => i18n.te(key, lang))
      if (Object.keys(messages).length) i18n.mergeLocaleMessage(lang, messages)
    }

    if (entries.value === null) entries.value = await fetchEntries()
    apply(i18n.locale.value)
    const loadOriginals = i18n.loadLocaleMessages.bind(i18n)
    i18n.loadLocaleMessages = async (locale: Parameters<typeof loadOriginals>[0]) => {
      await loadOriginals(locale)
      apply(locale)
    }
    nuxtApp.hook('i18n:localeSwitched', ({ newLocale }) => apply(newLocale))

    return {
      provide: {
        uiTexts: {
          /** Re-read the overrides; the original texts are loaded again first so a removed override disappears. */
          async refresh() {
            entries.value = await fetchEntries()
            await loadOriginals(i18n.locale.value)
            apply(i18n.locale.value)
          },
        },
      },
    }
  },
})
