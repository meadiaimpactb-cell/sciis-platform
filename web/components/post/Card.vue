<script setup lang="ts">
/** An article of the media centre in a list: photo, date, title, opening. One look for all, dated or not. `wide` may lay it out sideways where it has the room; `still` is the admin's preview (nothing to follow); `unsigned` leaves out the author where the heading above already names the company. */
import type { ContentItem } from '~/types/api'

const props = withDefaults(defineProps<{ item: ContentItem; wide?: boolean; still?: boolean; unsigned?: boolean; level?: 'h2' | 'h3' }>(), { level: 'h2' })
const Link = resolveComponent('NuxtLink')
const localePath = useLocalePath()
const { locale } = useI18n()
const { date } = useFormat()
const { alt, title } = useContentText()

const to = computed(() => postPath(props.item))
const name = computed(() => title(props.item))
const cover = computed(() => props.item.meta?.cover ?? null)
// without a cover: one of the platform's photos (never the one on the page's banner), always the same for the same item
const STAND_IN = ['events-venue', 'riyadh-dusk', 'riyadh-faisaliah'] as const
const standIn = computed(() => STAND_IN[props.item.id % STAND_IN.length]!)
const hasPhoto = computed(() => postShows(props.item, 'cover'))
// something with a date of its own shows that date; everything else, the day it was published
const day = computed(() => props.item.starts_at ?? props.item.published_at)
const facts = computed(() => [...new Set([props.item.category, day.value && date(day.value), props.item.location ?? (props.unsigned ? null : props.item.author?.name)].filter(Boolean) as string[])])
</script>

<template>
  <article class="card pc" :class="[!still && 'card-hover', wide && hasPhoto && 'pc--wide']">
    <div class="pc__in">
      <component :is="still ? 'div' : Link" v-if="hasPhoto" :to="still ? undefined : localePath(to)" class="pc__photo" tabindex="-1" aria-hidden="true" :class="tallCover(cover) && 'pc__photo--whole'">
        <img v-if="cover?.url" :src="cover.url" :alt="alt(cover)" :width="cover.width ?? 1200" :height="cover.height ?? 675" loading="lazy" decoding="async">
        <SitePhoto v-else :name="standIn" alt="" sizes="(min-width: 1024px) 400px, (min-width: 640px) 50vw, 100vw" />
      </component>
      <div class="card-pad pc__text">
        <div v-if="facts.length" class="pc__facts tabular-nums"><p><span v-for="(f, i) in facts" :key="i"><bdi>{{ f }}</bdi></span></p></div>
        <component :is="level" class="card-title mt-1.5 leading-8 [overflow-wrap:anywhere]"><span v-if="still">{{ name }}</span><NuxtLink v-else :to="localePath(to)" class="transition hover:text-accent-text">{{ name }}</NuxtLink></component>
        <p v-if="postLead(item)" v-bind="arabicOn(locale, postLead(item))" class="mt-3 text-sm leading-6 text-muted line-clamp-3">{{ postLead(item) }}</p>
        <div v-if="!still && $btn('news.read')" class="mt-auto pt-4">
          <AppButton data-btn="news.read" :to="to" variant="ghost" size="sm" class="-ms-3" :aria-label="`${$t('common.readMore')}: ${name}`">{{ $t('common.readMore') }}</AppButton>
        </div>
      </div>
    </div>
  </article>
</template>

<style scoped>
/* the card lays itself out by its own width, not the screen's: the same card is a third, a half or a whole row */
.pc { container-type: inline-size; overflow: hidden; }
.pc__in { display: flex; flex-direction: column; height: 100%; }
.pc__photo { display: block; overflow: hidden; aspect-ratio: 16 / 9; background: rgb(var(--c-surface)); }
.pc__photo :deep(img) { width: 100%; height: 100%; object-fit: cover; }
.pc__photo--whole { position: relative; background: rgb(var(--c-ink) / 0.06); }
.pc__photo--whole img { position: absolute; inset: 14px; width: auto; height: calc(100% - 28px); margin: auto; border-radius: 8px; box-shadow: 0 6px 18px rgb(var(--c-ink) / 0.14); }
.pc__text { display: flex; flex: 1; flex-direction: column; }
/* a line between facts, never at the start or the end of a row: the first of each row has its line cut off outside the box */
.pc__facts { overflow: hidden; font-size: 13px; font-weight: 500; line-height: 1.7; color: var(--accent-text); }
.pc__facts p { display: flex; flex-wrap: wrap; margin-inline-start: -0.7em; }
.pc__facts span { position: relative; padding-inline: 0.7em; }
.pc__facts span::before { content: ''; position: absolute; inset-block-start: 0.45em; inset-inline-start: 0; width: 1px; height: 0.85em; background: currentColor; opacity: 0.35; }
.pc__facts span:first-child::before { content: none; }
@container (min-width: 640px) {
  .pc--wide .pc__in { display: grid; grid-template-columns: 7fr 5fr; align-items: center; }
  .pc--wide .pc__photo { align-self: stretch; width: 100%; }
  .pc--wide .pc__text { height: 100%; justify-content: center; }
  .pc--wide .pc__text > :last-child { margin-top: 0; }
}
</style>
