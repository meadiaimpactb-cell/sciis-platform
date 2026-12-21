<script setup lang="ts">
/** «اقترح موعدًا آخر» and rescheduling, for both sides: free times of the company, and any other time for the company. */
import type { RequestItem, SlotDays } from '~/types/directory'
import { toastSuccess } from '~/utils/notify'

const props = defineProps<{ open: boolean, item: RequestItem, side: 'investor' | 'company' }>()
const emit = defineEmits<{ close: [], update: [RequestItem] }>()
const api = useApi()
const { t } = useI18n()
const { fromField } = useMeetingTime()
const { act, busy } = useRequestApi(props.side)
const slots = ref<string[]>([])
const other = ref('')
const own = ref<SlotDays | null>(null)
const tried = ref(false)
const reschedule = computed(() => props.item.status === 'scheduled')

watch(() => props.open, async (v) => {
  if (!v) return
  slots.value = []
  other.value = ''
  tried.value = false
  if (props.side === 'company' && !own.value) {
    own.value = await api.get<{ data: { next_slots: SlotDays['days'], formats: string[], is_default: boolean, timezone: string, slot_minutes: number } }>(`/me/listings/${props.item.listing.id}/availability`)
      .then((r) => ({ days: r.data.next_slots, formats: r.data.formats, is_default: r.data.is_default, timezone: r.data.timezone, slot_minutes: r.data.slot_minutes, pitch_minutes: 10 })).catch(() => null)
  }
}, { immediate: true })
const start = computed(() => fromField(other.value) || slots.value[0] || '')
const send = async () => {
  tried.value = true
  if (!start.value) return
  const next = await act(props.item.id, 'propose', { start: start.value })
  if (!next) return
  void toastSuccess(t('request.propose.sent'))
  emit('update', next)
  emit('close')
}
</script>

<template>
  <Modal :open="open" :title="reschedule ? $t('request.propose.titleMove') : $t('request.propose.title')" @close="emit('close')">
    <div class="space-y-5">
      <p class="text-text">{{ $t(reschedule ? 'request.propose.leadMove' : 'request.propose.lead') }}</p>
      <RequestSlotPicker v-if="side === 'investor'" v-model="slots" :path="item.listing.path" :max="1" />
      <template v-else>
        <RequestSlotPicker v-if="own" v-model="slots" :data="own" :max="1" @update:model-value="other = ''" />
        <FormField v-model="other" type="datetime-local" name="other" ltr :label="$t('request.propose.other')" :help="$t('request.slots.zone')" @update:model-value="slots = []" />
      </template>
      <p v-if="tried && !start" class="error-text" role="alert">{{ $t('request.propose.required') }}</p>
    </div>
    <template #footer>
      <AppButton variant="secondary" @click="emit('close')">{{ $t('common.cancel') }}</AppButton>
      <AppButton :loading="busy === 'propose'" @click="send">{{ $t('request.propose.send') }}</AppButton>
    </template>
  </Modal>
</template>
