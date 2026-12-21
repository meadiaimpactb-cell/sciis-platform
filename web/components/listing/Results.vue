<script setup lang="ts">
/** Results of a directory: loading, error with retry, empty with a next step, cards / table / rows, and paging. */
import type { ListingList } from '~/composables/useListingList'

const props = defineProps<{ list: ListingList }>()
const l = props.list
const view = computed(() => l.query.value.view)
// the first page without filters opens with one listing in full
const lead = computed(() => (l.activeCount.value === 0 && !view.value && (l.meta.value?.current_page ?? 1) === 1 && l.cards.value.length > 3 ? l.cards.value[0]! : null))
const rest = computed(() => (lead.value ? l.cards.value.slice(1) : l.cards.value))
const top = ref<HTMLElement | null>(null)
const page = async (n: number) => {
  await l.set({ page: n > 1 ? String(n) : null })
  top.value?.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
}
</script>

<template>
  <div ref="top" class="scroll-mt-28">
    <p v-if="!l.bare.value" class="mb-4 text-sm text-muted" role="status" aria-live="polite"><template v-if="!l.loading.value && !l.error.value">{{ $t('directory.results', { n: l.meta.value?.total ?? 0 }, l.meta.value?.total ?? 0) }}</template><template v-else-if="l.loading.value">{{ $t('components.results.searching') }}</template></p>
    <EmptyState v-if="l.error.value" icon="alert" :title="$t('directory.error.title')" :text="$t('directory.error.text')"><AppButton @click="l.refresh()">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <div v-else-if="l.loading.value && !l.cards.value.length" class="lgrid"><ListingCardSkeleton :count="6" /></div>
    <template v-else-if="l.cards.value.length">
      <div :class="l.loading.value && 'opacity-60 transition-opacity'">
        <template v-if="l.kind === 'startups' && view === 'table'">
          <div class="hidden md:block"><ListingStartupTable :list="l" /></div>
          <div class="lgrid md:hidden"><ListingStartupCard v-for="i in l.cards.value" :key="i.id" :item="i" /></div>
        </template>
        <div v-else-if="view === 'rows'" class="grid gap-4"><ListingOpportunityCard v-for="i in l.cards.value" :key="i.id" :item="i" variant="row" /></div>
        <template v-else><ListingSpotlight v-if="lead" :item="lead" class="mb-14" /><div class="lgrid"><ListingCard v-for="i in rest" :key="i.id" :item="i" /></div></template>
      </div>
      <p class="fin-note mt-10">{{ $t('home.disclaimer') }} {{ $t('directory.illustrativeNote') }}</p>
      <Pagination v-if="l.meta.value" class="mt-6" :page="l.meta.value.current_page" :last-page="l.meta.value.last_page" :total="l.meta.value.total" @update:page="page" />
    </template>
    <slot v-else name="empty"><EmptyState v-if="l.bare.value" icon="shield" :title="$t(`directory.soon.${l.kind}.title`)" :text="$t(`directory.soon.${l.kind}.text`)"><ListingSubscribe :type="l.kind === 'startups' ? 'startup' : 'opportunity'" /></EmptyState><EmptyState v-else icon="search" :title="$t('directory.empty.title')" :text="$t('directory.empty.text')"><AppButton v-if="l.activeCount.value" variant="secondary" @click="l.clear()">{{ $t('directory.filter.clear') }}</AppButton></EmptyState></slot>
  </div>
</template>
