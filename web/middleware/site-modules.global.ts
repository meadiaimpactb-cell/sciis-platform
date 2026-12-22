import type { PublicSettings } from '~/types/api'
import { siteModuleOf } from '~/utils/siteModules'

/**
 * An area the council closed in admin → settings → «أقسام الموقع» answers «الصفحة غير موجودة» at every address of it
 * (utils/siteModules.ts). The settings are already on the page after the first load (usePlatformContact, key
 * `platform-contact`); on the server, where this runs before the page is built, they are asked for here.
 */
export default defineNuxtRouteMiddleware(async (to) => {
  const area = siteModuleOf(to.path)
  if (!area) return
  let modules = useNuxtData<{ modules?: Record<string, boolean> }>('platform-contact').data.value?.modules
  if (!modules) modules = await useApi().get<{ data: PublicSettings }>('/settings/public').then((r) => r.data?.modules).catch(() => undefined)
  if (modules?.[area] === false) throw createError({ statusCode: 404, statusMessage: 'Not found', fatal: true })
})
