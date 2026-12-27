<script setup lang="ts">
/** An article of the media centre in a list: photo, date, title, opening. One look for all, dated or not. `wide` lays the leading article out sideways; `still` is the admin's preview (nothing to follow). */
import type { ContentItem } from '~/types/api'

const props = withDefaults(defineProps<{ item: ContentItem; wide?: boolean; still?: boolean; level?: 'h2' | 'h3' }>(), { level: 'h2' })
const Link = resolveComponent('NuxtLink')
const localePath = useLocalePath()
const { locale } = useI18n()
const { date } = useFormat()
const { alt, title } = useContentText()

const to = computed(() => postPath(props.item))
const name = computed(() => title(props.item))
const cover = computed(() => props.item.meta?.cover ?? null)
// without a cover: one of the platform's photos, always the same for the same item
const STAND_IN = ['riyadh-aerial', 'events-venue', 'riyadh-dusk', 'riyadh-faisaliah'] as const
const standIn = computed(() => STAND_IN[props.item.id % STAND_IN.length]!)
const hasPhoto = computed(() => postShows(props.item, 'cover'))
// something with a date of its own shows that date; everything else, the day it was published
const day = computed(() => props.item.starts_at ?? props.item.published_at)
const facts = computed(() => [props.item.category, day.value && date(day.value), props.item.location ?? props.item.author?.name].filter(Boolean) as string[])
</script>

<template>
  <article class="card pc" :class="[!still && 'card-hover', wide && hasPhoto && 'pc--wide']">
    <component :is="still ? 'div' : Link" v-if="hasPhoto" :to="still ? undefined : localePath(to)" class="pc__photo" tabindex="-1" aria-hidden="true" :class="tallCover(cover) && 'pc__photo--whole'">
      <img v-if="cover?.url" :src="cover.url" :alt="alt(cover)" :width="cover.width ?? 1200" :height="cover.height ?? 675" loading="lazy" decoding="async">
      <SitePhoto v-else :name="standIn" alt="" sizes="(min-width: 1024px) 400px, (min-width: 640px) 50vw, 100vw" />
    </component>
    <div class="card-pad pc__text">
      <p v-if="facts.length" class="pc__facts tabular-nums"><template v-for="(f, i) in facts" :key="i"><i v-if="i" class="sep" aria-hidden="true" /><bdi>{{ f }}</bdi></template></p>
      <component :is="level" class="card-title mt-1.5 leading-8 [overflow-wrap:anywhere]"><span v-if="still">{{ name }}</span><NuxtLink v-else :to="localePath(to)" class="transition hover:text-accent-text">{{ name }}</NuxtLink></component>
      <p v-if="postLead(item)" v-bind="arabicOn(locale, postLead(item))" class="mt-3 flex-1 text-sm leading-6 text-muted line-clamp-3">{{ postLead(item) }}</p>
      <div v-if="!still" class="mt-4">
        <AppButton v-if="still || $btn('news.read')" :data-btn="still ? undefined : 'news.read'" :to="to" variant="ghost" size="sm" class="-ms-3" :aria-label="`${$t('common.readMore')}: ${name}`">{{ $t('common.readMore') }}</AppButton>
      </div>
    </div>
  </article>
</template>

<style scoped>
.pc { display: flex; flex-direction: column; overflow: hidden; }
.pc__photo { display: block; overflow: hidden; aspect-ratio: 16 / 9; background: rgb(var(--c-surface)); }
.pc__photo :deep(img) { width: 100%; height: 100%; object-fit: cover; }
.pc__photo--whole { position: relative; background: rgb(var(--c-ink) / 0.06); }
.pc__photo--whole img { position: absolute; inset: 14px; width: auto; height: calc(100% - 28px); margin: auto; border-radius: 8px; box-shadow: 0 6px 18px rgb(var(--c-ink) / 0.14); }
.pc__text { display: flex; flex: 1; flex-direction: column; }
.pc__facts { font-size: 13px; font-weight: 500; line-height: 1.7; color: var(--accent-text); }
@media (min-width: 768px) {
  .pc--wide { display: grid; grid-template-columns: 7fr 5fr; align-items: center; }
  .pc--wide .pc__photo { align-self: stretch; width: 100%; }
}
</style>
