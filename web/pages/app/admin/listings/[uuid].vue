<script setup lang="ts">
/**
 * ADM — one directory profile on the council's desk: what changed since it was published, a correction form, its files
 * and news; and on the side the decision — verified numbers, audience, evaluation summary, publish or return.
 */
import type { AdminListingDetail } from '~/types/directory'
import { confirmDialog, toastApiError, toastSuccess } from '~/utils/notify'
import { shownState } from '~/utils/wsFields'

definePageMeta({ layout: 'portal', middleware: ['role'], roles: [] })
const { t } = useI18n()
useHead({ title: t('ladm.one.meta') })
const api = useApi()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { date, dateTime, number, fileSize } = useFormat()
const base = `/admin/listings/${String(route.params.uuid)}`
const allowed = computed(() => auth.canAny('teasers.approve'))
const { data: item, loading, error, refresh } = useAsyncResource(() => (allowed.value ? api.get<{ data: AdminListingDetail }>(base).then((r) => r.data) : Promise.resolve(null)))

const TABS = ['changes', 'edit', 'documents', 'updates'] as const
const tab = computed(() => (TABS as readonly string[]).includes(String(route.query.tab)) ? String(route.query.tab) : 'changes')
const tabs = computed(() => TABS.map((k) => ({ key: k, label: t(`ladm.one.tabs.${k}`), count: k === 'documents' ? item.value?.documents.length || undefined : k === 'updates' ? item.value?.updates.filter((u) => u.status === 'pending').length || undefined : undefined })))
const go = (k: string) => router.replace({ query: { ...route.query, tab: k === 'changes' ? undefined : k, section: undefined } })

// ---------------------------------------------------------------- decision
const form = reactive({ verified: [] as string[], audience: 'all_members', deal_status: 'open', opens_on: '', evaluation_summary_ar: '', evaluation_summary_en: '', early_access: true })
const fill = () => {
  const c = item.value?.controls
  if (!c) return
  // the reviewer ticks a changed section again before it carries «متحقق منه»
  const changed = new Set(item.value!.sections.filter((s) => s.changed).map((s) => s.key))
  Object.assign(form, { verified: c.verified.filter((k) => !changed.has(k)), audience: c.audience, deal_status: c.deal_status, opens_on: c.opens_on ?? '', evaluation_summary_ar: c.evaluation_summary_ar ?? '', evaluation_summary_en: c.evaluation_summary_en ?? '' })
}
watch(() => item.value?.id, fill)
const verifiable = computed(() => (item.value?.sections ?? []).filter((s) => s.verifiable))
const pending = computed(() => !!item.value && item.value.review_state !== 'none')
const blocked = computed(() => {
  const i = item.value
  if (!i) return null
  if (i.type === 'opportunity' && form.deal_status === 'coming_soon') {
    if (!i.announce.allowed) return t('ladm.one.blockedAnnounce', { v: i.application.status_label })
    return i.announce.missing.length ? t('ladm.one.blockedMissing', { v: i.announce.missing.map((m) => m.label).join('، ') }) : null
  }
  if (i.completeness.missing.length) return t('ladm.one.blockedMissing', { v: i.completeness.missing.map((m) => m.label).join('، ') })
  if (!i.is_eligible) return t('ladm.one.blockedEligible', { v: i.application.status_label })
  return null
})
/** Not ready to open, and enough to announce it already. */
const canSoon = computed(() => !!blocked.value && item.value?.type === 'opportunity' && form.deal_status !== 'coming_soon' && item.value.announce.allowed && !item.value.announce.missing.length)
/** Members are told the moment it opens: asked first. */
const opening = computed(() => item.value?.type === 'opportunity' && item.value.controls.listed && item.value.controls.deal_status === 'coming_soon' && form.deal_status === 'open')
const busy = ref<string | null>(null)
const body = () => ({
  verified: form.verified, audience: form.audience, evaluation_summary_ar: form.evaluation_summary_ar.trim() || null, evaluation_summary_en: form.evaluation_summary_en.trim() || null,
  ...(item.value?.type === 'opportunity' ? { deal_status: form.deal_status, opens_on: (form.deal_status === 'coming_soon' && form.opens_on) || null } : {}),
})
const publish = async () => {
  const i = item.value!
  if (!(await confirmDialog(t('ladm.one.publishTitle'), t(i.owner_approved_at ? 'ladm.one.publishText' : 'ladm.one.publishNoConsent', { v: i.name }), t('ladm.one.publishYes'), i.owner_approved_at ? undefined : 'warning'))) return
  busy.value = 'publish'
  try {
    const r = await api.post<{ message?: string }>(`${base}/publish`, { ...body(), early_access: form.early_access })
    toastSuccess(r.message ?? t('ladm.one.published'))
    await refresh()
    fill()
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const saveControls = async (extra: Record<string, unknown> = {}) => {
  busy.value = 'controls'
  try {
    await api.patch(base, { ...body(), ...extra })
    toastSuccess(t('ladm.one.saved'))
    await refresh()
    fill()
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const save = async () => {
  if (opening.value && !(await confirmDialog(t('ladm.one.openTitle'), t('ladm.one.openText', { v: item.value!.name }), t('ladm.one.openYes')))) return
  await saveControls()
}
const toggleListed = async () => {
  const on = item.value!.controls.listed
  if (on && !(await confirmDialog(t('ladm.one.hideTitle'), t('ladm.one.hideText', { v: item.value!.name }), t('ladm.one.hideYes'), 'warning'))) return
  await saveControls({ listed: !on })
}
const returning = ref(false)
const note = ref('')
const requestChanges = async () => {
  busy.value = 'return'
  try {
    const r = await api.post<{ message?: string }>(`${base}/request-changes`, { note: note.value.trim() })
    toastSuccess(r.message ?? t('ladm.one.returned'))
    returning.value = false
    await refresh()
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const openFile = async (id: string) => {
  try { window.open((await api.get<{ data: { url: string } }>(`/admin/documents/${id}/download-url`)).data.url, '_blank', 'noopener') } catch (e) { void toastApiError(e) }
}
const preview = ref<'visitor' | 'affiliate' | 'partner' | null>(null)
const TONE = { none: 'off', draft: 'off', in_review: 'wait', changes_requested: 'bad', published: 'ok' } as const
const scores = computed(() => {
  const e = item.value?.evaluation
  return e?.score == null ? [] : (['readiness', 'feasibility', 'impact'] as const).filter((k) => e[k] != null).map((k) => ({ key: k, value: e[k]! }))
})
</script>

<template>
  <div>
    <nav class="crumbs mb-3 text-sm text-muted"><NuxtLink :to="$localePath('/app/admin/listings')" class="hover:text-accent-text">{{ $t('ladm.list.title') }}</NuxtLink> / {{ item?.name ?? '…' }}</nav>
    <InlineAlert v-if="!allowed" tone="warning" :title="$t('portal.roleGate.title')">{{ $t('portal.roleGate.text') }}</InlineAlert>
    <EmptyState v-else-if="error && !item" icon="alert" :title="$t('directory.error.title')"><AppButton @click="refresh()">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <div v-else-if="loading && !item" class="space-y-4" aria-busy="true"><span class="skeleton block h-32 rounded-3xl" /><span class="skeleton block h-96 rounded-3xl" /></div>
    <template v-else-if="item">
      <PageHeader :title="item.name" :sub="[item.category?.label ?? $t(`ladm.types.${item.type}`), item.owner?.name].filter(Boolean).join(' | ')" icon="folder">
        <template #actions>
          <AppButton size="sm" variant="secondary" @click="preview = 'visitor'"><UiIcon name="eye" />{{ $t('ws.preview.title') }}</AppButton>
          <AppButton v-if="item.path" size="sm" variant="secondary" :to="item.path">{{ $t('ws.openPublic') }}</AppButton>
        </template>
      </PageHeader>
      <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_360px] xl:items-start">
        <div class="min-w-0 space-y-5">
          <InlineAlert v-if="item.review_state === 'changes_requested' && item.review_note" tone="warning" :title="$t('ladm.one.returnedNote')">{{ item.review_note }}</InlineAlert>
          <Tabs :tabs="tabs" :model-value="tab" @update:model-value="go" />
          <LadmChanges v-if="tab === 'changes'" :item="item" />
          <WsProfile v-else-if="tab === 'edit'" :listing="item" :base="base" @saved="refresh()" />
          <SectionCard v-else-if="tab === 'documents'" :title="$t('ladm.one.tabs.documents')" flush>
            <p v-if="!item.documents.length" class="px-5 py-8 text-center text-muted">{{ $t('ladm.one.noDocuments') }}</p>
            <ul v-else class="divide-y divide-border">
              <li v-for="d in item.documents" :key="d.id" class="flex flex-wrap items-center gap-3 px-5 py-4">
                <div class="min-w-0" style="flex: 1 1 220px"><p class="font-semibold text-ink">{{ d.title ?? d.type_label }} <span class="num text-sm font-normal text-muted">v{{ d.version ?? 1 }}</span></p><p class="text-sm text-muted">{{ d.type_label }}<i class="sep" aria-hidden="true" /><span class="num">{{ date(d.uploaded_at) }}</span><template v-if="d.size_bytes"><i class="sep" aria-hidden="true" /><span class="num">{{ fileSize(d.size_bytes) }}</span></template><i class="sep" aria-hidden="true" />{{ $t(`ws.docs.access.${d.access}`) }}</p></div>
                <StateChip v-if="d.is_current" tone="ok" icon="check">{{ $t('ws.docs.current') }}</StateChip>
                <AppButton size="sm" variant="secondary" :disabled="!d.ready" @click="openFile(d.id)">{{ $t('ladm.one.openFile') }}</AppButton>
              </li>
            </ul>
          </SectionCard>
          <LadmUpdates v-else :items="item.updates" @changed="refresh()" />
        </div>

        <aside class="space-y-5 xl:sticky xl:top-24">
          <section class="card space-y-5 p-5" :aria-label="$t('ladm.one.decision')">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <h2 class="card-title">{{ $t('ladm.one.decision') }}</h2>
              <StateChip :tone="TONE[shownState(item)]">{{ $t(`ws.state.${shownState(item)}`) }}</StateChip>
            </div>
            <p v-if="item.submitted_at" class="-mt-3 text-sm text-muted">{{ $t('ws.submittedAt', { d: dateTime(item.submitted_at) }) }}</p>
            <InlineAlert v-if="item.opening_late" tone="warning">{{ $t('ladm.one.openingLate') }}</InlineAlert>
            <InlineAlert v-if="blocked && pending" tone="warning">{{ blocked }}<button v-if="canSoon" type="button" class="link tap mt-2 block" @click="form.deal_status = 'coming_soon'">{{ $t('ladm.one.orSoon') }}</button></InlineAlert>
            <fieldset class="space-y-1">
              <legend class="label">{{ $t('ladm.one.verified') }}</legend>
              <p class="mb-2 text-sm text-muted">{{ $t('ladm.one.verifiedHelp') }}</p>
              <label v-for="s in verifiable" :key="s.key" class="flex min-h-11 items-center gap-3 text-ink"><input v-model="form.verified" type="checkbox" class="h-4 w-4 accent-navy" :value="s.key"><span class="flex-1">{{ s.label }}</span><StateChip v-if="s.changed" tone="wait" icon="clock">{{ $t('ladm.one.changedShort') }}</StateChip><span v-else-if="s.verified_on" class="num text-xs text-muted">{{ date(s.verified_on) }}</span></label>
            </fieldset>
            <FormField v-model="form.audience" type="select" name="audience" :label="$t('ladm.one.audience')" :help="$t('ladm.one.audienceHelp')" :options="['all_members', 'partners_only'].map((k) => ({ value: k, label: $t(`ladm.audience.${k}`) }))" />
            <LadmDeal v-if="item.type === 'opportunity'" v-model="form.deal_status" v-model:opens-on="form.opens_on" />
            <FormField v-model="form.evaluation_summary_ar" type="textarea" name="evaluation_summary_ar" :rows="4" :maxlength="2000" :label="$t('ladm.one.summaryAr')" :help="$t('ladm.one.summaryHelp')" />
            <FormField v-model="form.evaluation_summary_en" type="textarea" name="evaluation_summary_en" :rows="3" :maxlength="2000" ltr :label="$t('ladm.one.summaryEn')" />
            <FormField v-if="!item.published_at && item.type === 'opportunity'" v-model="form.early_access" type="checkbox" name="early_access" :label="$t('ladm.one.early')" :help="$t('ladm.one.earlyHelp')" />
            <div class="space-y-2">
              <AppButton v-if="pending" block :disabled="!!blocked" :loading="busy === 'publish'" @click="publish">{{ item.published_at ? $t('ladm.one.publishEdit') : $t('ladm.one.publish') }}</AppButton>
              <AppButton v-if="item.published_at && !pending" block :loading="busy === 'controls'" @click="save">{{ $t('ladm.one.save') }}</AppButton>
              <AppButton v-if="item.review_state === 'in_review'" block variant="outline" @click="note = ''; returning = true">{{ $t('ladm.one.return') }}</AppButton>
              <AppButton v-if="item.published_at" block variant="ghost" :disabled="busy === 'controls'" @click="toggleListed">{{ item.controls.listed ? $t('ladm.one.hide') : $t('ladm.one.show') }}</AppButton>
            </div>
          </section>
          <section class="card p-5">
            <h2 class="card-title mb-3">{{ $t('ladm.one.file') }}</h2>
            <dl class="space-y-3 text-sm">
              <div class="flex justify-between gap-3"><dt class="text-muted">{{ $t('ladm.complete') }}</dt><dd class="num font-semibold text-ink">{{ item.completeness.percent }}%</dd></div>
              <div class="flex justify-between gap-3"><dt class="text-muted">{{ $t('ladm.one.consent') }}</dt><dd class="text-end text-ink">{{ item.owner_approved_at ? date(item.owner_approved_at) : $t('ladm.one.noConsent') }}</dd></div>
              <div class="flex justify-between gap-3"><dt class="text-muted">{{ $t('ladm.one.application') }}</dt><dd class="text-end"><NuxtLink :to="$localePath(`/app/admin/opportunities/${item.application.id}`)" class="link"><bdi class="num">{{ item.application.reference_no ?? $t('ladm.list.open') }}</bdi></NuxtLink><span class="block text-muted">{{ item.application.status_label }}</span></dd></div>
              <div v-if="item.owner" class="flex justify-between gap-3"><dt class="text-muted">{{ $t('ladm.owner') }}</dt><dd class="min-w-0 text-end text-ink">{{ item.owner.name }}<a class="link block break-all" dir="ltr" :href="`mailto:${item.owner.email}`">{{ item.owner.email }}</a></dd></div>
              <div class="flex justify-between gap-3"><dt class="text-muted">{{ $t('ladm.one.requests') }}</dt><dd class="text-end"><NuxtLink :to="$localePath(`/app/admin/listing-requests?status=all&q=${encodeURIComponent(item.name)}`)" class="link num">{{ $t('ladm.one.requestsValue', { open: number(item.requests_open), all: number(item.requests_total) }) }}</NuxtLink></dd></div>
            </dl>
          </section>
          <section v-if="scores.length" class="card p-5">
            <h2 class="card-title mb-3">{{ $t('ladm.one.evaluation') }}</h2>
            <p class="num text-3xl font-bold text-ink">{{ item.evaluation.score }}<span class="text-base font-normal text-muted"> / 5</span></p>
            <dl class="mt-3 space-y-2 text-sm"><div v-for="s in scores" :key="s.key" class="flex justify-between"><dt class="text-muted">{{ $t(`ladm.axis.${s.key}`) }}</dt><dd class="num font-semibold text-ink">{{ s.value }}</dd></div></dl>
          </section>
        </aside>
      </div>
      <WsPreview v-if="preview" v-model:as="preview" :type="item.type" :base="base" @close="preview = null" />
      <Modal :open="returning" size="sm" :title="$t('ladm.one.return')" @close="returning = false">
        <form @submit.prevent="requestChanges">
          <FormField v-model="note" type="textarea" name="note" :rows="5" :maxlength="2000" required :label="$t('ladm.one.returnNote')" :help="$t('ladm.one.returnHelp')" />
          <div class="mt-6 flex justify-end gap-2"><AppButton variant="ghost" @click="returning = false">{{ $t('common.cancel') }}</AppButton><AppButton type="submit" :disabled="note.trim().length < 5" :loading="busy === 'return'">{{ $t('ladm.one.returnSend') }}</AppButton></div>
        </form>
      </Modal>
    </template>
  </div>
</template>
