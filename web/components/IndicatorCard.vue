<script setup lang="ts">
/**
 * Impact-indicator card in plain language (design v7): the emblem's arc is the gauge — it starts at the baseline, ends
 * at the target and is filled up to the current reading — then the same facts as a sentence, with the data source and
 * the update cycle. Each term is explained on hover / tap (Term). Without props it shows the labelled sample.
 */
const props = withDefaults(
  defineProps<{ name?: string; sample?: boolean; baseline?: number; target?: number; current?: number; source?: string; frequency?: string }>(),
  { sample: true, baseline: 12, target: 45, current: 31 },
)
const { percent: pct } = useFormat()
/** Share of the way from the baseline to the target (0–100). */
const progress = computed(() => {
  const span = props.target - props.baseline
  if (!span) return props.current >= props.target ? 100 : 0
  return Math.min(100, Math.max(0, Math.round(((props.current - props.baseline) / span) * 100)))
})
// when the card comes onto the screen the arc fills from the baseline and the reading counts up to today's figure
const card = ref<HTMLElement | null>(null)
const enter = useEnter(card)
const shown = ref<number | null>(null)
let frame = 0
watch(enter, (state) => {
  if (state === 'armed') { shown.value = props.baseline; return }
  const from = props.baseline, to = props.current, t0 = performance.now()
  const tick = (now: number) => {
    const k = Math.min(1, (now - t0) / 1500)
    shown.value = from + (to - from) * (1 - (1 - k) ** 3)
    frame = k < 1 ? requestAnimationFrame(tick) : 0
    if (k === 1) shown.value = null
  }
  frame = requestAnimationFrame(tick)
})
onBeforeUnmount(() => { if (frame) cancelAnimationFrame(frame) })
</script>

<template>
  <figure ref="card" class="ind">
    <figcaption class="ind__head">
      <span class="ind__name">{{ name ?? $t('landing.impact.card.name') }}</span>
      <span v-if="sample" class="ind__sample">{{ $t('landing.impact.card.sample') }}</span>
    </figcaption>

    <div class="ind__gauge">
      <svg class="ind__arc" viewBox="0 0 100 100" role="img" :aria-label="$t('landing.impact.card.progress', { pct: pct(progress) })">
        <path d="M13 100A87 87 0 0 1 100 13" fill="none" stroke="rgba(var(--fg-rgb), .12)" stroke-width="26" />
        <path d="M13 100A87 87 0 0 1 100 13" fill="none" stroke="var(--scii-teal)" stroke-width="26" pathLength="100" class="ind__fill" :class="enter === 'in' && 'is-in'" :stroke-dasharray="`${enter === 'armed' ? 0 : progress} 100`" />
      </svg>
      <p class="ind__now"><strong class="num">{{ pct(shown === null ? current : Math.round(shown)) }}</strong><Term k="currentReading" /></p>
      <p class="ind__end"><Term k="target" /> <b class="num">{{ pct(target) }}</b></p>
    </div>
    <p class="ind__start"><Term k="baseline" /> <b class="num">{{ pct(baseline) }}</b></p>

    <p class="ind__story">
      <i18n-t keypath="landing.impact.card.story" scope="global">
        <template #baseline><b class="num">{{ pct(baseline) }}</b></template>
        <template #target><b class="num">{{ pct(target) }}</b></template>
        <template #current><b class="num">{{ pct(current) }}</b></template>
      </i18n-t>
    </p>
    <dl class="ind__facts">
      <div><dt><Term k="dataSource" /></dt><dd>{{ source ?? $t('landing.impact.card.sourceValue') }}</dd></div>
      <div><dt><Term k="updateFrequency" /></dt><dd>{{ frequency ?? $t('landing.impact.card.frequencyValue') }}</dd></div>
    </dl>
    <p class="ind__hint">{{ $t('glossary.tipHint') }}</p>
  </figure>
</template>

<style scoped>
.ind { margin: 0; padding: clamp(20px, 3vw, 36px); border-radius: 22px; background: var(--bg1); border: 1px solid rgb(var(--c-border)); color: var(--fg); }
.ind__head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 4px 16px; }
.ind__name { font: 700 var(--fs-card)/1.5 var(--fd); }
.ind__sample { font: 400 var(--fs-small) var(--fb); color: var(--t3); }
.ind__gauge { position: relative; margin-top: 28px; display: flex; }
.ind__arc { width: min(62%, 270px); height: auto; aspect-ratio: 1; overflow: visible; }
[dir='rtl'] .ind__arc { transform: scaleX(-1); }
.ind__fill.is-in { transition: stroke-dasharray 1500ms cubic-bezier(0.22, 1, 0.36, 1); }
.ind__now { position: absolute; bottom: -6px; inset-inline-start: min(27%, 118px); margin: 0; display: flex; flex-direction: column; font: 500 var(--fs-small)/1.6 var(--fb); color: var(--t3); }
.ind__now strong { font: 600 clamp(34px, 4vw, 44px)/1.2 var(--fb); color: var(--fg); text-align: start; }
.ind__end { margin: 0; padding-inline-start: 16px; font: 500 var(--fs-small)/1.6 var(--fb); color: var(--t3); }
.ind__end b, .ind__start b { font: 600 22px/1.4 var(--fb); color: var(--fg); }
.ind__end b { display: block; }
.ind__start { margin: 12px 0 0; font: 500 var(--fs-small)/1.6 var(--fb); color: var(--t3); }
.ind__start b { margin-inline-start: 6px; }
.ind__story { margin: 22px 0 0; padding-top: 20px; border-top: 1px solid rgb(var(--c-border)); font: 400 var(--fs-desc)/1.8 var(--fb); color: var(--t2); }
.ind__story b { font-weight: 600; color: var(--fg); }
.ind__facts { margin: 14px 0 0; display: flex; flex-wrap: wrap; gap: 12px 40px; }
.ind__facts dt { font: 400 var(--fs-small)/1.6 var(--fb); color: var(--t3); }
.ind__facts dd { margin: 0; font: 500 var(--fs-body)/1.6 var(--fb); }
.ind__hint { margin: 18px 0 0; font: 400 var(--fs-small)/1.6 var(--fb); color: var(--t3); }
</style>
