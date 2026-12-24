<script setup lang="ts">
/** The photo album of an article or an event: a grid, and a full-screen viewer (arrow keys, swipe, Escape). */
import type { ContentImage } from '~/types/api'

const props = defineProps<{ images: ContentImage[]; title: string }>()
const { locale } = useI18n()
const { alt } = useContentText()
const { number } = useFormat()

const box = ref<HTMLDialogElement | null>(null)
const at = ref(0)
const now = computed(() => props.images[at.value])
const name = (img: ContentImage | undefined, i: number) => alt(img) || `${props.title} (${i + 1})`
const open = (i: number) => { at.value = i; box.value?.showModal(); document.body.style.overflow = 'hidden' }
const closed = () => { document.body.style.overflow = '' }
onBeforeUnmount(() => { if (box.value?.open) closed() })
const go = (by: number) => { at.value = (at.value + by + props.images.length) % props.images.length }
/** Left and right follow the page: in Arabic the next photo is on the left. */
const side = (dir: 'left' | 'right') => go((dir === 'left') === (locale.value === 'ar') ? 1 : -1)
const onKey = (e: KeyboardEvent) => {
  if (e.key === 'ArrowLeft') side('left')
  else if (e.key === 'ArrowRight') side('right')
  else return
  e.preventDefault()
}
let x0: number | null = null
const down = (e: PointerEvent) => { x0 = e.clientX }
const up = (e: PointerEvent) => {
  const dx = x0 === null ? 0 : e.clientX - x0
  x0 = null
  // the finger pulls the photo: pulling to the right brings the one on the left
  if (props.images.length > 1 && Math.abs(dx) > 48) side(dx > 0 ? 'left' : 'right')
}
</script>

<template>
  <section v-if="images.length" class="mt-12" :aria-label="$t('news.gallery')">
    <h2 class="font-display text-lg font-bold text-ink">{{ $t('news.gallery') }}</h2>
    <ul class="pg" :class="images.length === 1 ? 'pg--one' : images.length === 2 && 'pg--two'">
      <li v-for="(img, i) in images" :key="`${img.url}-${i}`">
        <button type="button" class="pg__open kbd-focus" data-no-tip :aria-label="$t('news.openPhoto', { name: name(img, i) })" @click="open(i)">
          <img :src="img.url" alt="" :width="img.width ?? 800" :height="img.height ?? 600" loading="lazy" decoding="async">
        </button>
      </li>
    </ul>

    <dialog ref="box" class="pg__view" data-theme="dark" :aria-label="$t('news.gallery')" @close="closed" @keydown="onKey" @click.self="box?.close()">
      <div class="pg__bar">
        <p class="num" role="status">{{ $t('news.photoOf', { n: number(at + 1), total: number(images.length) }) }}</p>
        <button type="button" class="pg__btn kbd-focus" :aria-label="$t('common.close')" @click="box?.close()"><UiIcon name="M6 6l12 12M18 6L6 18" /></button>
      </div>
      <figure v-if="now" class="pg__stage" @pointerdown="down" @pointerup="up" @pointercancel="x0 = null">
        <img :key="now.url" :src="now.url" :alt="name(now, at)" draggable="false">
        <figcaption v-if="alt(now)">{{ alt(now) }}</figcaption>
      </figure>
      <div v-if="images.length > 1" class="pg__nav">
        <button type="button" class="pg__btn kbd-focus" :aria-label="$t('common.previous')" @click="go(-1)"><UiIcon name="M15 6l-6 6 6 6" class="rtl:rotate-180" /></button>
        <button type="button" class="pg__btn kbd-focus" :aria-label="$t('common.next')" @click="go(1)"><UiIcon name="M9 6l6 6-6 6" class="rtl:rotate-180" /></button>
      </div>
    </dialog>
  </section>
</template>

<style scoped>
.pg { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 16px; }
.pg--one { grid-template-columns: minmax(0, 1fr); }
.pg--two { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.pg__open { display: block; width: 100%; overflow: hidden; aspect-ratio: 4 / 3; border-radius: 14px; background: rgb(var(--c-ink) / 0.05); cursor: zoom-in; }
.pg--one .pg__open { aspect-ratio: 16 / 9; }
.pg__open img { width: 100%; height: 100%; object-fit: cover; transition: transform 500ms cubic-bezier(0.22, 1, 0.36, 1); }
@media (hover: hover) { .pg__open:hover img { transform: scale(1.03); } }
.pg__view { width: 100vw; max-width: none; height: 100dvh; max-height: none; margin: 0; padding: 0; background: rgb(12 18 48 / 0.97); color: #fff; }
.pg__view[open] { display: grid; grid-template-rows: auto minmax(0, 1fr) auto; }
.pg__view::backdrop { background: rgb(12 18 48 / 0.6); }
.pg__bar { display: flex; align-items: center; justify-content: space-between; padding: 12px 20px; font-size: 14px; }
.pg__stage { display: grid; grid-template-rows: minmax(0, 1fr) auto; place-items: center; min-height: 0; padding-inline: 16px; touch-action: pan-y; }
.pg__stage img { max-width: 100%; max-height: 100%; min-height: 0; border-radius: 10px; object-fit: contain; user-select: none; animation: pg-in 260ms cubic-bezier(0.22, 1, 0.36, 1); }
.pg__stage figcaption { max-width: 60ch; padding-top: 14px; text-align: center; font-size: 15px; line-height: 1.7; }
.pg__nav { display: flex; justify-content: center; gap: 12px; padding: 14px 20px 20px; }
.pg__btn { display: grid; place-items: center; width: 44px; height: 44px; border: 1px solid rgb(255 255 255 / 0.3); border-radius: 999px; color: #fff; }
.pg__btn:hover { background: rgb(255 255 255 / 0.14); }
@keyframes pg-in { from { opacity: 0; } }
@media (max-width: 639px) { .pg { grid-template-columns: repeat(2, minmax(0, 1fr)); } .pg--one { grid-template-columns: minmax(0, 1fr); } }
@media (prefers-reduced-motion: reduce) { .pg__stage img { animation: none; } .pg__open img { transition: none; } }
</style>
