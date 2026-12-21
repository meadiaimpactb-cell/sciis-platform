<script setup lang="ts">
/** Days left before a request expires without an answer (5 working days by default). */
const props = defineProps<{ at: string | null }>()
const { t } = useI18n()
const days = computed(() => (props.at ? Math.ceil((new Date(props.at).getTime() - Date.now()) / 86_400_000) : null))
const text = computed(() => (days.value == null ? '' : days.value <= 0 ? t('ws.expiry.today') : t('ws.expiry.left', { n: days.value }, days.value)))
</script>

<template>
  <StateChip v-if="days !== null" :tone="days <= 1 ? 'bad' : 'wait'" icon="clock">{{ text }}</StateChip>
</template>
