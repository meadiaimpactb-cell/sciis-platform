<script setup lang="ts">
/**
 * An impact statement as an indicator: current reading first, then the way from the baseline to the target, the source,
 * how often it is measured and the last reading. `compact` is the one-line version on cards.
 */
import type { DirIndicator } from '~/types/directory'

const props = withDefaults(defineProps<{ value: DirIndicator, compact?: boolean, verified?: boolean }>(), { compact: false, verified: undefined })
const { number, date } = useFormat()
const n = (v: number | null) => number(v, { maximumFractionDigits: 1 })
// the bar grows from the baseline side when the card comes onto the screen
const track = ref<HTMLElement | null>(null)
const enter = useEnter(track)
const progress = computed(() => {
  const { baseline: b, target: t, current: c } = props.value
  if (b == null || t == null || c == null || t === b) return null
  return Math.max(0, Math.min(100, (100 * (c - b)) / (t - b)))
})
</script>

<template>
  <div v-if="compact" class="ind-mini">
    <span class="ind-mini__title">{{ value.title }}</span>
    <span class="ind-mini__nums"><span class="num text-muted">{{ n(value.baseline) }}</span><svg class="rtl:-scale-x-100" viewBox="0 0 20 10" fill="none" stroke="currentColor" stroke-width="1.600" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 5h15M13 1.500 17 5l-4 3.500" /></svg><b class="num">{{ n(value.target) }}</b><span v-if="value.unit" class="ind-mini__unit">{{ value.unit }}</span></span>
    <span class="sr-only">{{ $t('directory.indicator.baselineTarget') }}</span>
  </div>
  <article v-else class="ind">
    <h4 class="ind__title">{{ value.title }}</h4>
    <p class="ind__now"><span class="num">{{ n(value.current ?? value.baseline) }}</span><span v-if="value.unit" class="ind__unit">{{ value.unit }}</span></p>
    <p class="ind__cap">{{ value.current != null ? $t('directory.indicator.current') : $t('directory.indicator.baseline') }}</p>
    <div ref="track" class="ind__track" role="img" :aria-label="$t('directory.indicator.aria', { a: n(value.baseline), b: n(value.current), c: n(value.target) })"><span class="bar-grow" :class="enter === 'armed' && 'is-armed'" :style="{ width: `${progress ?? 0}%` }" /></div>
    <div class="ind__ends"><span>{{ $t('directory.indicator.baseline') }} <b class="num">{{ n(value.baseline) }}</b></span><span>{{ $t('directory.indicator.target') }} <b class="num">{{ n(value.target) }}</b></span></div>
    <dl class="ind__meta">
      <div v-if="value.source"><dt>{{ $t('directory.indicator.source') }}</dt><dd>{{ value.source }}</dd></div>
      <div v-if="value.frequency"><dt>{{ $t('directory.indicator.frequency') }}</dt><dd>{{ value.frequency.label }}</dd></div>
      <div v-if="value.last_reading_on"><dt>{{ $t('directory.indicator.lastReading') }}</dt><dd><span class="num">{{ date(value.last_reading_on) }}</span></dd></div>
    </dl>
    <ListingSourceTag v-if="(verified ?? value.verified) !== undefined" class="mt-3" :meta="null" :verified="verified ?? value.verified" />
  </article>
</template>

<style scoped>
.ind { display: flex; flex-direction: column; height: 100%; padding: 22px; border-radius: 22px; background: rgb(var(--c-surface)); border: 1px solid rgb(var(--c-border)); }
.ind__title { font-size: 1rem; line-height: 1.6rem; font-weight: 700; }
.ind__now { margin-top: 12px; display: flex; align-items: baseline; gap: 8px; font-size: 1.5rem; line-height: 1.35; font-weight: 600; color: rgb(var(--c-ink)); }
.ind__unit { font-size: 0.9375rem; font-weight: 500; color: rgb(var(--c-muted)); }
.ind__cap { font-size: 0.78125rem; color: rgb(var(--c-muted)); }
.ind__track { margin-top: 14px; height: 8px; border-radius: 999px; background: rgb(var(--c-navy-50)); overflow: hidden; }
.ind__track span { display: block; height: 100%; border-radius: 999px; background: var(--series-2); }
.ind__ends { margin-top: 8px; display: flex; justify-content: space-between; gap: 12px; font-size: 0.875rem; color: rgb(var(--c-muted)); }
.ind__ends b { color: rgb(var(--c-ink)); font-weight: 600; }
.ind__meta { margin-top: 14px; padding-top: 12px; border-top: 1px solid rgb(var(--c-border)); display: grid; gap: 6px; font-size: 0.875rem; }
.ind__meta div { display: flex; justify-content: space-between; gap: 12px; }
.ind__meta dt { color: rgb(var(--c-muted)); white-space: nowrap; }
.ind__meta dd { color: rgb(var(--c-ink)); text-align: end; }
.ind-mini { display: flex; flex-direction: column; min-width: 0; }
.ind-mini__title { font-size: 0.8125rem; line-height: 1.35rem; color: rgb(var(--c-muted)); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.ind-mini__nums { display: inline-flex; align-items: center; flex-wrap: wrap; gap: 8px; margin-top: 2px; font-size: 1.125rem; line-height: 1.75rem; color: rgb(var(--c-ink)); }
.ind-mini__nums svg { width: 18px; height: 9px; color: rgb(var(--c-teal-700)); }
.ind-mini__nums b { font-size: 1.5rem; font-weight: 600; }
.ind-mini__unit { font-size: 0.8125rem; color: rgb(var(--c-muted)); }
</style>
