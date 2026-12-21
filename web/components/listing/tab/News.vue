<script setup lang="ts">
import type { NewsTab } from '~/types/directory'

const props = defineProps<{ data: NewsTab }>()
const type = ref('')
const year = ref('')
const types = computed(() => props.data.types.map((k) => ({ key: k, label: props.data.items.find((i) => i.type === k)?.type_label ?? k })))
const items = computed(() => props.data.items.filter((i) => (!type.value || i.type === type.value) && (!year.value || (i.published_on ?? '').startsWith(year.value))))
</script>

<template>
  <div>
    <EmptyState v-if="!data.items.length" icon="file" :title="$t('directory.news.none')" />
    <template v-else>
      <div class="mb-5 flex flex-wrap items-center gap-2" role="group" :aria-label="$t('directory.news.filter')">
        <button type="button" class="chip" :class="!type && 'chip-active'" :aria-pressed="!type" @click="type = ''">{{ $t('common.all') }}</button>
        <button v-for="x in types" :key="x.key" type="button" class="chip" :class="type === x.key && 'chip-active'" :aria-pressed="type === x.key" @click="type = x.key">{{ x.label }}</button>
        <select v-if="data.years.length > 1" v-model="year" class="input !h-10 !w-auto !py-0 num" :aria-label="$t('directory.news.year')"><option value="">{{ $t('directory.news.allYears') }}</option><option v-for="y in data.years" :key="y" :value="String(y)">{{ y }}</option></select>
      </div>
      <ListingNewsList v-if="items.length" :items="items" />
      <p v-else class="text-muted">{{ $t('common.noResults') }}</p>
    </template>
  </div>
</template>
