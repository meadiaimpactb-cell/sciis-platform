<script setup lang="ts">
/**
 * Meetings: the coming ones (join link 15 minutes before, add to calendar, reschedule or cancel while allowed) and the
 * past ones waiting for feedback; earlier meetings of the council's previous process stay listed below.
 */
import type { Meeting } from '~/types/api'
import type { RequestItem } from '~/types/directory'

definePageMeta({ layout: 'portal', middleware: ['investor'] })
const { t } = useI18n()
useHead({ title: t('investor.meetings.metaTitle') })
const api = useApi()
const auth = useAuthStore()
const { data, loading, refresh } = useAsyncResource(() => (auth.isApprovedMember
  ? api.get<{ data: RequestItem[] }>('/investor/directory/requests', { status: 'accepted,scheduled,completed,no_show', per_page: 50 }).then((r) => r.data)
  : Promise.resolve([] as RequestItem[])))
const legacy = useAsyncResource(() => api.get<{ data: Meeting[] }>('/investor/meetings').then((r) => r.data).catch(() => [] as Meeting[]))
const now = Date.now()
const coming = computed(() => (data.value ?? []).filter((r) => r.status === 'accepted' || (r.status === 'scheduled' && (!r.meeting || new Date(r.meeting.ends_at ?? r.meeting.starts_at).getTime() > now - 3600_000))))
const booked = computed(() => coming.value.filter((r) => r.meeting))
const waiting = computed(() => coming.value.filter((r) => !r.meeting))
const past = computed(() => (data.value ?? []).filter((r) => !coming.value.includes(r)))
const replace = (r: RequestItem) => { const i = data.value?.findIndex((x) => x.id === r.id) ?? -1; if (data.value && i >= 0) data.value[i] = r }
</script>

<template>
  <div>
    <PageHeader :title="$t('investor.meetings.title')" :sub="$t('iw.meetings.sub')" />
    <MemberGate>
      <div v-if="loading && !data" class="h-48 animate-pulse rounded-3xl bg-field" />
      <template v-else>
        <h2 class="font-display text-xl font-bold text-ink">{{ $t('iw.meetings.coming') }}</h2>
        <div v-if="booked.length" class="mt-4 grid gap-5 lg:grid-cols-2"><RequestMeetingCard v-for="r in booked" :key="r.id" :item="r" side="investor" @update="replace" /></div>
        <div v-if="waiting.length" class="mt-4 grid gap-4 lg:grid-cols-2">
          <div v-for="r in waiting" :key="r.id" class="card flex flex-wrap items-center gap-4 p-5">
            <ListingLogo :src="r.listing.logo_url" :name="r.listing.name" :size="44" />
            <div class="min-w-0" style="flex: 1 1 200px"><p class="font-semibold text-ink">{{ r.listing.name }}</p><p class="text-sm text-muted">{{ $t('iw.meetings.toSchedule') }}</p></div>
            <AppButton size="sm" :to="$localePath({ path: '/app/investor/requests', query: { id: r.id } })">{{ $t('iw.meetings.pick') }}</AppButton>
          </div>
        </div>
        <p v-else class="mt-3 text-t2">{{ $t('iw.meetings.none') }}</p>
        <h2 class="mt-10 font-display text-xl font-bold text-ink">{{ $t('iw.meetings.past') }}</h2>
        <div v-if="past.length" class="mt-4 space-y-5">
          <SectionCard v-for="r in past" :key="r.id" :title="r.listing.name" :sub="r.status_label">
            <RequestFeedbackForm v-if="r.can.feedback" :item="r" side="investor" @update="(x: RequestItem) => { replace(x); refresh() }" />
            <p v-else-if="r.feedback.mine" class="text-t2">{{ $t('iw.meetings.feedbackDone', { outcome: r.feedback.mine.outcome.label }) }}</p>
            <NuxtLink :to="$localePath({ path: '/app/investor/requests', query: { id: r.id } })" class="link mt-3 inline-block text-sm">{{ $t('iw.meetings.details') }}</NuxtLink>
          </SectionCard>
        </div>
        <p v-else class="mt-3 text-t2">{{ $t('iw.meetings.nonePast') }}</p>
      </template>
    </MemberGate>
    <section v-if="legacy.data.value?.length" class="mt-12">
      <h2 class="font-display text-xl font-bold text-ink">{{ $t('iw.meetings.legacy') }}</h2>
      <MeetingList class="mt-4" :meetings="legacy.data.value" @changed="legacy.refresh" />
    </section>
  </div>
</template>
