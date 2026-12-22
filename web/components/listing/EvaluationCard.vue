<script setup lang="ts">
/** The council's evaluation in full: overall score out of 5, the three axes, the evaluators' summary and the date. */
import type { Evaluation, Gated } from '~/types/directory'

const props = defineProps<{ value: Evaluation, summary?: Gated<string | null> }>()
const { number, date } = useFormat()
const one = (v: number | null) => number(v, { minimumFractionDigits: 1, maximumFractionDigits: 1 })
const axes = computed(() => (['readiness', 'feasibility', 'impact'] as const).map((k) => ({ key: k, value: props.value[k] })))
// the three bars grow one after another when the card comes onto the screen
const bars = ref<HTMLElement | null>(null)
const enter = useEnter(bars)
</script>

<template>
  <div class="grid gap-6 rounded-3xl border border-border bg-surface p-6 md:grid-cols-[auto_1fr] md:gap-10">
    <div class="text-center md:border-e md:border-border md:pe-10"><p class="num text-5xl font-semibold text-accent-text">{{ one(value.overall) }}</p><p class="text-sm text-muted">{{ $t('directory.evaluation.outOf') }}</p></div>
    <div>
      <ul ref="bars" role="list" class="space-y-4"><li v-for="(a, i) in axes" :key="a.key"><div class="flex justify-between"><span class="text-text"><Term :k="a.key === 'impact' ? 'impact' : a.key">{{ $t(`directory.evaluation.${a.key}`) }}</Term></span><span class="font-semibold text-ink"><span class="num">{{ one(a.value) }}</span></span></div><div class="mt-1.5 h-2 rounded-full bg-ink/10" aria-hidden="true"><span class="bar-grow block h-full rounded-full bg-[rgb(var(--c-teal-700))]" :class="enter === 'armed' && 'is-armed'" :style="{ width: `${(a.value ?? 0) * 20}%`, transitionDelay: `${i * 120}ms` }" /></div></li></ul>
      <div v-if="summary" class="mt-5"><ListingGated :value="summary" shape="none"><template #default="{ value: text }"><p class="border-t border-border pt-5 text-text">{{ text }}</p></template></ListingGated></div>
      <p class="mt-4 text-sm text-muted">{{ $t('directory.evaluation.by') }}<template v-if="value.date"><i class="sep" aria-hidden="true" /><span class="num">{{ date(value.date) }}</span></template></p>
    </div>
  </div>
</template>
