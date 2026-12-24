<script setup lang="ts">
/** An article or an event in a list: photo, date, title, opening. `wide` lays the leading article out sideways; `still` is the admin's preview (nothing to follow). */
import type { ContentItem } from '~/types/api'

const props = withDefaults(defineProps<{ item: ContentItem; kind: 'news' | 'events'; wide?: boolean; past?: boolean; still?: boolean; level?: 'h2' | 'h3' }>(), { level: 'h2' })
const Link = resolveComponent('NuxtLink')
const localePath = useLocalePath()
const { date } = useFormat()
const { alt, title } = useContentText()

const to = computed(() => `/${props.kind}/${props.item.slug}`)
const name = computed(() => title(props.item))
const cover = computed(() => props.item.meta?.cover ?? null)
// without a cover: one of the platform's photos, always the same for the same item
const STAND_IN = { news: ['riyadh-aerial', 'events-venue', 'riyadh-dusk', 'riyadh-faisaliah'], events: ['events-venue', 'riyadh-night', 'riyadh-faisaliah'] } as const
const standIn = computed(() => STAND_IN[props.kind][props.item.id % STAND_IN[props.kind].length]!)
const hasPhoto = computed(() => postShows(props.item, 'cover'))
const starts = computed(() => (props.kind === 'events' ? props.item.starts_at : null))
// the day and month stand beside the title: here only the hour, and the year when it is not this one
const year = (v: string | Date) => date(v instanceof Date ? v.toISOString() : v, { year: 'numeric' })
const when = computed(() => (starts.value ? [postShows(props.item, 'time') && date(starts.value, { hour: '2-digit', minute: '2-digit' }), year(starts.value) !== year(new Date()) && year(starts.value)] : []))
const facts = computed(() => (props.kind === 'news'
  ? [props.item.category, props.item.published_at && date(props.item.published_at), props.item.author?.name]
  : [props.item.category, ...when.value, props.item.location]).filter(Boolean) as string[])
</script>

<template>
  <article class="card pc" :class="[!still && 'card-hover', wide && hasPhoto && 'pc--wide', past && 'pc--past']">
    <component :is="still ? 'div' : Link" v-if="hasPhoto" :to="still ? undefined : localePath(to)" class="pc__photo" tabindex="-1" aria-hidden="true">
      <img v-if="cover?.url" :src="cover.url" :alt="alt(cover)" :width="cover.width ?? 1200" :height="cover.height ?? 675" loading="lazy" decoding="async">
      <SitePhoto v-else :name="standIn" alt="" sizes="(min-width: 1024px) 400px, (min-width: 640px) 50vw, 100vw" />
    </component>
    <div class="card-pad pc__text">
      <div class="flex items-start gap-4">
        <time v-if="starts" :datetime="starts" class="pc__day num"><b>{{ date(starts, { day: 'numeric' }) }}</b><span>{{ date(starts, { month: 'short' }) }}</span></time>
        <div class="min-w-0">
          <p v-if="facts.length" class="pc__facts tabular-nums"><template v-for="(f, i) in facts" :key="i"><i v-if="i" class="sep" aria-hidden="true" /><bdi>{{ f }}</bdi></template></p>
          <component :is="level" class="card-title mt-1.5 leading-8 [overflow-wrap:anywhere]"><span v-if="still">{{ name }}</span><NuxtLink v-else :to="localePath(to)" class="transition hover:text-accent-text">{{ name }}</NuxtLink></component>
        </div>
      </div>
      <p v-if="postLead(item)" class="mt-3 flex-1 text-sm leading-6 text-muted line-clamp-3">{{ postLead(item) }}</p>
      <div v-if="!still" class="mt-4 flex flex-wrap gap-2">
        <AppButton :to="to" :variant="kind === 'news' ? 'ghost' : 'outline'" size="sm" :class="kind === 'news' && '-ms-3'" :aria-label="`${$t(kind === 'news' ? 'common.readMore' : 'events.details')}: ${name}`">{{ $t(kind === 'news' ? 'common.readMore' : 'events.details') }}</AppButton>
        <AppButton v-if="kind === 'events' && item.registration_url && !past" :href="item.registration_url" target="_blank" rel="noopener noreferrer" variant="accent" size="sm">{{ $t('events.register') }}</AppButton>
      </div>
    </div>
  </article>
</template>

<style scoped>
.pc { display: flex; flex-direction: column; overflow: hidden; }
.pc__photo { display: block; overflow: hidden; aspect-ratio: 16 / 9; background: rgb(var(--c-surface)); }
.pc__photo :deep(img) { width: 100%; height: 100%; object-fit: cover; }
.pc__text { display: flex; flex: 1; flex-direction: column; }
.pc__facts { font-size: 13px; font-weight: 500; line-height: 1.7; color: var(--accent-text); }
.pc__day { display: grid; flex: none; min-width: 54px; justify-items: center; gap: 4px; padding: 8px 10px; border: 1px solid rgb(var(--c-border)); border-radius: 12px; color: rgb(var(--c-ink)); line-height: 1.2; }
.pc__day b { font: 700 21px/1.1 var(--fd); }
.pc__day span { font-size: 12px; }
.pc--past { opacity: 0.85; }
@media (min-width: 768px) {
  .pc--wide { display: grid; grid-template-columns: 7fr 5fr; align-items: center; }
  .pc--wide .pc__photo { height: 100%; }
}
</style>
