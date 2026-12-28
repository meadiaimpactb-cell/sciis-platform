<script setup lang="ts">
/**
 * Admin → content → «الملف التعريفي»: the council's profile, a PDF the site header offers for download (SiteHeader.vue,
 * useProfileFile). One file in Arabic and, if the council has one, another in English: uploaded, replaced, opened or
 * removed here, and what is done reaches visitors at once (API App\Support\ProfileFile). The first line of the screen
 * says whether visitors see the button now, and why not when they do not.
 */
import type { ProfileFileInfo } from '~/types/api'
import { parseApiError } from '~/utils/apiError'
import { contentLink } from '~/utils/adminContent'
import { confirmDialog, toastApiError, toastSuccess } from '~/utils/notify'

type Lang = 'ar' | 'en'
interface State { files: Record<Lang, ProfileFileInfo | null>; max_mb: number }
const BUTTON = 'header.profile'
const LANGS: Lang[] = ['ar', 'en']

const { t } = useI18n()
const api = useApi()
const localePath = useLocalePath()
const { date, fileSize } = useFormat()
const k = (key: string, params: Record<string, unknown> = {}) => t(`admin.content.profile.${key}`, params)

const state = ref<State | null>(null)
const failed = ref(false)
const buttons = useSiteButtonsAdmin()
const load = async () => {
  failed.value = false
  try {
    const [r] = await Promise.all([api.get<{ data: State }>('/admin/content/profile-file'), buttons.load()])
    state.value = r.data
  } catch { failed.value = true }
}
onMounted(load)

const kept = computed(() => LANGS.filter((l) => state.value?.files[l]))
/** A file is named without its ending: the badge beside it says PDF, and «.pdf» after an Arabic name is drawn out of place. */
const shown = (name: string) => name.replace(/\.pdf$/i, '')
const hiddenByCouncil = computed(() => buttons.saved.value.includes(BUTTON))
const showing = ref(false)
const showButton = async () => {
  showing.value = true
  try {
    await buttons.save(buttons.saved.value.filter((key) => key !== BUTTON))
    void toastSuccess(k('state.shown'))
  } catch (e) { void toastApiError(e) } finally { showing.value = false }
}

// ---------------------------------------------------------------- upload / replace
const busy = ref<Lang | null>(null)
const over = ref<Lang | null>(null)
const errors = ref<Record<Lang, string>>({ ar: '', en: '' })
const inputs = ref<Record<Lang, HTMLInputElement | null>>({ ar: null, en: null })
const pick = (lang: Lang) => inputs.value[lang]?.click()
const send = async (lang: Lang, file: File | undefined) => {
  if (!file || busy.value || !state.value) return
  errors.value[lang] = ''
  if (file.type !== 'application/pdf' && !/\.pdf$/i.test(file.name)) { errors.value[lang] = k('pdfOnly', { name: file.name }); return }
  if (file.size > state.value.max_mb * 1024 * 1024) { errors.value[lang] = k('tooBig', { size: fileSize(file.size), max: state.value.max_mb }); return }
  busy.value = lang
  try {
    const fd = new FormData()
    fd.append('lang', lang)
    fd.append('file', file)
    const r = await api.post<{ data: State; message: string }>('/admin/content/profile-file', fd)
    state.value = r.data
    void toastSuccess(r.message)
  } catch (e) {
    const p = parseApiError(e)
    errors.value[lang] = p.errors.file ?? p.errors.lang ?? p.message
  } finally { busy.value = null }
}
const onPick = (lang: Lang, ev: Event) => {
  const box = ev.target as HTMLInputElement
  void send(lang, box.files?.[0])
  box.value = '' // the same file can be chosen again
}
const onDrop = (lang: Lang, ev: DragEvent) => {
  over.value = null
  void send(lang, ev.dataTransfer?.files?.[0])
}

// ---------------------------------------------------------------- remove
const remove = async (lang: Lang) => {
  const file = state.value?.files[lang]
  if (!file || busy.value) return
  if (!(await confirmDialog(k('removeTitle', { name: shown(file.name) }), k(kept.value.length === 1 ? 'removeLast' : 'removeText'), k('removeYes'), 'danger'))) return
  busy.value = lang
  errors.value[lang] = ''
  try {
    const r = await api.del<{ data: State; message: string }>(`/admin/content/profile-file/${lang}`)
    state.value = r.data
    void toastSuccess(r.message)
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
</script>

<template>
  <div class="pfe">
    <EmptyState v-if="failed" icon="alert" :title="$t('directory.error.title')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <div v-else-if="!state" class="space-y-3" aria-busy="true"><span class="skeleton block h-16 rounded-xl" /><span class="skeleton block h-44 rounded-xl" /></div>
    <SectionCard v-else :title="k('title')" :sub="k('sub')" icon="file">
      <!-- what visitors see now -->
      <InlineAlert v-if="!kept.length" tone="info" data-state="none">{{ k('state.noFile') }}</InlineAlert>
      <InlineAlert v-else-if="hiddenByCouncil" tone="warning" data-state="off">
        <p>{{ k('state.off') }}</p>
        <p class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-1">
          <AppButton :loading="showing" @click="showButton">{{ k('state.show') }}</AppButton>
          <NuxtLink :to="localePath(contentLink('buttons'))" class="link inline-flex min-h-11 items-center">{{ $t('admin.content.tabs.buttons') }}</NuxtLink>
        </p>
      </InlineAlert>
      <p v-else class="pfe__on" data-state="on">
        <span class="pfe__said"><UiIcon name="checkCircle" class="pfe__ok" /><span>{{ k('state.on') }}</span></span>
        <NuxtLink :to="localePath('/')" target="_blank" class="link inline-flex min-h-11 items-center">{{ k('state.view') }}</NuxtLink>
      </p>

      <ul class="pfe__slots">
        <li v-for="lang in LANGS" :key="lang" class="pfe__slot" :class="over === lang && 'pfe__slot--over'" :data-lang="lang" :aria-busy="busy === lang" @dragover.prevent="over = lang" @dragleave="over = over === lang ? null : over" @drop.prevent="onDrop(lang, $event)">
          <h3 class="pfe__lang">{{ k(lang) }}</h3>
          <p class="pfe__help">{{ k(`${lang}Help`) }}</p>
          <input :ref="(el) => { inputs[lang] = el as HTMLInputElement | null }" type="file" accept="application/pdf,.pdf" class="sr-only" tabindex="-1" aria-hidden="true" @change="onPick(lang, $event)">

          <template v-if="state.files[lang]">
            <div class="pfe__file">
              <span class="pfe__badge" aria-hidden="true">PDF</span>
              <div class="min-w-0">
                <p class="pfe__name"><bdi>{{ shown(state.files[lang]!.name) }}</bdi></p>
                <p class="pfe__facts num"><span>{{ fileSize(state.files[lang]!.size) }}</span><span v-if="state.files[lang]!.uploaded_at">{{ k('uploadedOn', { when: date(state.files[lang]!.uploaded_at) }) }}</span></p>
              </div>
            </div>
            <p v-if="state.files[lang]!.sample" class="pfe__sample">{{ k('sample') }}</p>
            <div class="pfe__acts">
              <AppButton :variant="state.files[lang]!.sample ? 'primary' : 'secondary'" :loading="busy === lang" :disabled="!!busy" :aria-label="k('replaceFor', { part: k(lang) })" @click="pick(lang)"><UiIcon name="upload" />{{ k('replace') }}</AppButton>
              <AppButton v-if="state.files[lang]!.url" variant="ghost" :href="state.files[lang]!.url!" :aria-label="k('openFor', { part: k(lang) })">{{ k('open') }}</AppButton>
              <AppButton variant="ghost" class="pfe__del" :disabled="!!busy" :aria-label="k('removeFor', { part: k(lang) })" @click="remove(lang)">{{ k('remove') }}</AppButton>
            </div>
          </template>
          <div v-else class="pfe__empty">
            <p class="pfe__none">{{ k('empty') }}</p>
            <p class="pfe__drop">{{ k('drop') }}</p>
            <AppButton :variant="lang === 'ar' ? 'primary' : 'secondary'" :loading="busy === lang" :disabled="!!busy" :aria-label="k('chooseFor', { part: k(lang) })" @click="pick(lang)"><UiIcon name="upload" />{{ k('choose') }}</AppButton>
          </div>
          <p v-if="busy === lang" class="pfe__wait" role="status">{{ k('uploading') }}</p>
          <p v-if="errors[lang]" class="pfe__error" role="alert">{{ errors[lang] }}</p>
        </li>
      </ul>
      <p class="pfe__rules num">{{ k('rules', { max: state.max_mb }) }}</p>
    </SectionCard>
  </div>
</template>

<style scoped>
.pfe__on { display: flex; flex-wrap: wrap; align-items: center; gap: 2px 10px; font-size: 0.9375rem; color: rgb(var(--c-text)); }
/* the mark stays beside its sentence when the line is short */
.pfe__said { display: flex; align-items: flex-start; gap: 10px; min-width: 0; }
.pfe__ok { flex: none; width: 20px; height: 20px; margin-top: 3px; color: rgb(var(--c-ok)); }
.pfe__slots { display: grid; gap: 16px; margin-top: 16px; list-style: none; padding: 0; }
@media (min-width: 900px) { .pfe__slots { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
/* a language's place: its file, or the room to drop one */
.pfe__slot { display: flex; flex-direction: column; min-width: 0; padding: 18px; border: 1px solid rgb(var(--c-border)); border-radius: 14px; transition: border-color 0.15s ease, background-color 0.15s ease; }
.pfe__slot--over { border-color: rgb(var(--c-accent)); background: rgb(var(--c-accent) / 0.08); }
.pfe__lang { font: 700 1.0625rem/1.5 var(--fd); color: rgb(var(--c-ink)); }
.pfe__help { margin-top: 2px; font-size: 0.875rem; line-height: 1.7; color: rgb(var(--c-muted)); }
.pfe__file { display: flex; align-items: center; gap: 12px; margin-top: 16px; padding: 12px; border-radius: 12px; background: rgb(var(--c-navy-50)); }
.pfe__badge { display: grid; flex: none; place-items: center; width: 44px; height: 52px; border-radius: 8px; background: #24306c; font: 700 12px var(--fb); letter-spacing: 0.04em; color: #fff; }
.pfe__name { overflow-wrap: anywhere; font-weight: 600; color: rgb(var(--c-ink)); }
.pfe__facts { display: flex; flex-wrap: wrap; gap: 0 14px; margin-top: 2px; font-size: 0.8125rem; color: rgb(var(--c-muted)); }
.pfe__sample { margin-top: 10px; font-size: 0.875rem; line-height: 1.7; color: rgb(var(--c-text)); }
.pfe__acts { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 8px; margin-top: 14px; }
.pfe__del { color: rgb(var(--c-bad)); }
.pfe__empty { display: flex; flex-direction: column; align-items: flex-start; gap: 4px; margin-top: 16px; padding: 18px 16px; border: 1px dashed rgb(var(--c-ink) / 0.28); border-radius: 12px; }
.pfe__none { font-weight: 600; color: rgb(var(--c-ink)); }
.pfe__drop { margin-bottom: 10px; font-size: 0.875rem; color: rgb(var(--c-muted)); }
.pfe__wait { margin-top: 10px; font-size: 0.875rem; color: rgb(var(--c-muted)); }
.pfe__error { margin-top: 10px; font-size: 0.875rem; line-height: 1.7; color: rgb(var(--c-bad)); }
.pfe__rules { margin-top: 16px; font-size: 0.875rem; line-height: 1.7; color: rgb(var(--c-muted)); }
</style>
