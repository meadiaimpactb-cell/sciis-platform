<script setup lang="ts">
/**
 * The council's three evaluation axes, always in the same order: readiness, feasibility, impact. `row` is the quiet
 * line under a card's title (symbol + score); `rings` is the large form of the featured listing, where the emblem's
 * ring is drawn as far as the score goes.
 */
import type { Evaluation } from '~/types/directory'

const props = withDefaults(defineProps<{ value: Evaluation | null, variant?: 'row' | 'rings' }>(), { variant: 'row' })
const { number } = useFormat()
const f = (v: number) => number(v, { minimumFractionDigits: 1, maximumFractionDigits: 1 })
const ICONS = { readiness: 'check', feasibility: 'chart', impact: 'target' } as const
const axes = computed(() => (['readiness', 'feasibility', 'impact'] as const).map((k) => ({ key: k, icon: ICONS[k], value: props.value?.[k] ?? null })).filter((a) => a.value != null))
const C = 2 * Math.PI * 26
const root = ref<HTMLElement | null>(null)
// only the large rings move; the quiet row under a card's title stays still
const enter = useEnter(computed(() => (props.variant === 'rings' ? root.value : null)))
</script>

<template>
  <ul v-if="axes.length" ref="root" :class="[variant === 'row' ? 'scores' : 'rings', enter === 'in' && 'is-in']" role="list" :aria-label="$t('directory.evaluation.title')">
    <li v-for="(a, n) in axes" :key="a.key" :style="{ '--n': n }">
      <template v-if="variant === 'row'"><UiIcon :name="a.icon" /><span>{{ $t(`directory.evaluation.${a.key}`) }}</span><b class="num">{{ f(a.value!) }}</b></template>
      <template v-else>
        <span class="rings__ring"><svg viewBox="0 0 60 60" fill="none" aria-hidden="true"><circle cx="30" cy="30" r="26" class="rings__track" /><circle cx="30" cy="30" r="26" class="rings__value" :stroke-dasharray="`${enter === 'armed' ? 0 : (C * a.value!) / 5} ${C}`" transform="rotate(-90 30 30)" /></svg><b class="num">{{ f(a.value!) }}</b></span>
        <span class="rings__name">{{ $t(`directory.evaluation.${a.key}`) }}</span>
      </template>
    </li>
  </ul>
  <p v-else class="scores">{{ $t('directory.evaluation.none') }}</p>
</template>

<style scoped>
.scores { display: flex; flex-wrap: wrap; gap: 4px clamp(10px, 1.4vw, 18px); font-size: 0.8125rem; line-height: 1.5rem; color: rgb(var(--c-muted)); }
.scores li { display: inline-flex; align-items: center; gap: 5px; }
.scores :deep(svg) { width: 15px; height: 15px; color: rgb(var(--c-teal-700)); }
.scores b { font-weight: 600; color: rgb(var(--c-ink)); }
.rings { display: flex; flex-wrap: wrap; gap: 20px 36px; }
.rings li { display: flex; flex-direction: column; align-items: center; gap: 8px; }
.rings__ring { position: relative; display: grid; place-items: center; width: 64px; height: 64px; }
.rings__ring svg { position: absolute; inset: 0; width: 100%; height: 100%; }
.rings__track { stroke: rgb(var(--c-ink) / 0.12); stroke-width: 5; }
.rings__value { stroke: rgb(var(--c-teal-700)); stroke-width: 5; }
.rings.is-in .rings__value { transition: stroke-dasharray 1300ms cubic-bezier(0.22, 1, 0.36, 1) calc(var(--n) * 140ms); }
[dir='rtl'] .rings__ring svg { transform: scaleX(-1); }
.rings__ring b { position: relative; font-size: 1.0625rem; font-weight: 600; color: rgb(var(--c-ink)); }
.rings__name { font-size: 0.8125rem; line-height: 1.25rem; color: rgb(var(--c-text)); }
</style>
