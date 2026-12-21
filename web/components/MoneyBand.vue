<script setup lang="ts">
/** A range of amounts («500 ألف إلى 1 مليون» + the riyal symbol), shown to visitors instead of the exact minimum. */
const props = defineProps<{ value: { min: number, max: number | null } | null | undefined }>()
const { locale } = useI18n()
const { amount, bandText } = useMoney()
const text = computed(() => {
  const b = props.value!
  if (b.max == null) return { a: 'over', v: amount(b.min) }
  return b.min ? { a: 'between', v: amount(b.min), w: amount(b.max) } : { a: 'upTo', v: amount(b.max) }
})
</script>

<template>
  <span v-if="!value">—</span>
  <span v-else-if="locale !== 'ar'" class="num">{{ bandText(value) }}</span>
  <span v-else class="mband"><template v-if="text.w">{{ text.v }} – {{ text.w }}</template><template v-else>{{ $t(`directory.money.${text.a}`, { a: text.v }) }}</template>&nbsp;<RiyalSign /><span class="sr-only">{{ $t('common.sar') }}</span></span>
</template>

<style scoped>
.mband { font-variant-numeric: tabular-nums lining-nums; }
.mband :deep(.riyal) { vertical-align: -0.12em; }
</style>
