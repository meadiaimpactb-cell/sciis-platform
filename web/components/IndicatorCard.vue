<script setup lang="ts">
/**
 * Impact-indicator card (design v4, plain language): the indicator told as a sentence ("we started at …, we aim for
 * …, today we are at …"), then baseline, target, data source and update cycle — each term explained on hover/tap
 * (Term) — and how far along the way from the baseline to the target the current reading is.
 * Without props it shows the home page's illustrative sample, labelled as such.
 */
const props = withDefaults(
  defineProps<{ name?: string; badge?: string; sample?: boolean; baseline?: number; target?: number; current?: number; source?: string; frequency?: string; arc?: boolean }>(),
  { sample: true, baseline: 12, target: 45, current: 31, arc: true },
)
const { percent: pct } = useFormat()
/** Share of the way from the baseline to the target (0–100). */
const progress = computed(() => {
  const span = props.target - props.baseline
  if (!span) return props.current >= props.target ? 100 : 0
  return Math.min(100, Math.max(0, Math.round(((props.current - props.baseline) / span) * 100)))
})
</script>

<template>
  <div class="indicator">
    <svg v-if="arc" class="indicator__arc" viewBox="0 0 600 600" aria-hidden="true">
      <circle cx="300" cy="300" r="280" fill="none" stroke="rgba(var(--accent-rgb), .25)" stroke-width="1" />
      <path d="M300 20A280 280 0 0 1 580 300" fill="none" stroke="var(--accent-hi)" stroke-width="2.5" opacity=".7" />
      <circle cx="580" cy="300" r="6" fill="var(--sand)" />
    </svg>
    <div class="site-glass indicator__card">
      <div class="indicator__head">
        <span class="indicator__badge">{{ badge ?? $t('landing.impact.card.badge') }}</span>
        <span v-if="sample" class="indicator__sample">{{ $t('landing.impact.card.sample') }}</span>
      </div>
      <p class="indicator__name">{{ name ?? $t('landing.impact.card.name') }}</p>
      <!-- the indicator in one sentence -->
      <p class="indicator__story">
        <i18n-t keypath="landing.impact.card.story" scope="global">
          <template #baseline><strong class="num">{{ pct(baseline) }}</strong></template>
          <template #target><strong class="num indicator__accent">{{ pct(target) }}</strong></template>
          <template #current><strong class="num indicator__sand">{{ pct(current) }}</strong></template>
        </i18n-t>
      </p>
      <dl class="indicator__grid">
        <div class="indicator__cell">
          <dt><Term k="baseline" /></dt>
          <dd class="indicator__value num">{{ pct(baseline) }}</dd>
        </div>
        <div class="indicator__cell">
          <dt><Term k="target" /></dt>
          <dd class="indicator__value indicator__accent num">{{ pct(target) }}</dd>
        </div>
        <div class="indicator__cell">
          <dt><Term k="dataSource" /></dt>
          <dd>{{ source ?? $t('landing.impact.card.sourceValue') }}</dd>
        </div>
        <div class="indicator__cell">
          <dt><Term k="updateFrequency" /></dt>
          <dd>{{ frequency ?? $t('landing.impact.card.frequencyValue') }}</dd>
        </div>
      </dl>
      <div class="indicator__progress">
        <div class="indicator__row">
          <span><Term k="currentReading" /> <span class="indicator__current num">{{ pct(current) }}</span></span>
          <span class="indicator__way">{{ $t('landing.impact.card.progress', { pct: pct(progress) }) }}</span>
        </div>
        <div class="indicator__bar" role="img" :aria-label="$t('landing.impact.card.progress', { pct: pct(progress) })">
          <div class="indicator__fill" :style="{ width: `${progress}%` }" />
          <div class="indicator__dot" :style="{ insetInlineStart: `${progress}%` }" />
        </div>
        <div class="indicator__row indicator__row--small">
          <span>{{ $t('landing.impact.card.start') }} <span class="num">{{ pct(baseline) }}</span></span>
          <span>{{ $t('landing.impact.card.goal') }} <span class="num">{{ pct(target) }}</span></span>
        </div>
      </div>
      <p class="indicator__hint">{{ $t('glossary.tipHint') }}</p>
    </div>
  </div>
</template>

<style scoped>
.indicator { position: relative; }
.indicator__arc {
  position: absolute;
  inset-inline-end: -140px;
  top: -140px;
  width: 460px;
  height: 460px;
  pointer-events: none;
}
.indicator__card {
  padding: 32px;
  display: flex;
  flex-direction: column;
  gap: 20px;
}
.indicator__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.indicator__badge {
  display: inline-flex;
  align-items: center;
  height: 26px;
  padding-inline: 10px;
  border-radius: 999px;
  background: rgba(var(--scii-teal-rgb), 0.16);
  color: var(--accent-text);
  font: 500 var(--fs-small) var(--fb);
}
.indicator__sample { font: 400 var(--fs-small) var(--fb); color: var(--t3); }
.indicator__name { margin: 0; font: 700 var(--fs-card)/1.5 var(--fd); color: var(--fg); }
.indicator__story {
  margin: 0;
  padding: 14px 16px;
  border-radius: 14px;
  background: rgba(var(--sand-rgb), 0.1);
  border: 1px solid rgba(var(--sand-rgb), 0.3);
  font: 400 var(--fs-desc)/1.8 var(--fb);
  color: var(--fg);
}
.indicator__story strong { font-weight: 700; }
.indicator__accent { color: var(--accent-text); }
.indicator__sand { color: var(--sand-text); }
.indicator__grid {
  margin: 0;
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 1px;
  background: rgba(var(--fg-rgb), 0.1);
  border: 1px solid rgba(var(--fg-rgb), 0.1);
  border-radius: 14px;
  overflow: hidden;
}
.indicator__cell {
  background: var(--bg1);
  padding: 16px 18px;
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.indicator__cell dt { font: 400 var(--fs-small) var(--fb); color: var(--t3); }
.indicator__cell dd { margin: 0; font: 500 15px/1.5 var(--fb); color: var(--fg); }
.indicator__cell .indicator__value { font: 800 28px/1 var(--fd); }
.indicator__progress { display: flex; flex-direction: column; gap: 10px; }
.indicator__row {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  flex-wrap: wrap;
  gap: 6px 10px;
  font: 400 var(--fs-small) var(--fb);
  color: var(--t3);
}
.indicator__current { color: var(--sand-text); font-weight: 700; }
.indicator__way { color: var(--fg); font-weight: 600; }
.indicator__bar {
  position: relative;
  height: 10px;
  border-radius: 5px;
  background: rgba(var(--fg-rgb), 0.12);
}
.indicator__fill {
  position: absolute;
  inset-inline-start: 0;
  top: 0;
  height: 10px;
  border-radius: 5px;
  background: linear-gradient(90deg, var(--scii-teal), var(--accent-hi));
  box-shadow: 0 0 18px rgba(var(--accent-rgb), 0.5);
}
[dir='rtl'] .indicator__fill { background: linear-gradient(270deg, var(--scii-teal), var(--accent-hi)); }
.indicator__dot {
  position: absolute;
  top: 50%;
  width: 18px;
  height: 18px;
  margin-inline-start: -9px;
  margin-top: -9px;
  border-radius: 50%;
  background: var(--sand);
  border: 3px solid var(--bg1);
  box-shadow: 0 0 0 1px rgba(var(--sand-rgb), 0.6);
}
.indicator__hint { margin: 0; font: 400 var(--fs-small)/1.6 var(--fb); color: var(--t3); }
@media (max-width: 640px) {
  .indicator__arc { display: none; }
  .indicator__card { padding: 22px; }
}
</style>
