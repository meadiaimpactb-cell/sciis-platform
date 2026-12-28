/**
 * «الملف التعريفي» of the site header (SiteHeader.vue): whether the council keeps a PDF for the visitor's language, how
 * large it is, and the address that downloads it. The council uploads one file in Arabic and, if it has one, another in
 * English (admin → content → «الملف التعريفي»; the CMS page `profile-file`). A visitor gets the file of the language
 * they read, else the other one; with no file there is no button.
 *
 * The sizes come with the public settings (usePlatformContact), which every page reads anyway: the header asks the API
 * for nothing of its own, the button is there from the first draw, and an open page follows a new file with the rest of
 * what is saved (plugins/static-refresh.ts). The address is the API's own (GET /public/profile-file): it always answers
 * the file kept at that moment, as a download.
 */
export function useProfileFile() {
  const api = useApi()
  const { locale } = useI18n()
  const { profileSizes } = usePlatformContact()
  const lang = computed(() => (locale.value === 'en' ? 'en' : 'ar'))
  const size = computed(() => profileSizes.value[lang.value] ?? profileSizes.value.ar ?? profileSizes.value.en)
  // a new object only when the size itself changes: an answer that says the same never redraws the header
  const file = computed<{ size: number } | null>(() => (size.value === null ? null : { size: size.value }))
  const href = computed(() => `${api.baseURL}/public/profile-file?lang=${lang.value}`)
  return { file, href }
}
