<script setup lang="ts">
/**
 * One project of «مشاريعنا». With a photo it is a large tile: the photograph, the logo
 * resting over its lower edge, then the name and what the project does. Without one it is a white plate that the logo
 * leads (on phones a row: logo at the start, words beside it). The whole tile opens the project's own website in a
 * new tab; a project whose website is not announced says so and has no link. After the website's name sits «اطلب لقاءً
 * تعريفيًا»: it asks the page to open the request window for this project (components/portfolio/MeetingModal.vue).
 */
import type { PortfolioProject } from '~/types/api'

const props = withDefaults(defineProps<{ item: PortfolioProject; eager?: boolean; still?: boolean }>(), { eager: false, still: false })
defineEmits<{ (e: 'meet', item: PortfolioProject): void }>()
const { t } = useI18n()
const { track } = useTrack()
const text = computed(() => (props.item.cover ? props.item.description ?? props.item.summary : props.item.summary))
const opened = () => track('project_opened', { project: props.item.slug })
const label = computed(() => t(props.item.cover ? 'portfolio.visitOf' : 'portfolio.openOf', { name: props.item.name, host: props.item.host ?? '' }))
</script>

<template>
  <article class="ptile" :class="[item.cover ? 'ptile--photo' : 'ptile--plate', item.url && !still && 'ptile--open']" :style="item.brand_color ? { '--brand': item.brand_color } : undefined">
    <div v-if="item.cover" class="ptile__photo"><img :src="item.cover.url" alt="" :width="item.cover.width ?? 1200" :height="item.cover.height ?? 800" :loading="eager ? 'eager' : 'lazy'" decoding="async"></div>
    <PortfolioLogo :name="item.name" :logo="item.logo" :eager="eager" class="ptile__logo" />
    <div class="ptile__body">
      <h3 class="ptile__name">{{ item.name }}</h3>
      <p v-if="item.cover && item.sector" class="ptile__sector">{{ item.sector }}</p>
      <p v-if="text" class="ptile__text">{{ text }}</p>
      <div v-if="(item.url && (still || $btn('portfolio.visit'))) || (!item.url && item.is_soon) || $btn('portfolio.meeting')" class="ptile__foot">
        <component :is="still ? 'span' : 'a'" v-if="item.url && (still || $btn('portfolio.visit'))" :data-btn="still ? undefined : 'portfolio.visit'" :href="still ? undefined : item.url" :target="still ? undefined : '_blank'" :rel="still ? undefined : 'noopener'" class="ptile__link" :class="!still && 'kbd-focus'" :aria-label="still ? undefined : label" @click="opened">
          <template v-if="item.cover">{{ $t('portfolio.visit') }}</template>
          <template v-else><UiIcon name="globe" /><bdi class="ltr">{{ item.host }}</bdi></template>
        </component>
        <span v-if="item.url && item.cover && (still || $btn('portfolio.visit'))" class="ptile__host" aria-hidden="true"><bdi class="ltr">{{ item.host }}</bdi></span>
        <span v-if="!item.url && item.is_soon" class="ptile__soon">{{ $t('portfolio.soon') }}</span>
        <component :is="still ? 'span' : 'button'" v-if="$btn('portfolio.meeting')" :type="still ? undefined : 'button'" :data-btn="still ? undefined : 'portfolio.meeting'" class="ptile__meet" :class="!still && 'kbd-focus'" :aria-label="still ? undefined : $t('portfolio.meet.of', { name: item.name })" :aria-haspopup="still ? undefined : 'dialog'" @click="!still && $emit('meet', item)">
          <UiIcon name="calendar" />{{ $t('portfolio.meet.button') }}
        </component>
      </div>
    </div>
  </article>
</template>

<style scoped>
.ptile { position: relative; min-width: 0; display: flex; flex-direction: column; }
.ptile__name { font: 700 17px/1.55 var(--fd); color: var(--fg); text-wrap: balance; }
.ptile__text { margin: 6px 0 0; font: 400 14.5px/1.75 var(--fb); color: var(--t2); text-wrap: pretty; }
.ptile__foot { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 18px; margin-top: auto; }
.ptile__link { font: 500 14.5px/1.6 var(--fb); color: var(--accent-text); }
/* the link covers its tile, so the photograph and the logo open the project too */
a.ptile__link::after { content: ''; position: absolute; inset: 0; border-radius: 18px; }
.ptile__soon { font: 400 14px/1.6 var(--fb); color: var(--sand-text); }
.ptile__host { font: 400 14px/1.6 var(--fb); color: var(--t3); }
/* the request for a meeting: a button of its own, above the link that covers the tile */
.ptile__meet { position: relative; z-index: 1; display: inline-flex; flex: none; align-items: center; gap: 8px; min-height: 40px; padding-inline: 16px; border-radius: 999px; background: rgba(var(--accent-rgb), 0.14); font: 600 14px/1.5 var(--fb); color: var(--accent-text); color: color-mix(in srgb, var(--accent-text) 78%, var(--fg)); transition: background-color 200ms, color 200ms; }
.ptile__meet :deep(svg) { width: 17px; height: 17px; flex: none; }
button.ptile__meet:hover { background: var(--accent-text); color: var(--bg1); }
button.ptile__meet:active { transform: translateY(1px); }

/* ---------------------------------------------------------------------------------------------- with a photo */
.ptile--photo { padding-bottom: 20px; }
.ptile__photo { flex: 1 1 auto; min-height: 250px; aspect-ratio: 16 / 10; overflow: hidden; border-radius: 18px; background: var(--bg-footer); }
.ptile__photo img { width: 100%; height: 100%; object-fit: cover; transition: transform 1100ms cubic-bezier(0.22, 1, 0.36, 1); }
.ptile--photo .ptile__logo { --k: 74px; position: relative; flex: none; width: 176px; height: 104px; margin-top: -58px; margin-inline-start: 24px; border-radius: 14px; box-shadow: 0 10px 30px -14px rgb(19 28 74 / 0.42); transition: transform 600ms cubic-bezier(0.22, 1, 0.36, 1); }
.ptile--photo .ptile__body { flex: none; padding: 18px 24px 0; }
.ptile--photo .ptile__name { font-size: 20px; }
.ptile__sector { margin: 2px 0 0; font: 400 14px/1.6 var(--fb); color: var(--t3); }
.ptile--photo .ptile__text { max-width: 36em; margin-top: 10px; font-size: var(--fs-body); }
.ptile--photo .ptile__foot { margin-top: 16px; }
.ptile--photo .ptile__meet { min-height: 42px; padding-inline: 18px; }
.ptile--photo .ptile__link { display: inline-flex; align-items: center; height: 42px; padding-inline: 20px; border: 1px solid rgba(var(--fg-rgb), 0.22); border-radius: 999px; font-weight: 600; color: var(--fg); transition: background-color 200ms, color 200ms, border-color 200ms; }

/* ------------------------------------------------------------------------------------------- the logo leads */
.ptile--plate { overflow: hidden; border: 1px solid rgb(var(--c-border)); border-radius: 18px; background: var(--bg1); }
.ptile--plate .ptile__logo { --k: 88px; position: relative; flex: none; height: 148px; }
/* the project's own colour is drawn under its logo when the tile is pointed at */
.ptile--plate .ptile__logo::after { content: ''; position: absolute; inset: auto 0 0; height: 3px; background: var(--brand, var(--scii-teal)); transform: scaleX(0); transition: transform 500ms cubic-bezier(0.22, 1, 0.36, 1); }
[dir='rtl'] .ptile--plate .ptile__logo::after { transform-origin: right center; }
[dir='ltr'] .ptile--plate .ptile__logo::after { transform-origin: left center; }
.ptile--plate .ptile__body { flex: 1; display: flex; flex-direction: column; padding: 14px 20px 18px; border-top: 1px solid rgb(var(--c-border)); }
.ptile--plate .ptile__foot { flex-direction: column; align-items: flex-start; gap: 10px; padding-top: 12px; }
.ptile--plate .ptile__link { display: inline-flex; align-items: center; gap: 8px; min-width: 0; }
.ptile--plate .ptile__link bdi { overflow-wrap: anywhere; }

@media (hover: hover) {
  /* pointing at the meeting button is not pointing at the website: the tile stays still then */
  .ptile--open:hover:not(:has(.ptile__meet:hover)) .ptile__photo img { transform: scale(1.045); }
  .ptile--open:hover:not(:has(.ptile__meet:hover)) .ptile__logo::after { transform: none; }
  .ptile--photo.ptile--open:hover:not(:has(.ptile__meet:hover)) .ptile__logo { transform: translate3d(0, -4px, 0); }
  .ptile--photo.ptile--open:hover:not(:has(.ptile__meet:hover)) .ptile__link { background: var(--fg); border-color: var(--fg); color: var(--bg1); }
  .ptile--plate.ptile--open:hover:not(:has(.ptile__meet:hover)) .ptile__link bdi { text-decoration: underline; text-underline-offset: 5px; }
}
@media (max-width: 639px) {
  .ptile__photo { min-height: 0; }
  .ptile--photo { padding-bottom: 16px; }
  .ptile--photo .ptile__logo { --k: 60px; width: 142px; height: 84px; margin-top: -46px; margin-inline-start: 16px; }
  .ptile--photo .ptile__body { padding: 14px 4px 0; }
  .ptile--plate { flex-direction: row; }
  .ptile--plate .ptile__logo { --k: 62px; width: 122px; height: auto; min-height: 108px; }
  .ptile--plate .ptile__body { min-width: 0; padding: 12px 14px 12px; border-top: 0; border-inline-start: 1px solid rgb(var(--c-border)); }
  .ptile--plate .ptile__name { font-size: 16px; }
  .ptile--plate .ptile__text { margin-top: 3px; font-size: 14px; line-height: 1.65; }
  .ptile--plate .ptile__foot { padding-top: 8px; }
  .ptile__meet, .ptile--photo .ptile__meet { min-height: 44px; }
  .ptile--plate .ptile__meet { padding-inline: 14px; }
}
@media (prefers-reduced-motion: reduce) { .ptile__photo img, .ptile__logo, .ptile__logo::after, .ptile__meet { transition: none !important; } }
</style>
