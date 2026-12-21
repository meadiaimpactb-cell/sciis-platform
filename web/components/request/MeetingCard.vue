<script setup lang="ts">
/**
 * One confirmed meeting: time (Riyadh), link or address, add-to-calendar, the fixed agenda (the pitch, then questions)
 * with a countdown before and during it, and — while allowed — rescheduling and cancelling.
 */
import type { RequestItem } from '~/types/directory'
import { confirmDanger, toastSuccess } from '~/utils/notify'

const props = withDefaults(defineProps<{ item: RequestItem, side: 'investor' | 'company', compact?: boolean }>(), { compact: false })
const emit = defineEmits<{ update: [RequestItem], open: [] }>()
const { t } = useI18n()
const { track } = useTrack()
const { day, time, full } = useMeetingTime()
const { act, busy } = useRequestApi(props.side)
const proposing = ref(false)
const now = useNow({ scheduler: (tick) => useIntervalFn(tick, 1000) })

const start = computed(() => new Date(props.item.meeting!.starts_at).getTime())
const end = computed(() => (props.item.meeting!.ends_at ? new Date(props.item.meeting!.ends_at!).getTime() : start.value + 30 * 60_000))
const pitchEnd = computed(() => start.value + (props.item.meeting?.pitch_minutes ?? 10) * 60_000)
const scheduled = computed(() => props.item.status === 'scheduled')
const phase = computed(() => { const n = now.value.getTime(); return n < start.value ? 'before' : n < pitchEnd.value ? 'pitch' : n < end.value ? 'questions' : 'over' })
const pad = (n: number) => String(n).padStart(2, '0')
const clock = (ms: number) => { const s = Math.max(0, Math.floor(ms / 1000)); const h = Math.floor(s / 3600); return `${h ? `${h}:` : ''}${h ? pad(Math.floor((s % 3600) / 60)) : Math.floor(s / 60)}:${pad(s % 60)}` }
const countdown = computed(() => {
  const n = now.value.getTime()
  if (phase.value === 'before') {
    const left = start.value - n
    return left > 86_400_000 ? t('request.meeting.inDays', { n: Math.floor(left / 86_400_000) }, Math.floor(left / 86_400_000)) : t('request.meeting.in', { v: clock(left) })
  }
  if (phase.value === 'pitch') return t('request.meeting.pitchLeft', { v: clock(pitchEnd.value - n) })
  return phase.value === 'questions' ? t('request.meeting.questionsLeft', { v: clock(end.value - n) }) : ''
})
/** The link opens 15 minutes before the start. */
const canJoin = computed(() => scheduled.value && !!props.item.meeting?.url && now.value.getTime() > start.value - 15 * 60_000 && phase.value !== 'over')
const otherName = computed(() => (props.side === 'investor' ? props.item.listing.name : props.item.investor?.identity?.name ?? t('request.investor')))
const title = computed(() => t(props.item.follow_up_of ? 'request.meeting.titleFollowUp' : 'request.meeting.title', { name: otherName.value, n: props.item.meeting?.pitch_minutes ?? 10 }))
const calendar = computed(() => ({ title: title.value, starts_at: props.item.meeting!.starts_at, ends_at: props.item.meeting!.ends_at, location: props.item.meeting!.url ?? props.item.meeting!.location }))

const cancel = async () => {
  if (!(await confirmDanger(t('request.cancel.meetingTitle'), t('request.cancel.meetingText', { name: otherName.value, v: full(props.item.meeting!.starts_at) }), t('request.cancel.meetingYes')))) return
  const next = await act(props.item.id, 'cancel')
  if (next) { void toastSuccess(t('request.cancel.done')); emit('update', next) }
}
const answer = async (accept: boolean) => {
  const next = await act(props.item.id, 'confirm', { accept })
  if (next) { void toastSuccess(t(accept ? 'request.confirm.done' : 'request.confirm.kept')); emit('update', next) }
}
</script>

<template>
  <article class="rounded-3xl border border-border bg-surface p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div class="min-w-0">
        <p class="text-sm text-muted">{{ day(item.meeting!.starts_at) }}</p>
        <p class="num text-2xl font-semibold text-ink">{{ time(item.meeting!.starts_at) }}<span v-if="item.meeting!.ends_at" class="text-lg font-normal text-muted"> – {{ time(item.meeting!.ends_at) }}</span></p>
        <button v-if="compact" type="button" class="mt-1 text-start font-semibold text-ink hover:text-accent-text kbd-focus" @click="emit('open')">{{ title }}</button>
        <p v-else class="mt-1 font-semibold text-ink">{{ title }}</p>
      </div>
      <StateChip :tone="chipTone(item.tone)">{{ item.status_label }}</StateChip>
    </div>

    <p class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-text">
      <span class="inline-flex items-center gap-1.5"><UiIcon :name="item.meeting!.url ? 'layers' : 'flag'" class="text-accent-text" />{{ item.format?.label }}</span>
      <span v-if="!item.meeting!.url && item.meeting!.location">{{ item.meeting!.location }}</span>
      <span v-if="scheduled && countdown" class="inline-flex items-center gap-1.5 num" role="timer"><UiIcon name="clock" class="text-accent-text" />{{ countdown }}</span>
    </p>

    <ol v-if="scheduled && !compact" class="mt-4 grid grid-cols-[1fr_2fr] gap-1.5 text-sm" :aria-label="$t('request.meeting.agenda')">
      <li class="agenda" :class="phase === 'pitch' && 'agenda--now'">{{ $t('request.meeting.agendaPitch', { n: item.meeting!.pitch_minutes }) }}</li>
      <li class="agenda" :class="phase === 'questions' && 'agenda--now'">{{ $t('request.meeting.agendaQuestions') }}</li>
    </ol>

    <InlineAlert v-if="scheduled && item.proposed_start" tone="warning" class="mt-4" :title="$t('request.meeting.moveAsked')">
      {{ full(item.proposed_start) }}
      <div v-if="item.can.confirm" class="mt-3 flex flex-wrap gap-2">
        <AppButton size="sm" :loading="busy === 'confirm'" @click="answer(true)">{{ $t('request.confirm.accept') }}</AppButton>
        <AppButton size="sm" variant="secondary" :disabled="busy !== null" @click="answer(false)">{{ $t('request.confirm.keep') }}</AppButton>
      </div>
      <p v-else class="mt-1 text-muted">{{ item.next.label }}</p>
    </InlineAlert>

    <div v-if="scheduled" class="mt-4 flex flex-wrap items-center gap-2">
      <a v-if="canJoin" :href="item.meeting!.url!" target="_blank" rel="noopener" class="join kbd-focus" @click="track('meeting_joined', { side })">{{ $t('request.meeting.join') }}</a>
      <span v-else-if="item.meeting!.url && phase === 'before'" class="text-sm text-muted">{{ $t('request.meeting.joinLater') }}</span>
      <span v-else-if="!item.meeting!.url && item.format?.key === 'video'" class="text-sm text-muted">{{ $t('request.meeting.noLink') }}</span>
      <AppButton v-if="item.can.propose" size="sm" variant="secondary" @click="proposing = true">{{ $t('request.meeting.move') }}</AppButton>
      <AppButton v-if="item.can.cancel" size="sm" variant="ghost" class="!text-danger" :loading="busy === 'cancel'" @click="cancel">{{ $t('request.meeting.cancel') }}</AppButton>
      <span v-if="!item.can.cancel && phase === 'before'" class="text-sm text-muted">{{ $t('request.meeting.lockedWindow') }}</span>
    </div>
    <AddToCalendar v-if="scheduled && !compact" :item="calendar" class="mt-3" />
    <AppButton v-if="compact && item.can.feedback" size="sm" class="mt-4" @click="emit('open')">{{ $t('request.feedback.open') }}</AppButton>
    <RequestProposeDialog v-if="proposing" :open="proposing" :item="item" :side="side" @close="proposing = false" @update="(r) => emit('update', r)" />
  </article>
</template>

<style scoped>
.agenda { border-radius: 12px; padding: 10px 14px; background: rgb(var(--c-navy-50)); color: rgb(var(--c-text)); }
.agenda--now { background: rgb(var(--c-teal-50)); color: rgb(var(--c-ink)); font-weight: 600; box-shadow: inset 0 0 0 1px rgb(var(--c-teal-700)); }
.join { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding-inline: 22px; border-radius: 999px; font-weight: 600; background: rgb(var(--c-teal-700)); color: rgb(var(--c-surface)); }
</style>
