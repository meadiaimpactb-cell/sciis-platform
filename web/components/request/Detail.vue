<script setup lang="ts">
/**
 * Everything about one request, for the investor or the company: where it stands, the one next step, the actions the
 * server allows now, both sides' details (names only after acceptance) and the recorded history with its consents.
 */
import type { RequestItem } from '~/types/directory'
import { confirmDanger, confirmDialog, toastSuccess } from '~/utils/notify'

const props = defineProps<{ item: RequestItem, side: 'investor' | 'company' | 'council', declineReasons?: { id: number, label: string }[], viewing?: string | null }>()
const emit = defineEmits<{ 'update': [RequestItem], 'open-deck': [RequestItem], 'follow-up': [RequestItem], 'pitch': [RequestItem] }>()
// the council reads a request the way the company does; it has no action of either side
const view = computed<'investor' | 'company'>(() => (props.side === 'investor' ? 'investor' : 'company'))
const { t } = useI18n()
const { track } = useTrack()
const { date, dateTime, daysUntil } = useFormat()
const { moneyText } = useMoney()
const { full } = useMeetingTime()
const { act, busy } = useRequestApi(view.value)
const slot = ref<string | null>(null)
const proposing = ref(false)
const declining = ref(false)
const decline = reactive({ reason_id: null as number | null, note: '' })
const days = ref(14)
watch(() => props.item.id, () => { slot.value = props.item.slots[0] ?? null; declining.value = false }, { immediate: true })

const done = (next: RequestItem | null, message: string) => {
  if (!next) return
  void toastSuccess(t(message))
  emit('update', next)
}
const accept = async () => {
  const body = props.item.type === 'pitch' ? { slot: slot.value } : props.item.type === 'deck' ? { access_days: days.value } : {}
  if (!(await confirmDialog(t('request.accept.title'), t(`request.accept.text.${props.item.type}`), t('request.accept.yes')))) return
  const next = await act(props.item.id, 'accept', body)
  if (next) track('request_accepted', { type: props.item.type })
  done(next, `request.accept.done.${props.item.type}`)
}
const sendDecline = async () => done(await act(props.item.id, 'decline', { reason_id: decline.reason_id ? Number(decline.reason_id) : null, note: decline.note || null }), 'request.decline.done')
const cancel = async () => {
  if (!(await confirmDanger(t('request.cancel.title'), t('request.cancel.text', { name: props.item.listing.name }), t('request.cancel.yes')))) return
  done(await act(props.item.id, 'cancel'), 'request.cancel.done')
}
const confirmTime = async () => done(await act(props.item.id, 'confirm', { accept: true }), 'request.confirm.done')
const noShow = async () => {
  if (!(await confirmDialog(t('request.noShow.title'), t('request.noShow.text'), t('request.noShow.yes'), 'warning'))) return
  done(await act(props.item.id, 'no-show'), 'request.noShow.done')
}
const replyLeft = computed(() => (props.item.status === 'awaiting_startup' ? daysUntil(props.item.expires_at) : null))
const timeline = computed(() => [...props.item.timeline].reverse().map((e) => ({
  date: e.at,
  title: e.consent ? t('request.consentLogged', { v: e.consent.label }) : e.label,
  sub: [e.actor, e.start ? full(e.start) : null, e.consent?.version ? t('request.textVersion', { v: e.consent.version }) : null, e.note].filter(Boolean).join(' | ') || null,
})))
const person = computed(() => props.item.investor?.identity ?? null)
</script>

<template>
  <div class="space-y-6">
    <RequestStatusTracker :item="item" />

    <p v-if="item.next.key !== 'none'" class="flex flex-wrap items-center gap-2 rounded-2xl bg-teal-50 px-4 py-3 font-medium text-ink">
      <UiIcon name="arrow" class="text-accent-text rtl:-scale-x-100" />{{ item.next.label }}
      <span v-if="replyLeft != null" class="text-sm font-normal text-muted num"><i class="sep" aria-hidden="true" />{{ replyLeft <= 0 ? $t('request.replyToday') : $t('request.replyLeft', { n: replyLeft }, replyLeft) }}</span>
    </p>

    <!-- both sides are interested -->
    <InlineAlert v-if="item.connected_at" tone="success" :title="$t('request.connected.title')">
      {{ $t('request.connected.text') }}
      <div v-if="item.can.follow_up" class="mt-3"><AppButton size="sm" @click="emit('follow-up', item)">{{ $t('request.connected.followUp') }}</AppButton></div>
    </InlineAlert>

    <!-- the company decides -->
    <section v-if="view === 'company' && (item.can.accept || item.can.decline)" class="space-y-4 rounded-3xl border border-border p-5">
      <template v-if="item.can.accept">
        <FormField v-if="item.type === 'pitch'" v-model="slot" type="radio-cards" name="slot" required :label="$t('request.accept.chooseSlot')" :options="item.slots.map((s) => ({ value: s, label: full(s) }))" />
        <FormField v-else-if="item.type === 'deck'" v-model="days" type="number" name="access_days" ltr :min="1" :max="90" :label="$t('request.accept.days')" :help="$t('request.accept.daysHelp')" class="max-w-xs" />
      </template>
      <div v-if="!declining" class="flex flex-wrap gap-2">
        <AppButton v-if="item.can.accept" :loading="busy === 'accept'" :disabled="item.type === 'pitch' && !slot" @click="accept">{{ $t(`request.accept.button.${item.type}`) }}</AppButton>
        <AppButton v-if="item.can.propose" variant="secondary" @click="proposing = true">{{ $t('request.propose.title') }}</AppButton>
        <AppButton v-if="item.can.decline" variant="ghost" @click="declining = true">{{ $t('request.decline.button') }}</AppButton>
      </div>
      <form v-else class="space-y-4" @submit.prevent="sendDecline">
        <FormField v-model="decline.reason_id" type="select" name="reason_id" :label="$t('request.decline.reason')" :help="$t('request.decline.reasonHelp')" :options="(declineReasons ?? []).map((r) => ({ value: r.id, label: r.label }))" />
        <FormField v-model="decline.note" type="textarea" name="decline_note" :rows="2" :maxlength="500" :label="$t('request.decline.note')" />
        <div class="flex flex-wrap gap-2"><AppButton type="submit" variant="danger" :loading="busy === 'decline'">{{ $t('request.decline.send') }}</AppButton><AppButton variant="secondary" @click="declining = false">{{ $t('common.back') }}</AppButton></div>
      </form>
    </section>

    <!-- another time was proposed before acceptance -->
    <InlineAlert v-if="item.status === 'awaiting_startup' && item.proposed_start" tone="warning" :title="$t('request.propose.asked')">
      {{ full(item.proposed_start) }}
      <div v-if="item.can.confirm" class="mt-3 flex flex-wrap gap-2">
        <AppButton size="sm" :loading="busy === 'confirm'" @click="confirmTime">{{ $t('request.confirm.accept') }}</AppButton>
        <AppButton v-if="item.can.propose && view === 'investor'" size="sm" variant="secondary" @click="proposing = true">{{ $t('request.propose.title') }}</AppButton>
      </div>
    </InlineAlert>

    <RequestMeetingCard v-if="item.meeting" :item="item" :side="view" @update="(r) => emit('update', r)" />

    <section v-if="item.can.feedback" class="rounded-3xl border border-border p-5">
      <h3 class="card-title mb-4">{{ $t('request.feedback.title') }}</h3>
      <RequestFeedbackForm :item="item" :side="view" @update="(r) => emit('update', r)" />
      <button v-if="item.can.no_show" type="button" class="mt-4 text-sm font-medium text-muted underline underline-offset-4 hover:text-ink kbd-focus" @click="noShow">{{ $t('request.noShow.button') }}</button>
    </section>
    <section v-if="item.feedback.mine || item.feedback.theirs" class="grid gap-4 sm:grid-cols-2">
      <div v-for="f in [{ key: 'mine', v: item.feedback.mine }, { key: 'theirs', v: item.feedback.theirs }].filter((x) => x.v)" :key="f.key" class="rounded-2xl border border-border p-4">
        <p class="text-sm text-muted">{{ side === 'council' ? $t(`ladm.req.outcome.${f.key}`) : $t(`request.feedback.${f.key}`) }}</p>
        <p class="font-semibold text-ink">{{ f.v!.outcome.label }}</p>
        <p v-if="f.v!.next_step" class="mt-1 text-sm text-text">{{ f.v!.next_step }}</p>
        <p v-if="f.v!.private_note" class="mt-2 text-sm text-muted">{{ $t('request.feedback.privateNote') }}: {{ f.v!.private_note }}</p>
      </div>
    </section>

    <!-- the deck -->
    <section v-if="item.deck" class="flex flex-wrap items-center justify-between gap-3 rounded-3xl border border-border p-5">
      <div class="min-w-0">
        <p class="font-semibold text-ink">{{ item.deck.title }}</p>
        <p class="text-sm text-muted">{{ item.deck.revoked ? $t('request.deck.revoked') : item.deck.active ? $t('request.deck.until', { v: date(item.deck.expires_at) }) : $t('request.deck.ended') }}</p>
        <p v-if="view === 'company'" class="text-sm text-muted num">{{ item.deck.first_opened_at ? $t('request.deck.opened', { v: dateTime(item.deck.last_opened_at ?? item.deck.first_opened_at), n: item.deck.open_count ?? 1, p: item.deck.pages_viewed ?? 0 }) : $t('request.deck.notOpened') }}</p>
      </div>
      <AppButton v-if="view === 'investor' && item.deck.active" :loading="viewing === item.deck.id" @click="emit('open-deck', item)">{{ $t('request.deck.open') }}</AppButton>
    </section>
    <p v-if="view === 'investor' && item.type === 'deck' && item.deck?.first_opened_at && item.listing.path" class="text-sm text-text">{{ $t('request.deck.nextPitch') }} <button type="button" class="link font-semibold" @click="emit('pitch', item)">{{ $t('request.dialog.title.pitchOpp') }}</button></p>
    <AppButton v-if="item.opportunity_file" :to="item.opportunity_file.path">{{ $t('request.openFile') }}</AppButton>

    <!-- the two sides -->
    <section v-if="item.company_contact" class="rounded-3xl border border-border p-5">
      <h3 class="card-title mb-3">{{ $t('request.contact.company') }}</h3>
      <dl class="grid gap-3 sm:grid-cols-3"><div v-if="item.company_contact.name"><dt class="text-xs text-muted">{{ $t('common.name') }}</dt><dd class="font-medium text-ink">{{ item.company_contact.name }}</dd></div><div v-if="item.company_contact.email"><dt class="text-xs text-muted">{{ $t('common.email') }}</dt><dd class="break-all"><a class="link" dir="ltr" :href="`mailto:${item.company_contact.email}`">{{ item.company_contact.email }}</a></dd></div><div v-if="item.company_contact.phone"><dt class="text-xs text-muted">{{ $t('common.phone') }}</dt><dd><a class="link num" dir="ltr" :href="`tel:${item.company_contact.phone}`">{{ item.company_contact.phone }}</a></dd></div></dl>
    </section>
    <section v-if="item.investor" class="rounded-3xl border border-border p-5">
      <h3 class="card-title mb-3">{{ person ? $t('request.contact.investor') : $t('request.contact.anonymous') }}</h3>
      <dl v-if="person" class="mb-4 grid gap-3 border-b border-border pb-4 sm:grid-cols-2">
        <div><dt class="text-xs text-muted">{{ $t('common.name') }}</dt><dd class="font-medium text-ink">{{ person.name }}<span v-if="person.job_title || person.organization" class="block text-sm font-normal text-muted">{{ [person.job_title, person.organization].filter(Boolean).join(' | ') }}</span></dd></div>
        <div><dt class="text-xs text-muted">{{ $t('common.email') }}</dt><dd class="break-all"><a class="link" dir="ltr" :href="`mailto:${person.email}`">{{ person.email }}</a></dd></div>
        <div v-if="person.phone"><dt class="text-xs text-muted">{{ $t('common.phone') }}</dt><dd><a class="link num" dir="ltr" :href="`tel:${person.phone}`">{{ person.phone }}</a></dd></div>
        <div v-if="person.linkedin"><dt class="text-xs text-muted">LinkedIn</dt><dd><a class="link" :href="person.linkedin" target="_blank" rel="noopener">{{ $t('request.contact.linkedin') }}</a></dd></div>
      </dl>
      <p v-else class="mb-3 text-sm text-muted">{{ $t('request.contact.anonymousHint') }}</p>
      <RequestSummary :summary="item.investor.summary" plain />
    </section>

    <!-- what was asked -->
    <dl v-if="item.note || item.ticket_amount || item.topics.length || (item.type === 'pitch' && !item.meeting)" class="grid gap-4 rounded-3xl border border-border p-5 sm:grid-cols-2">
      <div v-if="item.ticket_amount"><dt class="text-xs text-muted">{{ $t('request.fields.ticket') }}</dt><dd class="font-semibold text-ink">{{ moneyText(item.ticket_amount, false) }}</dd></div>
      <div v-if="item.format"><dt class="text-xs text-muted">{{ $t('request.fields.format') }}</dt><dd class="font-medium text-ink">{{ item.format.label }}</dd></div>
      <div v-if="item.topics.length"><dt class="text-xs text-muted">{{ $t('request.fields.topics') }}</dt><dd class="font-medium text-ink">{{ item.topics.map((x) => x.label).join('، ') }}</dd></div>
      <div v-if="item.slots.length && !item.meeting && !item.can.accept"><dt class="text-xs text-muted">{{ $t('request.fields.slots') }}</dt><dd v-for="s in item.slots" :key="s" class="text-ink">{{ full(s) }}</dd></div>
      <div v-if="item.note" class="sm:col-span-2"><dt class="text-xs text-muted">{{ $t('request.fields.note') }}</dt><dd class="whitespace-pre-line text-text">{{ item.note }}</dd></div>
    </dl>
    <p v-if="item.decline && (item.decline.reason || item.decline.note)" class="rounded-2xl border border-border px-4 py-3 text-text"><span class="text-sm text-muted">{{ $t('request.decline.reason') }}: </span>{{ [item.decline.reason, item.decline.note].filter(Boolean).join(' — ') }}</p>

    <section>
      <h3 class="card-title mb-4">{{ $t('request.history') }}</h3>
      <ListingDatedTimeline :items="timeline" time />
    </section>

    <div v-if="view === 'investor' && item.can.cancel && item.status !== 'scheduled'" class="border-t border-border pt-4"><AppButton variant="ghost" size="sm" class="!text-danger" :loading="busy === 'cancel'" @click="cancel">{{ $t('request.cancel.button') }}</AppButton></div>
    <p class="fin-note">{{ $t('home.disclaimer') }}</p>
    <RequestProposeDialog v-if="proposing" :open="proposing" :item="item" :side="view" @close="proposing = false" @update="(r) => emit('update', r)" />
  </div>
</template>
