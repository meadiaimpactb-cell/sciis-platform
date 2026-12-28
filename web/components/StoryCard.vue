<script setup lang="ts">
/** Impact story card (CMS `stories`): cover (or an illustrative photo of its field), sector, title, summary, beneficiaries + impact metric. */
import type { ContentItem } from '~/types/api'
import type { SitePhotoName } from '~/utils/sitePhotos'

const props = withDefaults(defineProps<{ story: ContentItem; headingLevel?: 'h2' | 'h3' }>(), { headingLevel: 'h3' })
const { number } = useFormat()
const { alt, title, body } = useContentText()
const cover = computed(() => props.story.meta?.cover ?? null)
const logo = computed(() => props.story.meta?.logo ?? null)
const STORY_PHOTOS: SitePhotoName[] = ['impact-livelihood', 'impact-education', 'impact-solar']
const photo = computed(() => { const p = listingPhoto({ slug: props.story.slug }); return p === 'planning' ? STORY_PHOTOS[props.story.slug.length % 3]! : p })
const summary = computed(() => cmsExcerpt(body(props.story), 220))
</script>

<template>
  <article :id="story.slug" class="flex flex-col scroll-mt-24">
    <div class="relative">
      <div class="pframe-card aspect-[3/2] w-full overflow-hidden rounded-[14px]">
        <img v-if="cover?.url" :src="cover.url" :alt="alt(cover, title(story))" :width="cover.width ?? 1200" :height="cover.height ?? 675" loading="lazy" decoding="async" class="h-full w-full object-cover bg-surface">
        <SitePhoto v-else :name="photo" alt="" sizes="(min-width: 1024px) 400px, 100vw" />
      </div>
      <span v-if="logo?.url" data-theme="light" class="absolute bottom-3 start-3 h-12 w-12 rounded-xl bg-surface shadow-card p-1.5 flex items-center justify-center">
        <img :src="logo.url" :alt="alt(logo, title(story))" :width="logo.width ?? 96" :height="logo.height ?? 96" loading="lazy" decoding="async" class="max-h-full max-w-full object-contain">
      </span>
    </div>
    <div class="flex flex-1 flex-col pt-4">
      <p v-if="story.sector" class="text-xs font-medium text-teal-text">{{ story.sector }}</p>
      <component :is="headingLevel" class="card-title mt-1.5">{{ title(story) }}</component>
      <p v-if="summary" class="mt-2 text-sm text-muted leading-7 line-clamp-4">{{ summary }}</p>
      <dl v-if="story.beneficiaries != null || story.impact_metric" class="mt-4 grid grid-cols-2 gap-3 border-t border-border pt-4 text-sm">
        <div v-if="story.beneficiaries != null">
          <dt class="text-xs text-muted">{{ $t('stories.beneficiaries') }}</dt>
          <dd class="mt-0.5 font-display text-lg font-bold num text-accent-text">{{ number(story.beneficiaries, { maximumFractionDigits: 0 }) }}</dd>
        </div>
        <div v-if="story.impact_metric" :class="story.beneficiaries == null && 'col-span-2'">
          <dt class="text-xs text-muted">{{ $t('stories.impact') }}</dt>
          <dd class="mt-0.5 font-medium leading-6 text-ink">{{ story.impact_metric }}</dd>
        </div>
      </dl>
      <a v-if="story.link_url && $btn('stories.read')" :href="story.link_url" target="_blank" rel="noopener" class="mt-4 w-fit text-sm font-medium link">{{ $t('common.readMore') }}<span class="sr-only">: {{ title(story) }} {{ $t('stories.newTab') }}</span></a>
    </div>
  </article>
</template>
