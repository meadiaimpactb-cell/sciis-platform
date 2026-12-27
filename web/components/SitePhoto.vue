<script setup lang="ts">
/**
 * UX v4 — a photograph that fills its frame: one of the platform's default photos (`name`, utils/sitePhotos.ts) or a
 * CMS image (`image`, e.g. a page photo uploaded in admin → content), which wins when present. Responsive srcset for
 * the defaults, lazy unless `priority`, object-fit cover around the photo's focal point.
 */
import type { ContentImage } from '~/types/api'
import type { SitePhotoName } from '~/utils/sitePhotos'

const props = withDefaults(
  defineProps<{ name?: SitePhotoName; image?: ContentImage | null; alt?: string; sizes?: string; priority?: boolean }>(),
  { sizes: '(min-width: 1024px) 50vw, 100vw', priority: false },
)
const { t, locale } = useI18n()
const camel = (s: string) => s.replace(/-(\w)/g, (_, c: string) => c.toUpperCase())
const meta = computed(() => (props.name ? SITE_PHOTOS[props.name] : null))
const cms = computed(() => (props.image?.url ? props.image : null))
const url = computed(() => cms.value?.url ?? (props.name ? sitePhotoSrc(props.name) : ''))
const srcset = computed(() => (!cms.value && props.name ? sitePhotoSrcset(props.name) : undefined))
const altText = computed(() => {
  if (props.alt != null) return props.alt
  if (cms.value) return (locale.value === 'en' && cms.value.alt_en ? cms.value.alt_en : cms.value.alt_ar) || ''
  return props.name ? t(`photos.${camel(props.name)}`) : ''
})
</script>

<template>
  <img
    :src="url" :srcset="srcset" :sizes="srcset ? sizes : undefined" :alt="altText"
    :width="cms?.width ?? meta?.w ?? 1600" :height="cms?.height ?? meta?.h ?? 1066"
    :loading="priority ? 'eager' : 'lazy'" :fetchpriority="priority ? 'high' : 'low'" decoding="async"
    :data-default="cms && name ? sitePhotoSrc(name) : undefined" class="block h-full w-full object-cover" :style="{ objectPosition: cms ? undefined : meta?.pos }"
  >
</template>
