<script setup lang="ts">
/** An amount in riyals: «1.2 مليون» + the riyal symbol in Arabic, `SAR 1.2M` in English; `exact` writes every digit. */
const props = defineProps<{ value: number | null | undefined, exact?: boolean }>()
const { locale } = useI18n()
const { parts } = useMoney()
const p = computed(() => parts(props.value, !props.exact))
</script>

<template>
  <span v-if="value == null" class="num">—</span>
  <span v-else class="money">
    <template v-if="locale === 'ar'"><span class="money__n">{{ p.value }}</span><span v-if="p.unit" class="money__u">{{ p.unit }}</span><RiyalSign /><span class="sr-only">{{ $t('common.sar') }}</span></template>
    <template v-else><span class="money__u">SAR</span><span class="money__n">{{ p.value }}{{ p.unit }}</span></template>
  </span>
</template>

<style scoped>
.money { display: inline-flex; align-items: baseline; gap: 0.28em; white-space: nowrap; }
.money__n { font-variant-numeric: tabular-nums lining-nums; unicode-bidi: isolate; }
/* never under 11 px: beside a 14 px figure the unit still reads on a phone */
.money__u { font-size: max(0.72em, 11px); font-weight: 500; }
.money :deep(.riyal) { align-self: center; }
</style>
