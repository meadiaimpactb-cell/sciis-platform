<script setup lang="ts">
/**
 * Admin → content → «براويز الصور»: the frame round the site's photographs, taken from the council's mark
 * (assets/css/theme-site.css `.pframe`, utils/photoFrames.ts). The person picks one of four looks, each drawn on a real
 * photograph, sees the choice on a photograph of a page and on the photograph of a card, and says whether cards are
 * framed too and whether the frame is drawn as a photograph arrives. One button saves; visitors see it at once
 * (CMS page `photo-frames`, meta.frame; plugins/photo-frames.ts).
 *
 * The samples carry the frame's own attributes on their own boxes, so they show the choice being made and not the one
 * the site has now: a sample that is not framed simply has no `pframe` class.
 */
import type { ContentItem } from '~/types/api'
import { CONTENT_ICONS } from '~/utils/adminContent'
import { FRAME_STYLES, frameAttrs, frameOf, type PhotoFrame } from '~/utils/photoFrames'
import { confirmDialog, toastApiError, toastSuccess } from '~/utils/notify'

const SLUG = 'photo-frames'
const OPTIONS = ['cards', 'motion'] as const

const { t } = useI18n()
const k = (key: string, params: Record<string, unknown> = {}) => t(`admin.content.frames.${key}`, params)
const api = useApi()
const localePath = useLocalePath()
const nuxtApp = useNuxtApp()

// ---------------------------------------------------------------- what is edited
const page = ref<ContentItem | null>(null)
const draft = ref<PhotoFrame>(frameOf(null))
const before = ref('')
const loading = ref(true)
const failed = ref(false)
const saving = ref(false)

const load = async () => {
  loading.value = true
  failed.value = false
  try {
    const list = await api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug: SLUG })
    page.value = list.data.find((p) => p.slug === SLUG) ?? null
    draft.value = frameOf(page.value?.meta?.frame)
    before.value = JSON.stringify(draft.value)
  } catch (e) { failed.value = true; void toastApiError(e) } finally { loading.value = false }
}
onMounted(load)

const framed = computed(() => draft.value.style !== 'none')
const dirty = computed(() => !loading.value && !failed.value && JSON.stringify(draft.value) !== before.value)
const reset = () => { draft.value = frameOf(JSON.parse(before.value)) }

const save = async () => {
  if (saving.value || !dirty.value) return
  saving.value = true
  const sent = JSON.stringify(draft.value)
  try {
    const meta = { frame: frameOf(JSON.parse(sent)) }
    const r = page.value
      ? await api.patch<{ data: ContentItem }>(`/admin/content/pages/${page.value.id}`, { meta })
      : await api.post<{ data: ContentItem }>('/admin/content/pages', { slug: SLUG, title_ar: 'براويز الصور', title_en: 'Photo frames', is_published: true, meta })
    page.value = r.data
    before.value = sent
    nuxtApp.$photoFrames.set(meta.frame) // this page too, without waiting for the next reading
    void toastSuccess(k('saved'))
  } catch (e) { void toastApiError(e) } finally { saving.value = false }
}

// ---------------------------------------------------------------- the frame drawn again, as on arrival
const reduced = usePreferredReducedMotion()
const canReplay = computed(() => framed.value && draft.value.motion && reduced.value !== 'reduce')
const waiting = ref(false)
let timer = 0
const replay = () => {
  if (!canReplay.value) return
  waiting.value = true
  window.clearTimeout(timer)
  timer = window.setTimeout(() => { waiting.value = false }, 140)
}
watch(() => draft.value.style, () => { if (!loading.value) replay() })
onBeforeUnmount(() => window.clearTimeout(timer))

// ---------------------------------------------------------------- leaving with a change not saved
const mayLeave = async () => !dirty.value || confirmDialog(t('admin.content.page.leaveTitle'), t('admin.content.page.leaveText', { page: k('title') }), t('admin.content.page.leaveYes'), 'warning')
onBeforeRouteLeave(mayLeave)
onBeforeRouteUpdate(async (to, from) => to.query.tab === from.query.tab || mayLeave())
useEventListener('beforeunload', (e: BeforeUnloadEvent) => { if (dirty.value) e.preventDefault() })
</script>

<template>
  <div class="pfx">
    <EmptyState v-if="failed" icon="alert" :title="$t('directory.error.title')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <div v-else-if="loading" class="space-y-3" aria-busy="true"><span class="skeleton block h-40 rounded-xl" /><span class="skeleton block h-64 rounded-xl" /></div>
    <template v-else>
      <SectionCard :title="k('title')" :sub="k('sub')" :icon="CONTENT_ICONS.frames">
        <div class="pfx__body">
          <fieldset class="pfx__styles">
            <legend class="pfx__legend">{{ k('styleLegend') }}</legend>
            <div class="pfx__grid">
              <label v-for="s in FRAME_STYLES" :key="s" class="pfx__tile" :class="draft.style === s && 'pfx__tile--on'" :data-style="s">
                <input v-model="draft.style" type="radio" name="frame-style" :value="s" class="sr-only">
                <span class="pfx__shot" v-bind="frameAttrs({ style: s, cards: false, motion: true })">
                  <span class="pfx__photo" :class="s !== 'none' && 'pframe'"><SitePhoto name="heritage-terrace" alt="" sizes="240px" /></span>
                </span>
                <span class="pfx__words">
                  <span class="pfx__name">{{ k(`style.${s}.name`) }}<UiIcon v-if="draft.style === s" name="checkCircle" class="pfx__tick" /></span>
                  <span class="pfx__text">{{ k(`style.${s}.text`) }}</span>
                </span>
              </label>
            </div>
          </fieldset>

          <!-- the choice on a photograph of a page and on the photograph of a card -->
          <div class="pfx__stage" v-bind="frameAttrs(draft)" :data-shown="draft.style">
            <div class="pfx__stage-head">
              <h3 class="pfx__legend pfx__legend--flat">{{ k('preview') }}</h3>
              <AppButton v-if="canReplay" variant="ghost" @click="replay">{{ k('replay') }}</AppButton>
            </div>
            <div class="pfx__views">
              <figure class="pfx__view">
                <div class="pfx__big" :class="framed && 'pframe'" :data-pf-wait="waiting ? '' : undefined"><SitePhoto name="riyadh-golden" alt="" sizes="(min-width: 900px) 500px, 90vw" /></div>
                <figcaption>{{ k('sampleBig') }}</figcaption>
              </figure>
              <figure class="pfx__view pf-live">
                <div class="pfx__card" :class="framed && draft.cards && 'pframe-card'" :data-pf-wait="waiting ? '' : undefined"><SitePhoto name="palm-farm" alt="" sizes="(min-width: 900px) 320px, 90vw" /></div>
                <figcaption>{{ k('sampleCard') }}<span v-if="framed && draft.cards" class="pfx__hint">{{ k('sampleLine') }}</span></figcaption>
              </figure>
            </div>
            <p v-if="!framed" class="pfx__off">{{ k('previewOff') }}</p>
          </div>

          <ul class="pfx__opts" :class="!framed && 'pfx__opts--off'">
            <li v-for="o in OPTIONS" :key="o">
              <label class="pfx__opt">
                <span class="min-w-0 flex-1">
                  <span class="pfx__opt-name">{{ k(o) }}</span>
                  <span class="pfx__opt-help">{{ k(`${o}Help`) }}</span>
                </span>
                <span class="pfx__opt-state"><template v-if="framed">{{ k(draft[o] ? 'on' : 'off') }}</template><input v-model="draft[o]" type="checkbox" class="h-5 w-5 rounded accent-accent" :name="`frame-${o}`" :disabled="!framed"></span>
              </label>
            </li>
          </ul>
          <p class="pfx__where">{{ k('where') }}</p>
        </div>
      </SectionCard>

      <div class="sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-surface p-3 ps-5 shadow-card">
        <p class="text-sm" :class="dirty ? 'font-semibold text-ink' : 'text-muted'" role="status">{{ dirty ? k('unsaved') : k('allSaved') }}</p>
        <span class="flex flex-wrap items-center gap-2">
          <NuxtLink v-if="!dirty" :to="localePath('/')" target="_blank" class="link inline-flex min-h-11 items-center px-2">{{ k('view') }}</NuxtLink>
          <AppButton v-if="dirty" variant="ghost" @click="reset">{{ $t('common.cancel') }}</AppButton>
          <AppButton :disabled="!dirty" :loading="saving" @click="save">{{ $t('common.save') }}</AppButton>
        </span>
      </div>
    </template>
  </div>
</template>

<style scoped>
.pfx { display: grid; gap: 16px; }
.pfx__body { container-type: inline-size; }
.pfx__styles { min-width: 0; margin: 0; padding: 0; border: 0; }
.pfx__legend { margin-bottom: 12px; padding: 0; font: 700 0.9375rem/1.6 var(--fd); color: rgb(var(--c-ink)); }
.pfx__legend--flat { margin-bottom: 0; }

/* the four looks: a row each on a phone, a column each where there is room */
.pfx__grid { display: grid; gap: 12px; }
.pfx__tile { display: grid; grid-template-columns: 112px minmax(0, 1fr); align-items: center; gap: 14px; padding: 12px; border: 1px solid rgb(var(--c-border)); border-radius: 16px; background: rgb(var(--c-surface)); cursor: pointer; transition: border-color 150ms, box-shadow 150ms; }
.pfx__tile:hover { border-color: rgb(var(--c-accent)); }
.pfx__tile--on { border-color: rgb(var(--c-accent)); box-shadow: inset 0 0 0 1px rgb(var(--c-accent)); }
.pfx__tile:has(:focus-visible) { outline: 2px solid rgb(var(--c-accent)); outline-offset: 2px; }
.pfx__shot { display: block; --pf-g: 5px; }
.pfx__photo { display: block; aspect-ratio: 3 / 2; overflow: hidden; border-radius: 10px; --pf-r: 7px; }
.pfx__words { display: block; min-width: 0; }
.pfx__name { display: flex; align-items: center; gap: 8px; font: 700 0.9375rem/1.6 var(--fd); color: rgb(var(--c-ink)); }
.pfx__tick { flex: none; width: 18px; height: 18px; color: rgb(var(--c-teal-700)); }
.pfx__text { display: block; margin-top: 2px; font-size: 0.8125rem; line-height: 1.7; color: rgb(var(--c-muted)); }
@container (min-width: 560px) { .pfx__grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@container (min-width: 900px) {
  .pfx__grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .pfx__tile { grid-template-columns: minmax(0, 1fr); align-content: start; align-items: start; }
}

/* the choice, as a visitor meets it */
.pfx__stage { margin-top: 22px; padding: 18px; border: 1px solid rgb(var(--c-border)); border-radius: 18px; background: rgb(var(--c-bg)); }
.pfx__stage-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 6px 16px; min-height: 44px; margin-bottom: 14px; }
.pfx__views { display: grid; gap: 22px; max-width: 840px; }
.pfx__view { min-width: 0; margin: 0; }
.pfx__big { aspect-ratio: 3 / 2; overflow: hidden; border-radius: 18px; }
.pfx__card { aspect-ratio: 3 / 2; overflow: hidden; border-radius: 14px; }
.pfx__view figcaption { margin-top: 10px; font-size: 0.8125rem; line-height: 1.7; color: rgb(var(--c-muted)); }
.pfx__hint { display: none; }
@media (hover: hover) { .pfx__hint { display: block; } }
.pfx__off { margin-top: 14px; font-size: 0.875rem; color: rgb(var(--c-muted)); }
@container (min-width: 680px) { .pfx__views { grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr); align-items: start; } }

/* where it shows */
.pfx__opts { margin-top: 20px; border-top: 1px solid rgb(var(--c-border)); }
.pfx__opts > li { border-bottom: 1px solid rgb(var(--c-border)); }
.pfx__opt { display: flex; align-items: center; gap: 16px; min-height: 60px; padding-block: 12px; cursor: pointer; }
.pfx__opt-name { display: block; font-weight: 600; color: rgb(var(--c-ink)); }
.pfx__opt-help { display: block; max-width: 68ch; font-size: 0.875rem; line-height: 1.7; color: rgb(var(--c-muted)); }
.pfx__opt-state { display: flex; flex: none; align-items: center; gap: 8px; font-size: 0.875rem; color: rgb(var(--c-ink)); }
.pfx__opts--off .pfx__opt { cursor: default; }
.pfx__opts--off .pfx__opt-name { color: rgb(var(--c-muted)); }
.pfx__where { max-width: 72ch; margin-top: 16px; font-size: 0.875rem; line-height: 1.8; color: rgb(var(--c-muted)); }
</style>
