import type { PublicSettings } from '~/types/api'
import { fillSettingTokens, type SettingNumberKey, type SettingNumbers } from '~/utils/settingTokens'
import { SITE_MODULES, siteModuleOf, type SiteModule } from '~/utils/siteModules'

export type SocialNetwork = 'x' | 'linkedin' | 'instagram' | 'youtube'
export const SOCIAL_NETWORKS: SocialNetwork[] = ['x', 'linkedin', 'instagram', 'youtube']

/** The names used until the settings arrive, or if they cannot be read. */
export const PLATFORM_NAME = { ar: 'المجلس السعودي للمستثمرين الاجتماعيين', en: 'Saudi Council for Impact Investors', short: 'SCII' } as const

type SiteSettings = Partial<PublicSettings['platform'] & { ga4: string | null, call_request: boolean, modules: Record<string, boolean>, numbers: SettingNumbers, profile_file: PublicSettings['profile_file'] }>

/**
 * What the council sets in admin → settings and every visitor's page needs: the official contact channels (CMS-05,
 * "one official channel per medium": `platform.official_email`, `platform.official_phone`, `platform.whatsapp`, the
 * per-audience e-mails and `platform.social.*`), the council's name, the areas of the site that are open
 * (`modules.*`), the figures the copy quotes (utils/settingTokens.ts) and how large «الملف التعريفي» is
 * (useProfileFile.ts).
 * Fetched once per request with a shared key so app.vue, the footer and the pages reuse the same SSR payload.
 *
 * What it returns follows the values, not the object a request brought: the browser asks again after the stored page
 * opens, and an answer that says the same must not repaint the page (a part of it still waiting to wake up would be
 * drawn again from scratch). Lists therefore pass through a text key and change only when their content does.
 */
export function usePlatformContact() {
  const api = useApi()
  const nuxtApp = useNuxtApp()
  const { locale } = useI18n()
  const str = (v: unknown) => (typeof v === 'string' ? v.trim() : '')
  const { data } = useAsyncData('platform-contact', () =>
    api.get<{ data: PublicSettings }>('/settings/public').then((r): SiteSettings => ({
      ...(r.data?.platform ?? {}), ga4: r.data?.analytics?.ga4 ?? null, call_request: r.data?.modules?.call_request ?? true,
      modules: r.data?.modules ?? {}, profile_file: r.data?.profile_file ?? null,
      numbers: {
        sla_review: r.data?.sla?.review_days, sla_completion: r.data?.sla?.completion_days, sla_evaluation: r.data?.sla?.evaluation_days, sla_owner_decision: r.data?.sla?.owner_decision_days,
        reply_days: r.data?.requests?.reply_working_days, pitch: r.data?.requests?.pitch_minutes, min_completion: r.data?.membership?.min_completion, max_mb: r.data?.documents?.max_size_mb,
      },
      // the API out of reach: what the page already knows stays (an open page must not fall back to the built-in names)
    })).catch((): SiteSettings => (nuxtApp.payload.data['platform-contact'] as SiteSettings | undefined) ?? {}),
    // Every part of a page that needs the settings shares one request: callers that arrive while it is on its way
    // wait for it, and on the server the answer already fetched for this page is reused.
    { dedupe: 'defer', getCachedData: (key, nuxtApp) => (import.meta.server || nuxtApp.isHydrating ? nuxtApp.payload.data[key] : nuxtApp.static.data[key]) },
  )
  const platform = computed(() => (data.value ?? {}) as SiteSettings)
  const email = computed(() => str(platform.value.official_email))
  const phone = computed(() => str(platform.value.official_phone))
  const whatsapp = computed(() => str(platform.value.whatsapp))
  const emailInvestors = computed(() => str(platform.value.email_investors))
  const emailEntrepreneurs = computed(() => str(platform.value.email_entrepreneurs))
  /** Only https links that are actually set, in a stable order. */
  const socialKey = computed(() => JSON.stringify(SOCIAL_NETWORKS.map((network) => ({ network, url: str(platform.value.social?.[network]) })).filter((s) => /^https:\/\//i.test(s.url))))
  const social = computed<{ network: SocialNetwork, url: string }[]>(() => JSON.parse(socialKey.value))
  /** tel:/wa.me need digits only (keep a leading +). */
  const dial = (v: string) => v.replace(/[^\d+]/g, '')
  /** CMS-04: GA4 measurement id from admin → settings (empty = no analytics). */
  const ga4 = computed(() => str(platform.value.ga4))
  /** «اطلب اتصالًا» is open (admin → content → «التصفية وطلب الاتصال»): its links show only then. */
  const callRequest = computed(() => platform.value.call_request !== false)
  /** The council's name (`platform.name_ar|name_en`): page titles, sharing cards and structured data carry it. */
  const name = computed(() => (locale.value === 'en' ? str(platform.value.name_en) || PLATFORM_NAME.en : str(platform.value.name_ar) || PLATFORM_NAME.ar))
  /** `platform.short_name`: stands for the name where the full one is too long (a long page title). */
  const shortName = computed(() => str(platform.value.short_name) || PLATFORM_NAME.short)
  /** The areas the council closed (utils/siteModules.ts). */
  const closedKey = computed(() => SITE_MODULES.filter((m) => platform.value.modules?.[m] === false).join(','))
  const closedModules = computed<SiteModule[]>(() => (closedKey.value ? closedKey.value.split(',') as SiteModule[] : []))
  /** False only when the address belongs to a closed area. */
  const moduleOpen = (to: string | null | undefined) => { const m = siteModuleOf(to); return !m || !closedModules.value.includes(m) }
  /** The figures the copy quotes (utils/settingTokens.ts). */
  const numbersKey = computed(() => JSON.stringify(platform.value.numbers ?? {}))
  const numbers = computed<SettingNumbers>(() => JSON.parse(numbersKey.value))
  /** «الملف التعريفي»: the size in bytes of the PDF kept per language, null where there is none (useProfileFile.ts). */
  const profileKey = computed(() => JSON.stringify((['ar', 'en'] as const).map((lang) => { const size = platform.value.profile_file?.[lang]; return typeof size === 'number' ? size : null })))
  const profileSizes = computed<{ ar: number | null, en: number | null }>(() => { const [ar, en] = JSON.parse(profileKey.value); return { ar, en } })
  /** Where «انضم إلى المجلس» leads: the membership page, or straight to sign-up while that page is closed. */
  const joinPath = computed(() => (moduleOpen('/membership') ? '/membership' : '/auth/register'))
  /** A figure from the settings as the copy says it: `figure('workdays', 'sla_review')` → «5 أيام عمل». */
  const figure = (form: 'n' | 'days' | 'workdays' | 'minutes', key: SettingNumberKey) => fillSettingTokens(`[[${form}:${key}]]`, numbers.value, locale.value)
  return { callRequest, email, phone, whatsapp, emailInvestors, emailEntrepreneurs, social, dial, ga4, name, shortName, closedModules, moduleOpen, joinPath, figure, profileSizes }
}
