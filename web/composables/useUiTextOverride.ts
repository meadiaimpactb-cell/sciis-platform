import type { UiTextEntry } from '~/utils/uiTexts'

/**
 * Overrides of texts that live outside the locale files (the readiness-test question banks, utils/assessments.ts):
 * `override(key)` is the edited text in the current language, or null to keep the built-in one. Reads the same list
 * plugins/ui-texts.ts loads (admin → content → «النصوص»).
 */
export function useUiTextOverride() {
  const { locale } = useI18n()
  const entries = useState<UiTextEntry[] | null>('ui-texts', () => null)
  const byKey = computed(() => new Map((entries.value ?? []).map((e) => [e.key, e])))
  const override = (key: string | undefined) => {
    if (!key) return null
    const e = byKey.value.get(key)
    const v = (locale.value === 'en' ? e?.en : e?.ar)?.trim()
    return v || null
  }
  return { override }
}
