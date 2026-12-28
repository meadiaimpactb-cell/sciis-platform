<script setup lang="ts">
/** Admin dashboard — doc §7.7 (ADM-01..07, EVL-03, MAT-02). Works against the Laravel API and the mock (#16). */
import type { DashboardAdmin, QueueItem, Evaluation, Candidate, MatchFlagKey, TermRef } from '~/types/api'
import type { EvaluationAxis } from '~/types/enums'
import { confirmDialog, toastApiError, toastInfo, toastSuccess } from '~/utils/notify'
import { ADMIN_MENU_ITEMS } from '~/utils/adminMenu'
definePageMeta({ layout: 'portal', middleware: ['role'] })
const { t } = useI18n()
useHead({ title: t('admin.dashboard.metaTitle') })
const api = useApi()
const auth = useAuthStore()
const route = useRoute()
const { label, term } = useEnumLabel()
const { number, date, relative } = useFormat()
const { data, loading, refresh } = useAsyncResource(() => api.get<{ data: DashboardAdmin }>('/admin/dashboard').then((r) => r.data))

// ---- shape helpers (Laravel vs mock) ----
const sectorName = (s: TermRef | null | undefined) => s?.label ?? (s?.label_ar ? term(s as never) : '—')
const ownerName = (q: QueueItem) => q.owner_name ?? q.owner?.name ?? '—'
const assigneeName = (q: QueueItem) => (q.assignee ?? q.assigned_reviewer)?.name ?? '—'
const axisValue = (e: Evaluation | null | undefined, ax: EvaluationAxis): number | null => { const v = e?.axis_totals?.[ax]; return v == null ? null : typeof v === 'number' ? v : v.weighted }
const SHORT: Record<string, MatchFlagKey> = { investment_type: 'type', funding_range: 'range', sector: 'sector', stage: 'stage', region: 'region' }
const flags = (c: Candidate): Partial<Record<MatchFlagKey, boolean>> => c.matched ?? (Array.isArray(c.matched_criteria) ? Object.fromEntries(c.matched_criteria.map((m) => [SHORT[m.key] ?? m.key, true])) : c.matched_criteria)

const queueAll = computed(() => data.value?.queue ?? [])
const queueTab = ref('all')
const queueTabs = computed(() => {
  const q = queueAll.value
  return ['all', 'new', 'under_review', 'needs_completion', 'eligible', 'overdue'].map((k) => ({ key: k, label: t(`admin.dashboard.queueTabs.${k}`), count: k === 'all' ? q.length : k === 'overdue' ? q.filter((x) => x.is_overdue).length : q.filter((x) => x.status === k).length }))
})
const queue = computed(() => queueAll.value.filter((q) => queueTab.value === 'all' || (queueTab.value === 'overdue' ? q.is_overdue : q.status === queueTab.value)))
const membershipRequests = computed(() => data.value?.membership_requests ?? [])
const myTasks = computed(() => data.value?.my_tasks ?? [])
const panel = computed(() => data.value?.evaluation_focus?.panel)
const panelCriteria = computed(() => panel.value?.active_criteria ?? panel.value?.criteria ?? [])
const criterionName = (key: string) => { const c = panelCriteria.value.find((x) => x.key === key); return c ? (c as { label?: string }).label ?? c.label_ar : key }
const candidates = computed(() => data.value?.candidates_focus?.candidates ?? [])
const axes = ['readiness', 'feasibility', 'impact'] as const
const busy = ref<string | null>(null)
const raise = async () => {
  if (!data.value?.evaluation_focus) return
  const recs = panel.value?.assignments.map((a) => a.evaluation?.recommendation).filter(Boolean)
  const result = recs?.every((r) => r === 'eligible') ? 'eligible' : recs?.some((r) => r === 'not_eligible_now') ? 'not_eligible_now' : 'eligible_with_conditions'
  // The evaluation decision is final → explicit consent, naming the opportunity and the result.
  const name = `${data.value.evaluation_focus.opportunity.name}: ${label('evaluationResult', result)}`
  if (!(await confirmDialog(t('notify.finalTitle'), t('notify.finalText', { name }), t('notify.finalConfirm')))) return
  busy.value = 'raise'
  try {
    await api.post(`/admin/opportunities/${data.value.evaluation_focus.opportunity.uuid}/evaluation/decide`, { result, conditions: panel.value?.assignments.map((a) => a.evaluation?.comment).filter(Boolean).join(' / ') || undefined, reasons: result === 'not_eligible_now' ? panel.value?.assignments.map((a) => a.evaluation?.comment).filter(Boolean).join(' / ') || t('admin.dashboard.recommendation') : undefined })
    toastSuccess(t('notify.approved', { item: t('notify.entities.evaluation') })); await refresh()
  } catch (e) { toastApiError(e) } finally { busy.value = null }
}
const requestCompletion = async () => {
  if (!data.value?.evaluation_focus) return
  busy.value = 'completion'
  try {
    const items = panel.value?.assignments.flatMap((a) => Object.entries(a.evaluation?.scores ?? {}).filter(([, s]) => s.note).map(([k, s]) => ({ field: k, note: s.note }))) ?? []
    await api.post(`/admin/opportunities/${data.value.evaluation_focus.opportunity.uuid}/completion-requests`, { items: items.length ? items : [{ field: 'general', note: t('admin.dashboard.autoCompletionNote') }], reason: t('admin.dashboard.autoCompletionReason') })
    toastSuccess(t('notify.sent', { item: t('notify.entities.completionRequest') })); await refresh()
  } catch (e) { toastApiError(e) } finally { busy.value = null }
}
const sendSummary = async (c: Candidate) => {
  if (!data.value?.candidates_focus) return
  busy.value = c.investor.uuid
  // Laravel expects integer user ids (#19); the mock accepts ids or uuids.
  try { await api.post(`/admin/opportunities/${data.value.candidates_focus.opportunity.uuid}/nominations`, { investor_user_ids: [c.investor.id ?? c.investor.uuid], rationale: t('admin.dashboard.autoNominationRationale') }); toastSuccess(t('notify.sent', { item: t('notify.entities.nomination') })); await refresh() } catch (e) { toastApiError(e) } finally { busy.value = null }
}
const exportExcel = async () => {
  const path = '/admin/reports/opportunities_funnel/export.xlsx'
  try {
    if (api.mock) { const r = await api.get<{ url: string; note?: string }>(path); toastInfo(r.note ?? r.url); return }
    window.open(`${api.baseURL}${path}`, '_blank', 'noopener'); toastInfo(t('notify.preparing'))
  } catch (e) { toastApiError(e) }
}
const slaClass = (q: QueueItem) => (q.is_overdue ? 'text-danger font-medium' : (q.sla_days_left ?? 99) <= 2 ? 'text-warning font-medium' : 'text-muted')
const criteria5: MatchFlagKey[] = ['sector', 'stage', 'region', 'type', 'range']

// ---- every block opens its page ----
const router = useRouter()
const localePath = useLocalePath()
/** The address of a block when this person may open that screen (the same rule as the side menu); a figure stays plain otherwise. */
const open = (to: string) => { const def = ADMIN_MENU_ITEMS.find((d) => d.to === to.split('?')[0]); return !def?.perms?.length || auth.canAny(...def.perms) ? to : undefined }
/** The work queue as its open tab shows it, on the screen of all opportunities. */
const queueTo = computed(() => open(`/app/admin/opportunities${queueTab.value === 'all' ? '' : queueTab.value === 'overdue' ? '?overdue=1' : `?status=${queueTab.value}`}`))
/**
 * A press anywhere on a row opens it; the link inside the row stays for the keyboard and for a new tab. A press that
 * ends on a link or a button does its own thing, and marking a text of the row is not a press (a text left marked
 * elsewhere on the page does not count).
 */
const openRow = (e: MouseEvent, to: string) => {
  const sel = window.getSelection()
  const marking = !!sel && !sel.isCollapsed && !!sel.toString() && (e.currentTarget as HTMLElement).contains(sel.anchorNode)
  if (marking || (e.target as HTMLElement).closest('a, button')) return
  void router.push(localePath(to))
}
</script>

<template>
  <div>
    <PageHeader :title="$t('admin.dashboard.title')" :sub="auth.roles.map((r) => label('role', r)).join('، ')">
      <template #actions><AppButton variant="secondary" size="sm" @click="exportExcel"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v3h16v-3" /></svg>{{ $t('admin.dashboard.export') }}</AppButton></template>
    </PageHeader>
    <InlineAlert v-if="route.query.gate === 'role'" tone="warning" :title="$t('portal.roleGate.title')" class="mb-6">{{ $t('portal.roleGate.text') }}</InlineAlert>
    <div v-if="loading && !data" class="grid grid-cols-2 lg:grid-cols-4 gap-4" :aria-label="$t('common.loading')" role="status">
      <div v-for="n in 4" :key="n" class="card p-5 space-y-3"><span class="skeleton block h-4 w-1/2" /><span class="skeleton block h-9 w-1/3" /><span class="skeleton block h-3 w-1/4" /></div>
    </div>
    <div v-else-if="data" class="space-y-6">
      <!-- today counters -->
      <section>
        <h2 class="card-title mb-3">{{ $t('admin.dashboard.today') }}<i class="sep" aria-hidden="true" /><span class="num">{{ date(new Date().toISOString()) }}</span></h2>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
          <StatCard :label="$t('admin.dashboard.counters.new')" :value="number(data.today?.new ?? 0)" tone="blue" icon="inbox" :to="open('/app/admin/opportunities?status=new')" />
          <StatCard :label="$t('admin.dashboard.counters.overdue')" :value="number(data.today?.overdue ?? 0)" :tone="data.today?.overdue ? 'danger' : 'default'" icon="clock" :to="open('/app/admin/opportunities?overdue=1')" />
          <StatCard :label="$t('admin.dashboard.counters.pending_memberships')" :value="number(data.today?.pending_memberships ?? 0)" tone="warning" icon="users" :to="open('/app/admin/memberships?status=under_review')" />
          <StatCard :label="$t('admin.dashboard.counters.interest_rate')" :value="`${number(data.today?.interest_rate ?? 0)}%`" tone="success" icon="percent" :to="open('/app/admin/interests') ?? open('/app/admin/reports')" />
        </div>
      </section>

      <LadmStrip />

      <!-- v5 — the journey at a glance: one tile per stage, each opening the list on that stage -->
      <SectionCard :title="$t('admin.dashboard.pipeline')" :sub="$t('admin.dashboard.pipelineSub')" icon="layers">
        <PipelineBoard :items="data.pipeline ?? []" />
      </SectionCard>

      <div class="grid gap-6">
        <SectionCard :title="$t('admin.dashboard.membershipRequests')" icon="users" flush>
          <template v-if="open('/app/admin/memberships')" #actions><AppButton variant="ghost" size="sm" to="/app/admin/memberships">{{ $t('common.viewAll') }}</AppButton></template>
          <div class="overflow-x-auto"><table class="table-base"><thead><tr><th>{{ $t('admin.memberships.columns.name') }}</th><th>{{ $t('admin.memberships.columns.type') }}</th><th>{{ $t('common.status') }}</th><th>{{ $t('admin.memberships.columns.completion') }}</th><th></th></tr></thead>
            <tbody>
              <tr v-for="m in membershipRequests" :key="m.id" class="row-open" @click="openRow($event, `/app/admin/memberships/${m.id}`)"><td class="font-medium">{{ m.user?.name }}</td><td class="text-muted">{{ label('userType', m.user?.type) }}</td><td><AppBadge kind="membership" :value="m.status" /></td><td class="num">{{ number(m.profile?.completion_percent ?? 0) }}%</td><td class="text-end"><AppButton size="sm" variant="outline" :to="`/app/admin/memberships/${m.id}`">{{ $t('common.view') }}</AppButton></td></tr>
              <tr v-if="!membershipRequests.length"><td colspan="5" class="text-center text-muted py-6">{{ $t('common.noData') }}</td></tr>
            </tbody></table></div>
        </SectionCard>
      </div>

      <!-- work queue -->
      <SectionCard :title="$t('admin.dashboard.queue')" icon="inbox" flush>
        <template v-if="queueTo" #actions><AppButton variant="ghost" size="sm" :to="queueTo">{{ $t('common.viewAll') }}</AppButton></template>
        <div class="px-4 pt-2"><Tabs v-model="queueTab" :tabs="queueTabs" /></div>
        <div class="overflow-x-auto"><table class="table-base">
          <thead><tr><th>{{ $t('admin.opportunities.columns.ref') }}</th><th>{{ $t('admin.opportunities.columns.name') }}</th><th>{{ $t('common.status') }}</th><th>{{ $t('admin.dashboard.owner') }}</th><th>{{ $t('admin.dashboard.assignee') }}</th><th>{{ $t('admin.dashboard.sla') }}</th><th>{{ $t('common.updatedAt') }}</th></tr></thead>
          <tbody>
            <tr v-for="q in queue" :key="q.uuid" class="row-open" @click="openRow($event, `/app/admin/opportunities/${q.uuid}`)"><td class="num text-muted">{{ q.reference_no ?? '—' }}</td><td><NuxtLink :to="$localePath(`/app/admin/opportunities/${q.uuid}`)" class="font-medium hover:text-blue">{{ q.name }}</NuxtLink><span v-if="q.sector" class="block text-xs text-muted">{{ sectorName(q.sector) }}</span></td><td><AppBadge kind="opportunity" :value="q.status" /></td><td class="text-muted">{{ ownerName(q) }}</td><td class="text-muted">{{ assigneeName(q) }}</td><td :class="slaClass(q)">{{ q.sla_days_left == null ? '—' : q.is_overdue ? $t('common.overdueBy', { n: Math.abs(q.sla_days_left) }) : $t('common.daysLeft', { n: q.sla_days_left }) }}</td><td class="text-muted whitespace-nowrap">{{ relative(q.updated_at) }}</td></tr>
            <tr v-if="!queue.length"><td colspan="7" class="text-center text-muted py-6">{{ $t('common.noData') }}</td></tr>
          </tbody></table></div>
      </SectionCard>

      <div class="grid xl:grid-cols-2 gap-6">
        <!-- evaluation panel -->
        <SectionCard :title="$t('admin.dashboard.evaluationPanel')" icon="target" :sub="data.evaluation_focus ? `${data.evaluation_focus.opportunity.name} | ${data.evaluation_focus.opportunity.reference_no ?? ''}` : undefined">
          <template #actions><AppButton v-if="data.evaluation_focus" variant="ghost" size="sm" :to="`/app/admin/opportunities/${data.evaluation_focus.opportunity.uuid}?tab=evaluation`">{{ $t('common.details') }}</AppButton></template>
          <template v-if="panel && panel.assignments?.length === 2">
            <div class="overflow-x-auto"><table class="table-base text-sm">
              <thead><tr><th>{{ $t('admin.dashboard.axis') }}</th><th v-for="(a, i) in panel.assignments" :key="a.id">{{ $t('admin.dashboard.evaluator', { n: i + 1 }) }}<span class="block text-xs font-normal normal-case text-muted">{{ a.evaluator.name }}</span></th><th>{{ $t('admin.opportunity.diff') }}</th></tr></thead>
              <tbody>
                <tr v-for="ax in axes" :key="ax"><td class="font-medium">{{ label('evaluationAxis', ax) }}</td><td v-for="a in panel.assignments" :key="a.id" class="num">{{ axisValue(a.evaluation, ax) == null ? '—' : `${number(axisValue(a.evaluation, ax))} / 5` }}</td><td class="num text-muted">{{ number(Math.abs((axisValue(panel.assignments[0].evaluation, ax) ?? 0) - (axisValue(panel.assignments[1].evaluation, ax) ?? 0))) }}</td></tr>
                <tr class="bg-navy-50"><td class="font-semibold">{{ $t('admin.dashboard.overall') }}</td><td v-for="a in panel.assignments" :key="a.id" class="num font-semibold">{{ a.evaluation ? number(a.evaluation.overall) : '—' }}</td><td class="num">{{ number(Math.abs((panel.assignments[0].evaluation?.overall ?? 0) - (panel.assignments[1].evaluation?.overall ?? 0))) }}</td></tr>
                <tr><td class="font-medium">{{ $t('admin.dashboard.recommendation') }}</td><td v-for="a in panel.assignments" :key="a.id"><AppBadge v-if="a.evaluation" kind="eval" :value="a.evaluation.recommendation" /><span v-else class="text-xs text-muted">{{ label('assignmentStatus', a.status) }}</span></td><td /></tr>
              </tbody></table></div>
            <ul v-if="panel.diffs?.length" class="mt-3 text-xs text-warning space-y-1"><li v-for="d in panel.diffs" :key="d.criterion_key">{{ $t('admin.opportunity.diff') }} ≥ 2: {{ criterionName(d.criterion_key) }}</li></ul>
            <div v-if="panel.decision" class="mt-4"><AppBadge kind="eval" :value="panel.decision.result" size="md" /> <span class="text-xs text-muted">{{ panel.decision.decided_by?.name ?? '' }}<i class="sep" aria-hidden="true" />{{ date(panel.decision.decided_at) }}</span></div>
            <div v-else-if="panel.assignments.every((a) => a.evaluation)" class="mt-4 flex flex-wrap gap-2"><AppButton :loading="busy === 'raise'" @click="raise">{{ $t('admin.dashboard.raiseForApproval') }}</AppButton><AppButton variant="secondary" :loading="busy === 'completion'" @click="requestCompletion">{{ $t('admin.dashboard.requestCompletion') }}</AppButton></div>
          </template>
          <p v-else class="text-sm text-muted">{{ $t('admin.opportunity.noEvaluation') }}</p>
        </SectionCard>

        <!-- candidates -->
        <SectionCard :title="$t('admin.dashboard.candidates')" :sub="data.candidates_focus ? `${data.candidates_focus.opportunity.name}: ${$t('admin.dashboard.candidatesSub')}` : $t('admin.dashboard.candidatesSub')">
          <template v-if="data.candidates_focus" #actions><AppButton variant="ghost" size="sm" :to="`/app/admin/opportunities/${data.candidates_focus.opportunity.uuid}?tab=nominations`">{{ $t('common.details') }}</AppButton></template>
          <ul v-if="data.candidates_focus && candidates.length" class="divide-y divide-border">
            <li v-for="c in candidates" :key="c.investor.uuid" class="py-3 flex flex-col sm:flex-row sm:items-center gap-3">
              <div class="flex-1 min-w-0">
                <p class="font-medium">{{ c.investor.name }} <span class="text-xs text-muted"><i class="sep" aria-hidden="true" />{{ label('userType', c.investor.type) }}</span></p>
                <ul class="mt-1 flex flex-wrap gap-1"><li v-for="k in criteria5" :key="k" class="text-xs rounded-full px-2.5 py-0.5 border" :class="flags(c)[k] ? 'bg-success/10 text-success border-success/30' : 'text-muted border-ink/15'">{{ $t(`investor.nominations.criteria.${k}`) }}</li></ul>
              </div>
              <div class="flex items-center gap-3 shrink-0"><span class="num font-display text-xl font-bold text-accent-text">{{ c.match_score }}/5</span><AppButton v-if="!c.already_nominated" size="sm" :loading="busy === c.investor.uuid" @click="sendSummary(c)">{{ $t('admin.dashboard.sendSummary') }}</AppButton><AppBadge v-else kind="generic" value="approved" :label="$t('admin.dashboard.summarySent')" /></div>
            </li>
          </ul>
          <p v-else class="text-sm text-muted">{{ $t('common.noData') }}</p>
        </SectionCard>
      </div>

      <SectionCard v-if="myTasks.length" :title="$t('admin.dashboard.myTasks')">
        <ul class="divide-y divide-border"><li v-for="tk in myTasks" :key="tk.id" class="row-open py-2.5 flex items-center justify-between gap-3 text-sm" @click="openRow($event, tk.href)"><NuxtLink :to="$localePath(tk.href)" class="text-ink hover:text-accent-text">{{ tk.title }}</NuxtLink><span class="text-xs text-muted num">{{ tk.due_at ? date(tk.due_at) : '' }}</span></li></ul>
      </SectionCard>
    </div>
  </div>
</template>
