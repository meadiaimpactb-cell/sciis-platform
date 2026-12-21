<script setup lang="ts">
/** The pending version of the profile as a visitor, an affiliate or a partner will see it (nothing is published). */
import type { ListingProfile } from '~/types/directory'

type As = 'visitor' | 'affiliate' | 'partner'
const props = defineProps<{ type: 'startup' | 'opportunity', base?: string }>()
const as = defineModel<As>('as', { required: true })
const emit = defineEmits<{ close: [] }>()
const api = useApi()
const company = useCompany()
const path = (sub: string) => (props.base ? `${props.base}${sub}` : company.path(sub))
const { t } = useI18n()
type Preview = ListingProfile & { preview: { as: string, tabs: Record<string, never> } }
const data = ref<Preview | null>(null)
const failed = ref(false)
const load = async () => {
  data.value = null
  failed.value = false
  try { data.value = (await api.get<{ data: Preview }>(path('/preview'), { as: as.value })).data } catch { failed.value = true }
}
watch(as, load, { immediate: true })
const TABS = ['overview', 'funding', 'results', 'ask', 'impact', 'team', 'news', 'contact'] as const
const tab = ref<(typeof TABS)[number]>('overview')
const tabs = computed(() => TABS.map((k) => ({ key: k, label: t(`directory.tabs.${k}`) })))
const roles = computed(() => (['visitor', 'affiliate', 'partner'] as As[]).map((k) => ({ key: k, label: t(`ws.preview.as.${k}`) })))
const tabData = (k: string) => data.value?.preview.tabs[k] ?? null
</script>

<template>
  <Modal open size="lg" :title="$t('ws.preview.title')" @close="emit('close')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <Tabs :tabs="roles" :model-value="as" variant="pills" @update:model-value="(k) => (as = k as As)" />
      <StateChip tone="wait" icon="eye">{{ $t('ws.preview.notPublished') }}</StateChip>
    </div>
    <EmptyState v-if="failed" icon="alert" :title="$t('directory.error.title')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <div v-else-if="!data" class="space-y-3" aria-busy="true"><span class="skeleton block h-32 rounded-3xl" /><span class="skeleton block h-64 rounded-3xl" /></div>
    <div v-else class="-mx-5 overflow-hidden rounded-3xl border border-border sm:mx-0">
      <ListingProfileHead :item="data" :crumbs="[]" />
      <div class="space-y-8 p-5">
        <template v-if="props.type === 'startup'">
          <Tabs :tabs="tabs" :model-value="tab" @update:model-value="(k) => (tab = k as typeof tab)" />
          <ListingTabOverview v-if="tab === 'overview'" :item="data" />
          <ListingTabAsk v-else-if="tab === 'ask'" :data="data.ask" :item="data" />
          <ListingTabFunding v-else-if="tab === 'funding' && tabData('funding')" :data="tabData('funding')!" />
          <ListingTabResults v-else-if="tab === 'results' && tabData('results')" :data="tabData('results')!" />
          <ListingTabImpact v-else-if="tab === 'impact' && tabData('impact')" :data="tabData('impact')!" />
          <ListingTabTeam v-else-if="tab === 'team' && tabData('team')" :data="tabData('team')!" />
          <ListingTabNews v-else-if="tab === 'news' && tabData('news')" :data="tabData('news')!" />
          <ListingTabContact v-else-if="tab === 'contact' && tabData('contact')" :data="tabData('contact')!" :item="data" />
          <p v-else class="text-muted">{{ $t('ws.preview.empty') }}</p>
        </template>
        <template v-else>
          <ListingTabOverview :item="data" single />
          <ListingSection v-if="data.fact_sheet" :title="$t('directory.facts.title', { v: data.category?.label ?? '' })" :meta="data.fact_sheet.meta"><ListingFacts :sheet="data.fact_sheet" /></ListingSection>
          <ListingTabImpact v-if="data.impact_section" :data="data.impact_section" />
        </template>
        <ListingActionPanel :item="data" />
      </div>
    </div>
  </Modal>
</template>
