<script setup lang="ts">
/** Weekly hours when investors can book a pitch, the meetings that come out of it, and the feedback after each one. */
import type { RequestItem, WsAvailability, WsListing } from '~/types/directory'
import { parseApiError } from '~/utils/apiError'
import { toastApiError, toastSuccess } from '~/utils/notify'

const props = defineProps<{ listing: WsListing }>()
const { t } = useI18n()
const api = useApi()
const { path } = useCompany()
const { date } = useFormat()
const { time } = useMeetingTime()
const avail = ref<WsAvailability | null>(null)
const form = reactive({ days: [] as { weekday: number, from: string, to: string }[], formats: ['video'] as string[], address: '', meeting_url: '' })
const loadAvail = async () => {
  const r = await api.get<{ data: WsAvailability }>(path('/availability'))
  avail.value = r.data
  Object.assign(form, { days: r.data.days.map((d) => ({ ...d })), formats: [...r.data.formats], address: r.data.address ?? '', meeting_url: r.data.meeting_url ?? '' })
}
const meetings = useAsyncResource(() => api.get<{ data: RequestItem[] }>(path('/requests'), { status: 'scheduled,completed,no_show', per_page: 50 }).then((r) => r.data))
onMounted(() => { void loadAvail().catch(() => {}) })
watch(() => props.listing.id, () => { void loadAvail(); void meetings.refresh() })

const WEEK = [0, 1, 2, 3, 4, 5, 6]
const dayName = (d: number) => t(`ws.meet.days.${d}`)
const add = (weekday: number) => form.days.push({ weekday, from: '10:00', to: '12:00' })
const removeAt = (i: number) => form.days.splice(i, 1)
const toggleFormat = (f: string) => { form.formats = form.formats.includes(f) ? form.formats.filter((x) => x !== f) : [...form.formats, f] }
const errors = ref<Record<string, string>>({})
const saving = ref(false)
const save = async () => {
  saving.value = true
  errors.value = {}
  try {
    const r = await api.put<{ data: WsAvailability }>(path('/availability'), { days: form.days, formats: form.formats, address: form.address || null, meeting_url: form.meeting_url || null })
    avail.value = r.data
    toastSuccess(t('ws.meet.saved'))
  } catch (e) {
    const p = parseApiError(e)
    if (Object.keys(p.errors).length) errors.value = p.errors
    else void toastApiError(e)
  } finally { saving.value = false }
}
const now = Date.now()
const coming = computed(() => (meetings.data.value ?? []).filter((r) => r.status === 'scheduled' && r.meeting && new Date(r.meeting.ends_at ?? r.meeting.starts_at).getTime() > now - 3600_000))
const past = computed(() => (meetings.data.value ?? []).filter((r) => !coming.value.includes(r)))
const replace = (r: RequestItem) => { const i = meetings.data.value?.findIndex((x) => x.id === r.id) ?? -1; if (meetings.data.value && i >= 0) meetings.data.value[i] = r }
</script>

<template>
  <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px] xl:items-start">
    <div class="min-w-0 space-y-8">
      <section>
        <h2 class="font-display text-xl font-bold text-ink">{{ $t('ws.meet.coming') }}</h2>
        <div v-if="meetings.loading.value && !meetings.data.value" class="mt-4 skeleton h-40 rounded-3xl" />
        <div v-else-if="coming.length" class="mt-4 grid gap-5 lg:grid-cols-2"><RequestMeetingCard v-for="r in coming" :key="r.id" :item="r" side="company" @update="replace" /></div>
        <p v-else class="mt-3 text-t2">{{ $t('ws.meet.none') }}</p>
      </section>
      <section>
        <h2 class="font-display text-xl font-bold text-ink">{{ $t('ws.meet.past') }}</h2>
        <div v-if="past.length" class="mt-4 space-y-5">
          <SectionCard v-for="r in past" :key="r.id" :title="r.investor?.identity?.name ?? r.investor?.summary.tier?.label ?? $t('request.investor')" :sub="`${r.type_label} | ${r.meeting ? date(r.meeting.starts_at) : ''}`">
            <RequestFeedbackForm v-if="r.can.feedback" :item="r" side="company" @update="replace" />
            <p v-else-if="r.feedback.mine" class="text-t2">{{ $t('iw.meetings.feedbackDone', { outcome: r.feedback.mine.outcome.label }) }}</p>
            <p v-else class="text-t2">{{ r.status_label }}</p>
          </SectionCard>
        </div>
        <p v-else class="mt-3 text-t2">{{ $t('iw.meetings.nonePast') }}</p>
      </section>
    </div>

    <SectionCard :title="$t('ws.meet.hours')" :sub="$t('ws.meet.hoursLead', { tz: avail?.timezone ?? 'Asia/Riyadh', m: avail?.slot_minutes ?? 30 })" class="xl:sticky xl:top-24">
      <InlineAlert v-if="avail?.is_default" tone="warning" class="mb-4">{{ $t('ws.meet.default') }}</InlineAlert>
      <ul class="divide-y divide-border">
        <li v-for="d in WEEK" :key="d" class="py-3">
          <div class="flex items-center justify-between gap-2"><span class="font-medium text-ink">{{ dayName(d) }}</span><button type="button" class="link text-sm" @click="add(d)">+ {{ $t('ws.meet.addHours') }}</button></div>
          <template v-for="(row, i) in form.days" :key="i">
            <div v-if="row.weekday === d" class="mt-2 flex items-center gap-1.5 sm:gap-2">
              <input v-model="row.from" type="time" class="input num !h-10 min-w-0 flex-1 max-sm:!px-2" :aria-label="$t('ws.meet.from', { d: dayName(d) })">
              <span class="text-muted max-[379px]:hidden">–</span>
              <input v-model="row.to" type="time" class="input num !h-10 min-w-0 flex-1 max-sm:!px-2" :aria-label="$t('ws.meet.to', { d: dayName(d) })">
              <button type="button" class="icon-btn shrink-0" :aria-label="$t('ws.meet.removeHours', { d: dayName(d) })" @click="removeAt(i)"><UiIcon name="trash" /></button>
            </div>
          </template>
        </li>
      </ul>
      <p v-if="errors.days || Object.keys(errors).some((k) => k.startsWith('days.'))" class="mt-2 text-sm text-danger">{{ errors.days ?? Object.entries(errors).find(([k]) => k.startsWith('days.'))?.[1] }}</p>
      <fieldset class="mt-5">
        <legend class="label">{{ $t('ws.meet.formats') }}</legend>
        <div class="flex flex-wrap gap-2"><button v-for="f in ['video', 'in_person']" :key="f" type="button" class="chip" :class="form.formats.includes(f) && 'chip-active'" :aria-pressed="form.formats.includes(f)" @click="toggleFormat(f)">{{ $t(`ws.meet.format.${f}`) }}</button></div>
        <p v-if="errors.formats" class="mt-1 text-sm text-danger">{{ errors.formats }}</p>
      </fieldset>
      <FormField v-if="form.formats.includes('in_person')" v-model="form.address" class="mt-4" name="address" :label="$t('ws.meet.address')" required :error="errors.address" :maxlength="300" />
      <FormField v-model="form.meeting_url" class="mt-4" name="meeting_url" type="url" ltr :label="$t('ws.meet.url')" :help="$t('ws.meet.urlHelp')" :error="errors.meeting_url" />
      <AppButton class="mt-5" block :loading="saving" @click="save">{{ $t('ws.meet.save') }}</AppButton>
      <div v-if="avail?.next_slots.length" class="mt-5 border-t border-border pt-4">
        <p class="text-sm font-semibold text-ink">{{ $t('ws.meet.next') }}</p>
        <ul class="mt-2 space-y-1 text-sm text-t2"><li v-for="s in avail.next_slots" :key="s.date"><span class="font-medium text-ink">{{ date(s.date) }}</span><i class="sep" aria-hidden="true" /><span class="num">{{ s.slots.slice(0, 4).map((x) => time(x)).join('، ') }}</span></li></ul>
      </div>
    </SectionCard>
  </div>
</template>
