// Figures from admin → settings inside the site's copy: a text writes `[[workdays:sla_review]]` and every translation
// passes through here on its way to the page, where the token becomes «5 أيام عمل» (utils/settingTokens.ts). The
// figures arrive with the public settings (usePlatformContact, key `platform-contact`); reading them here makes each
// text follow a change without a reload. The texts follow the figures themselves, not the object a request brought:
// an answer that says the same repaints nothing.
import { fillSettingTokens, type SettingNumbers } from '~/utils/settingTokens'

export default defineNuxtPlugin({
  name: 'setting-tokens',
  dependsOn: ['i18n:plugin'],
  setup() {
    const i18n = useNuxtApp().$i18n
    const { data } = useNuxtData<{ numbers?: SettingNumbers }>('platform-contact')
    const key = computed(() => JSON.stringify(data.value?.numbers ?? {}))
    const numbers = computed<SettingNumbers>(() => JSON.parse(key.value))
    const fill = <T>(text: T): T => (typeof text === 'string' && text.includes('[[') ? fillSettingTokens(text, numbers.value, i18n.locale.value) as T : text)
    i18n.setPostTranslationHandler(fill as Parameters<typeof i18n.setPostTranslationHandler>[0])
    // page copy kept in the CMS does not pass through the translations: usePageContent fills it in
    return { provide: { figures: fill } }
  },
})
