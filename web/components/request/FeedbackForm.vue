<script setup lang="ts">
/** Three fields after a meeting: the outcome, the next step and a private note. The investor chooses whether to share. */
import type { RequestItem } from '~/types/directory'
import { toastSuccess } from '~/utils/notify'

const props = defineProps<{ item: RequestItem, side: 'investor' | 'company' }>()
const emit = defineEmits<{ update: [RequestItem] }>()
const { t } = useI18n()
const { track } = useTrack()
const { act, busy } = useRequestApi(props.side)
const { data: options } = useDirectoryOptions()
const form = reactive({ outcome: null as string | null, next_step: '', private_note: '', share_outcome: false })
const tried = ref(false)
const send = async () => {
  tried.value = true
  if (!form.outcome) return
  const next = await act(props.item.id, 'feedback', { ...form, next_step: form.next_step || null, private_note: form.private_note || null })
  if (!next) return
  track('feedback_submitted', { outcome: form.outcome, side: props.side })
  void toastSuccess(t(next.connected_at ? 'request.feedback.connected' : 'request.feedback.saved'))
  emit('update', next)
}
</script>

<template>
  <form class="space-y-4" @submit.prevent="send">
    <FormField v-model="form.outcome" type="radio-cards" name="outcome" required :label="$t('request.feedback.outcome')" :options="(options?.feedback_outcomes ?? []).map((o) => ({ value: o.key, label: o.label }))" :error="tried && !form.outcome ? $t('request.feedback.required') : undefined" />
    <FormField v-model="form.next_step" name="next_step" :maxlength="300" :label="$t('request.feedback.nextStep')" :placeholder="$t('request.feedback.nextStepHint')" />
    <FormField v-model="form.private_note" type="textarea" name="private_note" :rows="3" :maxlength="1000" :label="$t('request.feedback.privateNote')" :help="$t('request.feedback.privateHelp')" />
    <FormField v-if="side === 'investor'" v-model="form.share_outcome" type="checkbox" name="share_outcome" :label="$t('request.feedback.share')" :help="$t('request.feedback.shareHelp')" />
    <AppButton type="submit" :loading="busy === 'feedback'">{{ $t('request.feedback.send') }}</AppButton>
  </form>
</template>
