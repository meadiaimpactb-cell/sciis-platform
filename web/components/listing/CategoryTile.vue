<script setup lang="ts">
/** Category door: a photo of the field, its name, open opportunities and the lowest minimum ticket (what the field covers while it has none). */
import type { CategorySummary } from '~/types/directory'

/** `door`: the tall form used on the home page, where the four fields stand side by side like doorways. */
defineProps<{ item: CategorySummary, eager?: boolean, door?: boolean }>()
</script>

<template>
  <NuxtLink :to="$localePath(`/opportunities/${item.slug}`)" class="ctile kbd-focus" :class="door && 'ctile--door'">
    <span class="ctile__photo pframe-card"><SitePhoto :name="CATEGORY_PHOTOS[item.key] ?? 'planning'" alt="" sizes="(min-width: 1024px) 290px, 50vw" :priority="eager" /></span>
    <span class="ctile__name"><ListingCategoryIcon :category="item.key" size="sm" />{{ $t(`directory.category.${item.key}.title`) }}</span>
    <span class="ctile__facts">{{ item.open_count ? $t('directory.openCount', { n: item.open_count }, item.open_count) : $t(`directory.category.${item.key}.text`) }}</span>
    <span v-if="item.lowest_ticket != null" class="ctile__facts">{{ $t('directory.fromTicket') }} <Money :value="item.lowest_ticket" class="ctile__money" /></span>
  </NuxtLink>
</template>

<style scoped>
.ctile { display: flex; flex-direction: column; border-radius: 14px; }
.ctile__photo { display: block; overflow: hidden; aspect-ratio: 4 / 3; border-radius: 14px; background: rgb(var(--c-navy-50)); }
.ctile--door .ctile__photo { --pf-r: 18px; aspect-ratio: 3 / 4; border-radius: 18px; }
.ctile__photo :deep(img) { width: 100%; height: 100%; object-fit: cover; transition: transform 600ms cubic-bezier(0.22, 1, 0.36, 1); }
.ctile:hover .ctile__photo :deep(img) { transform: scale(1.035); }
.ctile__name { display: flex; align-items: center; gap: 8px; margin-top: 14px; font: 700 1.0625rem/1.6 var(--fd); color: rgb(var(--c-ink)); }
.ctile:hover .ctile__name { color: rgb(var(--c-teal-700)); }
.ctile__facts { font-size: 0.875rem; line-height: 1.5rem; color: rgb(var(--c-muted)); }
.ctile__money { font-weight: 600; color: rgb(var(--c-ink)); }
@media (prefers-reduced-motion: reduce) { .ctile:hover .ctile__photo :deep(img) { transform: none; } }
</style>
