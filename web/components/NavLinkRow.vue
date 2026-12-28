<script setup lang="ts">
/**
 * One link of the site menus in «القوائم» (NavigationEditor.vue), drawn like a row of «ترتيب القائمة»: its handle (the
 * `grip` slot, since the list owns the dragging), its name with the page it opens, the two arrows, the pencil that opens
 * its names and its address, delete, and «ظاهر». The link is the list's own object: what is typed here is typed into it.
 */
import { NAV_LIMITS, NAV_LINK_RE, type NavEditLink } from '~/utils/siteNavigation'
import type { SiteButtonDef } from '~/utils/siteButtons'

const props = defineProps<{
  link: NavEditLink
  first: boolean
  last: boolean
  /** its names and address are open */
  open: boolean
  /** what is wrong with it, once a save was tried */
  error?: string
  /** said after the address: the menu that drops from it */
  note?: string
  /** the last link of a menu stays */
  keep?: boolean
  /** a hidden link: the buttons of the site that still open the same page */
  rest?: { all: SiteButtonDef[]; shown: SiteButtonDef[] } | null
  restTo?: string
  busy?: boolean
}>()
defineEmits<{ move: [by: -1 | 1]; toggle: []; remove: []; buttons: [list: SiteButtonDef[], show: boolean] }>()

const { t, locale } = useI18n()
const k = (key: string, named: Record<string, unknown> = {}) => t(`admin.content.menus.${key}`, named)
const l = computed(() => props.link)
const name = computed(() => (locale.value === 'en' ? l.value.label_en.trim() || l.value.label_ar.trim() : l.value.label_ar.trim()) || k('newLink'))
const notes = computed(() => [l.value.visible ? '' : k('hidden'), props.note ?? ''].filter(Boolean))
const panel = `nav-${useId()}`
</script>

<template>
  <div class="ord__row">
    <slot name="grip" />
    <div class="ord__name" :class="!l.visible && 'ord__name--off'">
      <span class="min-w-0">
        <span class="ord__label">{{ name }}</span>
        <span class="ord__note"><bdi class="ltr">{{ l.to }}</bdi><template v-for="n in notes" :key="n">{{ $t('common.listSep') }}{{ n }}</template></span>
      </span>
    </div>
    <div class="ord__tools">
      <RowArrows :first="first" :last="last" :up="k('up', { name })" :down="k('down', { name })" @move="$emit('move', $event)" />
      <button type="button" class="ord__btn kbd-focus" data-act="edit" :aria-expanded="open" :aria-controls="panel" :aria-label="k('edit', { name })" @click="$emit('toggle')"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16v4zM13 7l4 4" /></svg></button>
      <button type="button" class="ord__btn ord__btn--danger kbd-focus" data-act="remove" :disabled="keep" :aria-label="k('removeNamed', { name })" @click="$emit('remove')"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13M10 11v6M14 11v6" /></svg></button>
    </div>
    <label class="ord__switch"><input v-model="l.visible" type="checkbox" class="rounded accent-accent" :aria-label="k('show', { name })">{{ k('visible') }}</label>
  </div>

  <p v-if="error" class="error-text nlr__line" role="alert">{{ error }}</p>
  <p v-if="rest" class="nlr__line nlr__rest">
    <template v-if="rest.shown.length">{{ $t('admin.content.menus.buttonsLeft', { n: rest.shown.length }, rest.shown.length) }} <button type="button" class="link tap" :disabled="busy" @click="$emit('buttons', rest.shown, false)">{{ k('buttonsHide') }}</button></template>
    <template v-else>{{ k('buttonsOff') }} <button type="button" class="link tap" :disabled="busy" @click="$emit('buttons', rest.all, true)">{{ k('buttonsShow') }}</button></template>
    <NuxtLink :to="{ query: { tab: 'buttons', to: restTo } }" target="_blank" class="link tap">{{ k('buttonsSee') }}</NuxtLink>
  </p>

  <div v-if="open" :id="panel" class="ord__edit">
    <label class="block">
      <span class="label">{{ k('labelAr') }}</span>
      <input v-model="l.label_ar" class="input" type="text" dir="rtl" lang="ar" :class="error && !l.label_ar.trim() && 'input-error'" :maxlength="NAV_LIMITS.label" @keydown.enter.prevent="$emit('toggle')">
    </label>
    <label class="block">
      <span class="label">{{ k('labelEn') }}</span>
      <input v-model="l.label_en" class="input ltr text-start" type="text" dir="ltr" lang="en" :maxlength="NAV_LIMITS.label" @keydown.enter.prevent="$emit('toggle')">
    </label>
    <label class="nlr__wide block">
      <span class="label">{{ k('link') }}</span>
      <input v-model="l.to" class="input ltr text-start" type="text" dir="ltr" list="nav-pages" autocomplete="off" :class="error && !NAV_LINK_RE.test(l.to.trim()) && 'input-error'" :maxlength="NAV_LIMITS.link" @keydown.enter.prevent="$emit('toggle')">
    </label>
    <p class="help !mt-0">{{ k('linkHelp') }}</p>
    <slot name="panel" />
    <div><AppButton variant="secondary" @click="$emit('toggle')">{{ k('done') }}</AppButton></div>
  </div>
</template>

<style scoped>
.nlr__line { margin: 0; padding: 0 16px 10px; padding-inline-start: 54px; }
.nlr__rest { display: flex; flex-wrap: wrap; gap: 2px 14px; font-size: 0.84375rem; line-height: 1.8; color: rgb(var(--c-ink)); }
.nlr__wide { grid-column: 1 / -1; }
</style>
