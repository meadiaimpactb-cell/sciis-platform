<script setup lang="ts">
/**
 * Cover of a listing: the entity's own photo, or a photo of its field from the platform's library. `note` adds the line
 * that says a library photo is illustrative, so nobody takes it for a picture of the asset itself.
 */
import type { ListingCard } from '~/types/directory'

const props = withDefaults(defineProps<{ item: Pick<ListingCard, 'cover_url' | 'category' | 'slug' | 'sector'>, sizes?: string, eager?: boolean, note?: boolean }>(), { sizes: '(min-width: 1024px) 400px, (min-width: 640px) 50vw, 100vw', eager: false, note: false })
const failed = ref(false)
const own = computed(() => !!props.item.cover_url && !failed.value)
</script>

<template>
  <span class="cover">
    <img v-if="own" :src="item.cover_url!" alt="" :loading="eager ? 'eager' : 'lazy'" decoding="async" width="640" height="426" @error="failed = true">
    <SitePhoto v-else :name="listingPhoto(item)" alt="" :sizes="sizes" :priority="eager" />
    <span v-if="note && !own" class="cover__note">{{ $t('directory.illustrative') }}</span>
  </span>
</template>

<style scoped>
.cover { position: relative; display: block; overflow: hidden; background: rgb(var(--c-navy-50)); aspect-ratio: 3 / 2; }
.cover :deep(img) { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
.cover__note { position: absolute; inset-inline-start: 14px; bottom: 12px; padding: 3px 12px; border-radius: 999px; font-size: 0.8125rem; line-height: 1.4rem; color: #fff; background: rgb(24 36 85 / 0.85); }
/* inside a frame (theme-site.css) the photograph begins further in, and the note with it */
[data-frame] .cover.pframe .cover__note, [data-frame-cards] .cover.pframe-card .cover__note { inset-inline-start: 20px; bottom: 18px; }
</style>
