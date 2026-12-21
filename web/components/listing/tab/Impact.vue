<script setup lang="ts">
import type { ImpactSection } from '~/types/directory'

defineProps<{ data: ImpactSection }>()
const emit = defineEmits<{ request: [], documents: [] }>()
</script>

<template>
  <div class="space-y-8">
    <ListingSection :title="$t('directory.impact.title')" :meta="data.meta">
      <ListingGated :value="data.indicators" shape="cards" @request="emit('request')">
        <template #default="{ value }"><div class="grid gap-5" :class="value.length > 1 && 'md:grid-cols-2'"><ListingIndicator v-for="(x, i) in value" :key="i" :value="x" :verified="data.meta.verified" /></div></template>
        <template #empty><p class="text-muted">{{ $t('directory.impact.none') }}</p></template>
      </ListingGated>
    </ListingSection>
    <ListingGated :value="data.beneficiaries" @request="emit('request')"><template #default="{ value }"><div class="tcols"><section><h3>{{ $t('directory.impact.beneficiaries') }}</h3><p>{{ value }}</p></section></div></template></ListingGated>
    <div v-if="data.impact_areas.length || data.vision_tags.length || data.sdgs.length" class="grid gap-6 md:grid-cols-3">
      <section v-if="data.impact_areas.length"><h3 class="text-sm font-semibold text-ink">{{ $t('directory.impact.areas') }}</h3><ul class="mt-2 flex flex-wrap gap-2"><li v-for="a in data.impact_areas" :key="a.key" class="chip !cursor-default">{{ a.label }}</li></ul></section>
      <section v-if="data.vision_tags.length"><h3 class="text-sm font-semibold text-ink"><Term k="vision2030">{{ $t('directory.impact.vision') }}</Term></h3><ul class="mt-2 flex flex-wrap gap-2"><li v-for="v in data.vision_tags" :key="v" class="chip !cursor-default">{{ v }}</li></ul></section>
      <section v-if="data.sdgs.length"><h3 class="text-sm font-semibold text-ink"><Term k="sdgs">{{ $t('directory.impact.sdgs') }}</Term></h3><ul class="mt-2 flex flex-wrap gap-2"><li v-for="s in data.sdgs" :key="s.key" class="chip !cursor-default num">{{ s.label }}</li></ul></section>
    </div>
    <p class="text-sm text-muted">{{ $t('directory.impact.reports') }} <button type="button" class="link" @click="emit('documents')">{{ $t('directory.tabs.documents') }}</button></p>
  </div>
</template>
