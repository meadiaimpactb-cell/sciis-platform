<script setup lang="ts">
/** Address with a map. The map comes from OpenStreetMap, so it is loaded only when the reader asks for it. */
import type { GeoPoint } from '~/types/directory'

const props = defineProps<{ point: GeoPoint }>()
const show = ref(false)
const has = computed(() => props.point.lat != null && props.point.lng != null)
const src = computed(() => {
  const { lat, lng } = props.point as { lat: number, lng: number }
  const d = 0.012
  return `https://www.openstreetmap.org/export/embed.html?bbox=${lng - d}%2C${lat - d}%2C${lng + d}%2C${lat + d}&layer=mapnik&marker=${lat}%2C${lng}`
})
const link = computed(() => `https://www.google.com/maps/search/?api=1&query=${props.point.lat},${props.point.lng}`)
</script>

<template>
  <div class="overflow-hidden rounded-3xl border border-border bg-surface">
    <div v-if="has" class="relative h-64 bg-navy-50">
      <iframe v-if="show" :src="src" class="h-full w-full border-0" loading="lazy" referrerpolicy="no-referrer" :title="$t('directory.map.title')" />
      <div v-else class="grid h-full place-items-center p-6 text-center">
        <div><UiIcon name="M12 21s7-6.500 7-12a7 7 0 10-14 0c0 5.500 7 12 7 12zM12 11.500a2.500 2.500 0 100-5 2.500 2.500 0 000 5z" class="mx-auto !h-10 !w-10 text-accent-text" /><AppButton class="mt-3" size="sm" variant="secondary" @click="show = true">{{ $t('directory.map.show') }}</AppButton><p class="mt-2 text-xs text-muted">{{ $t('directory.map.note') }}</p></div>
      </div>
    </div>
    <p class="flex flex-wrap items-center justify-between gap-3 p-5 text-ink">{{ point.text }}<a v-if="has" :href="link" target="_blank" rel="noopener" class="link text-sm">{{ $t('directory.map.open') }}</a></p>
  </div>
</template>
