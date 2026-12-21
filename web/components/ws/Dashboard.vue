<script setup lang="ts">
/**
 * Company dashboard: where the application stands (the nine states of the council's process), how complete the profile
 * is, what to do next, requests waiting for an answer, the next meeting, and how the profile is read.
 */
import type { OpportunityStatus } from '~/types/enums'
import type { WsDashboard, WsListing } from '~/types/directory'
import { shownState } from '~/utils/wsFields'

const props = defineProps<{ listing: WsListing }>()
const api = useApi()
const { path } = useCompany()
const { number } = useFormat()
const { data, loading, error, refresh } = useAsyncResource(() => api.get<{ data: WsDashboard }>(path('/dashboard')).then((r) => r.data))
watch(() => props.listing.id, () => refresh())
const base = computed(() => `/app/${props.listing.workspace}`)
const delta = computed(() => {
  const v = data.value?.views
  if (!v || !v.last_month) return null
  return Math.round(((v.this_month - v.last_month) / v.last_month) * 100)
})
const STATE_TONE = { none: 'off', draft: 'off', in_review: 'wait', changes_requested: 'bad', published: 'ok' } as const
const hours = (h: number | null) => (h == null ? '—' : h < 24 ? `${number(Math.round(h))}` : `${number(Math.round(h / 24))}`)
</script>

<template>
  <div v-if="error && !data"><EmptyState icon="alert" :title="$t('directory.error.title')" :text="$t('directory.error.text')"><AppButton @click="refresh()">{{ $t('common.tryAgain') }}</AppButton></EmptyState></div>
  <div v-else-if="loading && !data" class="space-y-4" aria-busy="true"><span class="skeleton block h-36 rounded-3xl" /><div class="grid gap-4 sm:grid-cols-4"><span v-for="i in 4" :key="i" class="skeleton h-28 rounded-3xl" /></div></div>
  <div v-else-if="data" class="space-y-6">
    <SectionCard :title="$t('ws.dash.application')" :sub="$t('ws.dash.applicationLead')">
      <template #actions><AppButton size="sm" variant="outline" :to="`/app/entrepreneur/opportunities/${data.listing.application.id}`">{{ $t('ws.dash.openApplication') }}</AppButton></template>
      <p class="mb-4 text-sm text-muted"><bdi v-if="data.listing.application.reference_no" class="num">{{ data.listing.application.reference_no }}</bdi><template v-if="data.listing.application.reference_no"><i class="sep" aria-hidden="true" /></template>{{ data.listing.application.status_label }}</p>
      <StatusStrip :status="data.listing.application.status as OpportunityStatus" />
      <dl class="mt-5 grid gap-3 text-sm sm:grid-cols-4">
        <div v-for="k in ['screen', 'complete', 'evaluate', 'approve']" :key="k" class="rounded-2xl bg-navy-50/60 p-3"><dt class="text-muted">{{ $t(`ws.dash.times.${k}.label`) }}</dt><dd class="font-semibold text-ink">{{ $t(`ws.dash.times.${k}.value`) }}</dd></div>
      </dl>
    </SectionCard>

    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
      <NuxtLink :to="$localePath(`${base}/requests`)" class="kpi kbd-focus"><span class="kpi__n num">{{ number(data.requests.waiting) }}</span><span class="kpi__l">{{ $t('ws.dash.kpi.waiting') }}</span></NuxtLink>
      <NuxtLink :to="$localePath(`${base}/insights`)" class="kpi kbd-focus"><span class="kpi__n num">{{ number(data.views.this_month) }}</span><span class="kpi__l">{{ $t('ws.dash.kpi.views') }}<template v-if="delta !== null"><i class="sep" aria-hidden="true" /><span class="num" :class="delta >= 0 ? 'text-accent-text' : 'text-danger'">{{ delta >= 0 ? '+' : '' }}{{ delta }}%</span></template></span></NuxtLink>
      <div class="kpi"><span class="kpi__n num">{{ hours(data.response.median_hours) }}</span><span class="kpi__l">{{ data.response.median_hours != null && data.response.median_hours >= 24 ? $t('ws.dash.kpi.speedDays') : $t('ws.dash.kpi.speedHours') }}</span></div>
      <div class="kpi"><span class="kpi__n num">{{ data.response.answered_rate == null ? '—' : `${data.response.answered_rate}%` }}</span><span class="kpi__l">{{ $t('ws.dash.kpi.answered') }}</span></div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
      <SectionCard :title="$t('ws.dash.tasks')" class="lg:col-span-2">
        <p v-if="!data.tasks.length" class="text-t2">{{ $t('ws.dash.noTasks') }}</p>
        <ul v-else class="divide-y divide-border">
          <li v-for="tk in data.tasks" :key="tk.key" class="flex flex-wrap items-center gap-3 py-3">
            <span class="tile tile-teal !h-9 !w-9" aria-hidden="true"><UiIcon :name="tk.key === 'answer_requests' ? 'inbox' : tk.key === 'upload_deck' ? 'file' : tk.key === 'publish_availability' || tk.key === 'give_feedback' ? 'calendar' : 'check'" /></span>
            <span class="min-w-0 flex-1 font-medium text-ink">{{ tk.label }}<span v-if="tk.count" class="num ms-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800">{{ tk.count }}</span></span>
            <AppButton size="sm" variant="secondary" :to="tk.to">{{ $t('ws.dash.do') }}</AppButton>
          </li>
        </ul>
      </SectionCard>
      <SectionCard :title="$t('ws.dash.profile')">
        <div class="flex items-center gap-4">
          <CompletionRing :percent="data.listing.completeness.percent" :size="84" />
          <div class="min-w-0"><StateChip :tone="STATE_TONE[shownState(data.listing)]">{{ $t(`ws.state.${shownState(data.listing)}`) }}</StateChip><p class="mt-1 text-sm text-muted">{{ $t('ws.dash.missing', { n: data.listing.completeness.missing.length }) }}</p></div>
        </div>
        <div class="mt-4 flex flex-wrap gap-2"><AppButton size="sm" :to="`${base}/profile`">{{ $t('ws.dash.editProfile') }}</AppButton><AppButton v-if="data.listing.path" size="sm" variant="ghost" :to="data.listing.path">{{ $t('ws.openPublic') }}</AppButton></div>
      </SectionCard>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
      <SectionCard :title="$t('ws.dash.newRequests')">
        <template #actions><NuxtLink :to="$localePath(`${base}/requests`)" class="link text-sm">{{ $t('ws.dash.allRequests') }}</NuxtLink></template>
        <p v-if="!data.requests.items.length" class="text-t2">{{ $t('ws.dash.noRequests') }}</p>
        <ul v-else class="space-y-3">
          <li v-for="r in data.requests.items" :key="r.id">
            <NuxtLink :to="$localePath({ path: `${base}/requests`, query: { id: r.id } })" class="block rounded-2xl border border-border p-4 transition hover:border-accent kbd-focus">
              <span class="flex flex-wrap items-center justify-between gap-2"><span class="font-semibold text-ink">{{ r.type_label }}</span><WsExpiry :at="r.expires_at" /></span>
              <RequestSummary class="mt-3" :summary="r.investor?.summary ?? null" plain />
            </NuxtLink>
          </li>
        </ul>
      </SectionCard>
      <SectionCard :title="$t('ws.dash.nextMeeting')">
        <RequestMeetingCard v-if="data.next_meeting?.meeting" :item="data.next_meeting" side="company" compact @update="refresh()" />
        <p v-else class="text-t2">{{ $t('ws.dash.noMeeting') }}</p>
        <NuxtLink :to="$localePath(`${base}/meetings`)" class="link mt-4 inline-block text-sm">{{ $t('ws.dash.availability') }}</NuxtLink>
      </SectionCard>
    </div>
    <Disclaimer variant="box" />
  </div>
</template>
