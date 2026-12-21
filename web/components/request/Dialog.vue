<script setup lang="ts">
/**
 * Sends a request to a company: its deck (one step), a 10-minute pitch (three steps) or an interest in an opportunity.
 * The investor reads exactly what the company will see, adds an optional note and gives the two consents when they were
 * not given before. `followUpOf` turns the pitch form into a follow-up meeting after both sides were interested.
 */
import type { InvestorSummary, RequestAction, RequestItem, RequestType, SlotDays } from '~/types/directory'
import { toastApiError, toastSuccess } from '~/utils/notify'
import { parseApiError } from '~/utils/apiError'

const props = withDefaults(defineProps<{
  open: boolean
  type: RequestType
  listing: { id: string, path: string | null, name: string, type: 'startup' | 'opportunity' }
  consents?: { confidentiality: boolean, identity: boolean } | null
  quota?: RequestAction['quota']
  minTicket?: number | null
  followUpOf?: string | null
}>(), { consents: null, quota: null, minTicket: null, followUpOf: null })
const emit = defineEmits<{ close: [], sent: [RequestItem] }>()
const api = useApi()
const { t } = useI18n()
const { track } = useTrack()
const { moneyText } = useMoney()
const { full } = useMeetingTime()
const { data: options } = useDirectoryOptions()

const blank = () => ({ note: '', ticket: null as number | null, format: 'video', slots: [] as string[], topics: [] as string[], confidentiality: false, identity: false })
const form = reactive(blank())
const step = ref(0)
const sending = ref(false)
const tried = ref(false)
const errors = ref<Record<string, string>>({})
const sees = ref<InvestorSummary | null>(null)
const slotInfo = ref<SlotDays | null>(null)

const isPitch = computed(() => props.type === 'pitch')
const steps = computed(() => (isPitch.value ? [{ key: 'format', label: t('request.dialog.stepFormat') }, { key: 'slots', label: t('request.dialog.stepSlots') }, { key: 'topics', label: t('request.dialog.stepTopics') }] : []))
const lastStep = computed(() => !isPitch.value || step.value === 2)
const need = computed(() => (props.followUpOf ? { confidentiality: false, identity: false } : { confidentiality: props.consents?.confidentiality ?? true, identity: props.consents?.identity ?? true }))
const formats = computed(() => (options.value?.formats ?? []).filter((f) => !slotInfo.value || slotInfo.value.formats.includes(f.key)).map((f) => ({ value: f.key, label: f.label })))
const title = computed(() => t(props.followUpOf ? 'request.dialog.title.followUp' : `request.dialog.title.${requestKey(props.type, props.listing.type)}`))

const loadSlots = async () => {
  const p = (props.listing.path ?? '').split('/').filter(Boolean)
  if (!p.length) return
  slotInfo.value = await api.get<{ data: SlotDays }>(`/directory/${p[0]}/${p[p.length - 1]}/slots`).then((r) => r.data).catch(() => null)
  if (slotInfo.value && !slotInfo.value.formats.includes(form.format)) form.format = slotInfo.value.formats[0] ?? 'video'
}
watch(() => props.open, (v) => {
  if (!v) return
  Object.assign(form, blank())
  step.value = 0
  tried.value = false
  errors.value = {}
  track(`${props.type}_request_started`, { listing: props.listing.type })
  if (isPitch.value) void loadSlots()
  api.get<{ data: { company_sees: InvestorSummary } }>('/investor/directory/settings').then((r) => { sees.value = r.data.company_sees }).catch(() => { sees.value = null })
}, { immediate: true })

const next = () => {
  tried.value = true
  if (step.value === 1 && !form.slots.length) return
  tried.value = false
  step.value++
}
const missingConsent = computed(() => (need.value.confidentiality && !form.confidentiality) || (need.value.identity && !form.identity))
const send = async () => {
  tried.value = true
  if (missingConsent.value || sending.value) return
  sending.value = true
  errors.value = {}
  const pitch = { format: form.format, slots: form.slots, topics: form.topics, note: form.note || null }
  try {
    const res = props.followUpOf
      ? await api.post<{ data: RequestItem }>(`/investor/directory/requests/${props.followUpOf}/follow-up`, pitch)
      : await api.post<{ data: RequestItem }>(`/directory/listings/${props.listing.id}/requests`, {
          type: props.type, note: form.note || null, consent_confidentiality: form.confidentiality, consent_identity: form.identity,
          ...(isPitch.value ? pitch : {}), ...(props.type === 'interest' && form.ticket ? { ticket_amount: form.ticket } : {}),
        })
    track(`${props.type}_request_submitted`, { listing: props.listing.type })
    void toastSuccess(t(`request.dialog.sent.${props.type}`), t('request.dialog.sentHint'))
    emit('sent', res.data)
    emit('close')
  } catch (e) {
    const p = parseApiError(e)
    errors.value = Object.fromEntries(Object.entries(p.errors).map(([k, v]) => [k.split('.')[0]!, v]))
    if (isPitch.value && (errors.value.slots || (e as { code?: string }).code === 'invalid_slots')) {
      step.value = 1
      form.slots = []
      void loadSlots()
    }
    void toastApiError(e)
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <Modal :open="open" :title="title" size="md" @close="emit('close')">
    <form :id="`req-${listing.id}`" class="space-y-5" @submit.prevent="lastStep ? send() : next()">
      <p class="text-sm text-muted">{{ $t('request.dialog.to') }} <strong class="font-semibold text-ink">{{ listing.name }}</strong></p>
      <Stepper v-if="isPitch" :steps="steps" :current="step" clickable @go="(i) => (step = i)" />

      <!-- pitch 1: format -->
      <template v-if="isPitch && step === 0">
        <p class="text-text">{{ $t('request.dialog.pitchLead', { n: slotInfo?.pitch_minutes ?? 10 }) }}</p>
        <FormField v-model="form.format" type="radio-cards" name="format" :label="$t('request.dialog.format')" :options="formats" required />
        <p v-if="slotInfo && !slotInfo.formats.includes('in_person')" class="text-sm text-muted">{{ $t('request.dialog.videoOnly') }}</p>
      </template>

      <!-- pitch 2: up to three times -->
      <template v-else-if="isPitch && step === 1">
        <div>
          <p class="label">{{ $t('request.dialog.slots') }}</p>
          <RequestSlotPicker v-model="form.slots" :path="listing.path" />
          <p v-if="tried && !form.slots.length" class="error-text" role="alert">{{ $t('request.dialog.slotsRequired') }}</p>
        </div>
      </template>

      <template v-else>
        <FormField v-if="isPitch" v-model="form.topics" type="chips" name="topics" :label="$t('request.dialog.topics')" :options="(options?.topics ?? []).map((o) => ({ value: o.key, label: o.label }))" />
        <div v-if="isPitch && form.slots.length" class="rounded-2xl bg-navy-50/60 px-4 py-3 text-sm"><p class="text-muted">{{ $t('request.dialog.chosenSlots') }}</p><p v-for="s in form.slots" :key="s" class="font-medium text-ink">{{ full(s) }}</p></div>
        <FormField
          v-if="type === 'interest'" v-model="form.ticket" type="number" name="ticket" ltr :min="1" :label="$t('request.dialog.ticket')" :error="errors.ticket_amount"
          :help="minTicket ? $t('request.dialog.ticketHelpMin', { v: moneyText(minTicket, false) }) : $t('request.dialog.ticketHelp')"
        />
        <FormField v-model="form.note" type="textarea" name="note" :rows="3" :maxlength="300" :label="$t('request.dialog.note')" :placeholder="$t(`request.dialog.notePlaceholder.${type}`)" :error="errors.note" />

        <div v-if="!followUpOf">
          <p class="label flex items-center gap-2"><UiIcon name="user" class="text-accent-text" />{{ $t('request.dialog.companySees') }}</p>
          <RequestSummary :summary="sees" />
          <p class="help">{{ $t('request.dialog.companySeesHelp') }} <NuxtLink :to="$localePath('/app/investor/settings')" class="link">{{ $t('request.dialog.changeSees') }}</NuxtLink></p>
        </div>

        <fieldset v-if="need.confidentiality || need.identity" class="space-y-3 rounded-2xl border border-border p-4">
          <legend class="px-1 text-sm font-semibold text-ink">{{ $t('request.dialog.consents') }}</legend>
          <FormField v-if="need.confidentiality" v-model="form.confidentiality" type="checkbox" name="confidentiality" required :error="tried && !form.confidentiality ? $t('request.dialog.consentRequired') : undefined">
            <template #label>{{ $t(type === 'interest' ? 'request.dialog.consentConfidentialityOpp' : 'request.dialog.consentConfidentiality') }} <NuxtLink :to="$localePath('/legal/terms') + '#requests'" target="_blank" class="link">{{ $t('request.dialog.readText') }}</NuxtLink></template>
          </FormField>
          <FormField v-if="need.identity" v-model="form.identity" type="checkbox" name="identity" required :label="$t('request.dialog.consentIdentity')" :error="tried && !form.identity ? $t('request.dialog.consentRequired') : undefined" />
        </fieldset>
        <p v-else-if="!followUpOf" class="flex items-center gap-2 text-sm text-muted"><UiIcon name="checkCircle" class="text-accent-text" />{{ $t('request.dialog.consentsGiven') }}</p>
      </template>
      <p class="fin-note">{{ $t('home.disclaimer') }}</p>
    </form>
    <template #footer>
      <p v-if="quota?.limit != null && !followUpOf" class="me-auto text-sm text-muted num">{{ $t('request.quota', { n: quota.remaining ?? 0, m: quota.limit }) }}</p>
      <AppButton v-if="isPitch && step > 0" variant="secondary" @click="step--">{{ $t('common.previous') }}</AppButton>
      <AppButton v-else variant="secondary" @click="emit('close')">{{ $t('common.cancel') }}</AppButton>
      <AppButton type="submit" :form="`req-${listing.id}`" :loading="sending">{{ lastStep ? $t(`request.dialog.send.${type}`) : $t('common.next') }}</AppButton>
    </template>
  </Modal>
</template>
