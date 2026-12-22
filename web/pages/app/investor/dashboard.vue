<script setup lang="ts">
/**
 * Investor dashboard (council specification). Before approval: where the file stands (four states), what is missing,
 * when to expect an answer and whom to contact. After approval: the welcome with the seat, «مرشّح لك» with the
 * reasons, open requests, the next meeting, saved items, impact at a glance, member events and — for partners — the
 * relationship manager. Data: GET /investor/home.
 */
import type { InvestorHome } from '~/types/directory'

definePageMeta({ layout: 'portal', middleware: ['investor'] })
const { t } = useI18n()
const { moduleOpen } = usePlatformContact()
useHead({ title: t('investor.dashboard.metaTitle') })
const api = useApi()
const auth = useAuthStore()
const tax = useTaxonomyStore()
await tax.load().catch(() => {})
const { date, dateTime } = useFormat()
const { data, loading, refresh } = useAsyncResource(() => api.get<{ data: InvestorHome }>('/investor/home').then((r) => r.data))
const m = computed(() => data.value?.membership)
const approved = computed(() => !!m.value?.approved)
const first = computed(() => (auth.me?.name ?? '').split(' ')[0])
const canSubmit = computed(() => ['registered', 'needs_completion'].includes(m.value?.status ?? ''))
const STATES = ['account', 'profile', 'review', 'approved'] as const
const stateIndex = computed(() => {
  const s = m.value?.status
  if (s === 'approved') return 3
  if (s === 'under_review' || s === 'submitted') return 2
  return (data.value?.profile.percent ?? 0) >= (data.value?.profile.required ?? 80) ? 1 : 1
})
/** Missing profile items (API keys) → their label and the wizard step that asks for them. */
const MISSING: Record<string, [string, number]> = {
  sectors: ['iw.profile.steps.sectors', 0], investment_range: ['iw.profile.steps.amount', 1], stages: ['iw.profile.steps.stage', 2], risk_appetite: ['auth.register.riskAppetite', 2],
  regions: ['auth.register.regions', 3], investment_types: ['iw.profile.instruments', 3], country: ['auth.register.country', 4], city: ['auth.register.city', 4],
  job_title: ['auth.register.jobTitle', 4], experience_years: ['auth.register.experienceYears', 4], experience_desc: ['auth.register.experienceDesc', 4],
  prior_investments_count: ['auth.register.priorInvestmentsCount', 4], preferred_contact: ['auth.register.preferredContact', 4], how_heard: ['auth.register.howHeard', 4],
  conflicts_disclosure: ['auth.register.conflicts', 4], commit_meetings: ['auth.register.commitMeetings', 4],
}
const missing = computed(() => (data.value?.profile.missing ?? []).map((k) => ({ key: k, label: MISSING[k] ? t(MISSING[k][0]) : k, step: MISSING[k]?.[1] ?? 0 })))
const stateOf = (i: number) => (i < stateIndex.value || (i === 3 && approved.value) ? 'done' : i === stateIndex.value ? 'now' : 'next')
</script>

<template>
  <div>
    <PageHeader :title="$t('iw.home.hello', { name: first })" :sub="approved ? $t('iw.home.subApproved') : $t('iw.home.subPending')">
      <span v-if="m?.tier_label" class="inline-flex items-center gap-2 rounded-full bg-teal-50 px-3 py-1 text-sm font-semibold text-accent-text"><UiIcon name="shield" />{{ m.tier_label }}<span v-if="m.is_founding_partner"><i class="sep" aria-hidden="true" />{{ $t('iw.home.founding') }}</span></span>
    </PageHeader>
    <div v-if="loading && !data" class="grid gap-5 md:grid-cols-2"><div v-for="i in 4" :key="i" class="h-40 animate-pulse rounded-3xl bg-field" /></div>

    <!-- before approval -->
    <div v-else-if="data && !approved" class="grid gap-6 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
      <SectionCard :title="$t('iw.home.trackTitle')">
        <ol class="grid gap-4 sm:grid-cols-4">
          <li v-for="(s, i) in STATES" :key="s" class="trk" :class="`trk--${stateOf(i)}`">
            <span class="trk__dot num" aria-hidden="true">{{ stateOf(i) === 'done' ? '✓' : i + 1 }}</span>
            <span class="font-semibold text-ink">{{ $t(`iw.home.states.${s}`) }}</span>
            <span v-if="s === 'profile'" class="text-sm text-muted num">{{ $t('iw.home.percent', { n: data.profile.percent }) }}</span>
            <span class="sr-only">{{ $t(`iw.home.stateLabel.${stateOf(i)}`) }}</span>
          </li>
        </ol>
        <InlineAlert v-if="m?.note" tone="warning" class="mt-6">{{ m.note }}</InlineAlert>
        <div v-if="missing.length" class="mt-6">
          <h3 class="font-semibold text-ink">{{ $t('iw.home.missing') }}</h3>
          <ul class="mt-3 flex flex-wrap gap-2"><li v-for="x in missing" :key="x.key"><NuxtLink :to="$localePath({ path: '/app/investor/profile', query: { step: x.step + 1 } })" class="rounded-full kbd-focus"><StateChip tone="wait" icon="alert">{{ x.label }}</StateChip></NuxtLink></li></ul>
        </div>
        <div class="mt-8 flex flex-wrap items-start gap-3">
          <MembershipSubmit v-if="canSubmit && data.profile.percent >= data.profile.required" :percent="data.profile.percent" :required="data.profile.required" @done="refresh" />
          <AppButton v-else-if="canSubmit" to="/app/investor/profile" size="lg">{{ $t('iw.home.complete') }}</AppButton>
          <AppButton to="/app/investor/profile" variant="secondary" size="lg" v-if="canSubmit && data.profile.percent >= data.profile.required">{{ $t('iw.home.editProfile') }}</AppButton>
        </div>
      </SectionCard>
      <div class="space-y-6">
        <SectionCard :title="$t('iw.home.whenTitle')">
          <p v-if="m?.expected_by" class="text-t2">{{ $t('iw.home.expected', { date: date(m.expected_by) }) }}</p>
          <p v-else class="text-t2">{{ $t('iw.home.expectedNone') }}</p>
          <p v-if="m?.submitted_at" class="mt-2 text-sm text-muted">{{ $t('iw.home.submittedAt', { date: dateTime(m.submitted_at) }) }}</p>
        </SectionCard>
        <SectionCard :title="$t('iw.home.officerTitle')">
          <p class="text-t2">{{ $t('iw.home.officerText') }}</p>
          <div class="mt-4 flex flex-wrap gap-2"><AppButton to="/app/messages" variant="secondary">{{ $t('iw.home.message') }}</AppButton><AppButton to="/contact" variant="ghost">{{ $t('iw.home.contact') }}</AppButton></div>
        </SectionCard>
        <SectionCard :title="$t('iw.home.meanwhile')">
          <ul class="space-y-2 text-t2">
            <li v-if="moduleOpen('/opportunities')"><NuxtLink :to="$localePath('/opportunities')" class="link">{{ $t('iw.home.browseOpp') }}</NuxtLink></li>
            <li v-if="moduleOpen('/startups')"><NuxtLink :to="$localePath('/startups')" class="link">{{ $t('iw.home.browseStartups') }}</NuxtLink></li>
            <li><NuxtLink :to="$localePath('/tools/investor-readiness')" class="link">{{ $t('membership.test') }}</NuxtLink></li>
          </ul>
        </SectionCard>
      </div>
    </div>

    <!-- after approval -->
    <div v-else-if="data" class="space-y-8">
      <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <NuxtLink :to="$localePath('/app/investor/requests')" class="kpi kbd-focus"><span class="kpi__n num">{{ data.requests_open }}</span><span class="kpi__l">{{ $t('iw.home.kpi.requests') }}</span></NuxtLink>
        <NuxtLink :to="$localePath('/app/investor/matches')" class="kpi kbd-focus"><span class="kpi__n num">{{ data.matches_total }}</span><span class="kpi__l">{{ $t('iw.home.kpi.matches') }}</span></NuxtLink>
        <NuxtLink :to="$localePath('/app/investor/saved')" class="kpi kbd-focus"><span class="kpi__n num">{{ data.saved + data.following }}</span><span class="kpi__l">{{ $t('iw.home.kpi.saved') }}</span></NuxtLink>
        <NuxtLink :to="$localePath('/app/investor/impact')" class="kpi kbd-focus"><span class="kpi__n num">{{ data.impact?.projects ?? 0 }}</span><span class="kpi__l">{{ $t('iw.home.kpi.impact') }}</span></NuxtLink>
      </div>

      <section>
        <div class="flex flex-wrap items-baseline justify-between gap-3"><h2 class="font-display text-xl font-bold text-ink">{{ $t('iw.home.forYou') }}</h2><NuxtLink :to="$localePath('/app/investor/matches')" class="link text-sm">{{ $t('iw.home.allMatches') }}</NuxtLink></div>
        <div v-if="data.matches.length" class="mt-4 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
          <template v-for="c in data.matches.slice(0, 3)" :key="c.id"><ListingOpportunityCard v-if="c.type === 'opportunity'" :item="c" /><ListingStartupCard v-else :item="c" /></template>
        </div>
        <EmptyState v-else compact :title="$t('iw.matches.empty')" :text="$t('iw.matches.emptyText')" />
      </section>

      <div class="grid gap-6 lg:grid-cols-2">
        <SectionCard :title="$t('iw.home.openRequests')">
          <ul v-if="data.requests.length" class="divide-y divide-border">
            <li v-for="r in data.requests.slice(0, 4)" :key="r.id"><NuxtLink :to="$localePath({ path: '/app/investor/requests', query: { id: r.id } })" class="flex items-center justify-between gap-3 py-3 hover:text-accent-text"><span class="min-w-0"><span class="block truncate font-medium text-ink">{{ r.listing.name }}</span><span class="block text-sm text-muted">{{ r.type_label }}<i class="sep" aria-hidden="true" />{{ r.next.label }}</span></span><StateChip :tone="chipTone(r.tone)">{{ r.status_label }}</StateChip></NuxtLink></li>
          </ul>
          <p v-else class="text-t2">{{ $t('iw.requests.empty') }}</p>
        </SectionCard>
        <SectionCard :title="$t('iw.home.nextMeeting')">
          <RequestMeetingCard v-if="data.next_meeting" :item="data.next_meeting" side="investor" compact />
          <p v-else class="text-t2">{{ $t('iw.meetings.none') }}</p>
        </SectionCard>
      </div>

      <div class="grid gap-6 lg:grid-cols-3">
        <SectionCard v-if="data.impact" :title="$t('iw.home.impactTitle')" class="lg:col-span-2">
          <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <div v-for="k in (['projects', 'indicators', 'on_track', 'connections'] as const)" :key="k"><dt class="text-sm text-muted">{{ $t(`iw.impact.totals.${k}`) }}</dt><dd class="mt-1 font-display text-2xl font-bold text-ink"><span class="num">{{ data.impact[k] }}</span></dd></div>
          </dl>
          <NuxtLink :to="$localePath('/app/investor/impact')" class="link mt-4 inline-block text-sm">{{ $t('iw.home.impactMore') }}</NuxtLink>
        </SectionCard>
        <SectionCard v-if="data.manager" :title="$t('iw.home.manager')">
          <p class="font-semibold text-ink">{{ data.manager.name }}</p>
          <p class="mt-1 text-sm"><a :href="`mailto:${data.manager.email}`" class="link ltr">{{ data.manager.email }}</a></p>
          <p v-if="data.manager.phone" class="mt-1 text-sm"><a :href="`tel:${data.manager.phone}`" class="link ltr num">{{ data.manager.phone }}</a></p>
        </SectionCard>
        <SectionCard :title="$t('iw.home.events')" :class="!data.manager && !data.impact && 'lg:col-span-3'">
          <ul v-if="data.events.length" class="space-y-3">
            <li v-for="e in data.events.slice(0, 3)" :key="e.slug"><NuxtLink :to="$localePath(`/events/${e.slug}`)" class="font-medium text-ink hover:text-accent-text">{{ e.title }}</NuxtLink><p v-if="e.starts_at" class="text-sm text-muted">{{ dateTime(e.starts_at) }}<span v-if="e.location"><i class="sep" aria-hidden="true" />{{ e.location }}</span></p></li>
          </ul>
          <p v-else class="text-t2">{{ $t('iw.events.empty') }}</p>
        </SectionCard>
      </div>
      <Disclaimer variant="box" />
    </div>
  </div>
</template>

<style scoped>
.trk { display: flex; flex-direction: column; gap: 6px; padding: 14px; border-radius: 18px; border: 1px solid rgb(var(--c-border)); }
.trk__dot { display: inline-grid; place-items: center; width: 32px; height: 32px; border-radius: 50%; font-weight: 700; border: 2px solid rgb(var(--c-border)); color: rgb(var(--c-muted)); }
.trk--done .trk__dot { background: rgb(var(--c-teal-700)); border-color: transparent; color: #fff; }
.trk--now { border-color: rgb(var(--c-teal-700)); background: rgb(var(--c-teal-50) / 0.5); }
.trk--now .trk__dot { border-color: rgb(var(--c-teal-700)); color: var(--accent-text); }
</style>
