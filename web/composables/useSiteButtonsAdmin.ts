import type { ContentItem } from '~/types/api'
import { ALL_SITE_BUTTONS } from '~/utils/siteButtons'

/**
 * Admin side of the site buttons: the list of switched-off keys on the CMS page `site-buttons` (meta.buttons.hidden).
 * Used by «الأزرار» and by «القوائم», which offers to hide the buttons that open the page of a hidden link.
 */
export function useSiteButtonsAdmin() {
  const api = useApi()
  const { t } = useI18n()
  const { $siteButtons } = useNuxtApp()
  const page = ref<ContentItem | null>(null)
  const saved = ref<string[]>([])
  const known = new Set(ALL_SITE_BUTTONS.map((b) => b.key))

  const load = async () => {
    const list = (await api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug: 'site-buttons' })).data
    page.value = list.find((p) => p.slug === 'site-buttons') ?? null
    saved.value = (page.value?.meta?.buttons?.hidden ?? []).filter((k) => known.has(k))
  }
  const save = async (hidden: Iterable<string>) => {
    const off = new Set(hidden)
    const list = ALL_SITE_BUTTONS.map((b) => b.key).filter((k) => off.has(k))
    const meta = { ...(page.value?.meta ?? {}), buttons: { hidden: list } }
    if (page.value) await api.patch(`/admin/content/pages/${page.value.id}`, { meta })
    else await api.post('/admin/content/pages', { slug: 'site-buttons', title_ar: t('admin.content.tabs.buttons'), title_en: 'Site buttons', is_published: true, meta })
    await load()
    $siteButtons.set(saved.value)
  }
  return { saved, load, save }
}
