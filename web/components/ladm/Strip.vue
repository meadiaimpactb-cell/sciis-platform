<script setup lang="ts">
/** Dashboard line of the directory: what waits for this staff member, each figure opening its list. */
import type { AdminListingCounts } from '~/types/directory'

const api = useApi()
const auth = useAuthStore()
const { number } = useFormat()
const listings = ref<AdminListingCounts | null>(null)
const requests = ref<{ in_review: number, introductions: number } | null>(null)
onMounted(() => {
  if (auth.canAny('teasers.approve')) void api.get<{ meta: { counts: AdminListingCounts } }>('/admin/listings', { per_page: 1 }).then((r) => { listings.value = r.meta.counts }).catch(() => {})
  if (auth.canAny('nominations.manage')) void api.get<{ meta: { counts: { in_review: number, introductions: number } } }>('/admin/listing-requests', { per_page: 1 }).then((r) => { requests.value = r.meta.counts }).catch(() => {})
})
</script>

<template>
  <section v-if="listings || requests">
    <h2 class="card-title mb-3">{{ $t('ladm.strip.title') }}</h2>
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
      <template v-if="listings">
        <StatCard :label="$t('ladm.list.kpi.review')" :value="number(listings.in_review)" :tone="listings.in_review ? 'warning' : 'default'" icon="folder" to="/app/admin/listings?state=in_review" />
        <StatCard :label="$t('ladm.list.kpi.updates')" :value="number(listings.updates)" tone="sky" icon="message" to="/app/admin/listings?tab=updates" />
      </template>
      <template v-if="requests">
        <StatCard :label="$t('ladm.req.kpi.review')" :value="number(requests.in_review)" :tone="requests.in_review ? 'warning' : 'default'" icon="inbox" to="/app/admin/listing-requests" />
        <StatCard :label="$t('ladm.req.kpi.introductions')" :value="number(requests.introductions)" tone="teal" icon="users" to="/app/admin/listing-requests?tab=introductions" />
      </template>
    </div>
  </section>
</template>
