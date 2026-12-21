<script setup lang="ts">
/** Impact of the companies and opportunities the investor is connected with: totals, then each one's indicator cards. */
import type { DirIndicator } from '~/types/directory'

definePageMeta({ layout: 'portal', middleware: ['investor'] })
const { t } = useI18n()
useHead({ title: t('iw.impact.title') })
const api = useApi()
const auth = useAuthStore()
type Item = { listing: { id: string, type: string, name: string, path: string | null, logo_url: string | null }, indicators: DirIndicator[] | { locked: true }, beneficiaries: string | null | { locked: true }, sdgs: { key: string, label: string }[] }
type Impact = { items: Item[], totals: { projects: number, indicators: number, on_track: number, connections: number }, year: number }
const { data, loading } = useAsyncResource(() => (auth.isApprovedMember ? api.get<{ data: Impact }>('/investor/impact').then((r) => r.data) : Promise.resolve(null)))
const list = (i: Item) => (Array.isArray(i.indicators) ? i.indicators : [])
</script>

<template>
  <div>
    <PageHeader :title="$t('iw.impact.title')" :sub="$t('iw.impact.sub')" />
    <MemberGate>
      <div v-if="loading && !data" class="h-48 animate-pulse rounded-3xl bg-field" />
      <template v-else-if="data">
        <dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
          <div v-for="k in (['projects', 'indicators', 'on_track', 'connections'] as const)" :key="k" class="kpi !flex-col-reverse justify-end"><dt class="kpi__l">{{ $t(`iw.impact.totals.${k}`) }}</dt><dd class="kpi__n"><span class="num">{{ data.totals[k] }}</span></dd></div>
        </dl>
        <div v-if="data.items.length" class="mt-8 space-y-6">
          <SectionCard v-for="i in data.items" :key="i.listing.id" :title="i.listing.name">
            <div v-if="list(i).length" class="grid gap-4 md:grid-cols-2"><ListingIndicator v-for="(ind, n) in list(i)" :key="n" :value="ind" /></div>
            <p v-else class="text-t2">{{ $t('iw.impact.noIndicators') }}</p>
            <NuxtLink v-if="i.listing.path" :to="$localePath(`${i.listing.path}?tab=impact`)" class="link mt-4 inline-block text-sm">{{ $t('iw.impact.open') }}</NuxtLink>
          </SectionCard>
        </div>
        <EmptyState v-else class="mt-8" :title="$t('iw.impact.empty')" :text="$t('iw.impact.emptyText')" />
        <SectionCard class="mt-8" :title="$t('iw.impact.reports')"><p class="text-t2">{{ $t('iw.impact.reportsText') }}</p><AppButton to="/app/investor/portfolio" variant="secondary" class="mt-4">{{ $t('iw.impact.reportsCta') }}</AppButton></SectionCard>
      </template>
    </MemberGate>
  </div>
</template>
