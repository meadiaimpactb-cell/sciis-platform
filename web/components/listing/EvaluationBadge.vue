<script setup lang="ts">
/** Council evaluation (1 to 5): the overall score, and on request the three axes (readiness, feasibility, impact) with its date. */
import type { Evaluation } from '~/types/directory'

const props = withDefaults(defineProps<{ value: Evaluation | null, plain?: boolean, align?: 'start' | 'end' }>(), { plain: false, align: 'start' })
const { number, date } = useFormat()
const score = computed(() => (props.value ? number(props.value.overall, { minimumFractionDigits: 1, maximumFractionDigits: 1 }) : ''))
const axes = computed(() => (['readiness', 'feasibility', 'impact'] as const).map((k) => ({ key: k, value: props.value?.[k] ?? null })))
</script>

<template>
  <span v-if="!value" class="ev ev--none">{{ $t('directory.evaluation.none') }}</span>
  <span v-else-if="plain" class="ev"><UiIcon name="shield" /><b class="num">{{ score }}</b><span class="ev__of">/ 5</span></span>
  <Popover v-else :align="align" width="17rem" :label="$t('directory.evaluation.title')">
    <template #trigger="{ toggle, attrs }">
      <button type="button" class="ev ev--btn kbd-focus" v-bind="attrs" @click.stop.prevent="toggle">
        <UiIcon name="shield" /><span class="sr-only">{{ $t('directory.evaluation.title') }}</span><b class="num">{{ score }}</b><span class="ev__of">/ 5</span>
      </button>
    </template>
    <p class="text-xs font-semibold text-ink">{{ $t('directory.evaluation.title') }}</p>
    <ul role="list" class="mt-3 space-y-3">
      <li v-for="a in axes" :key="a.key">
        <div class="flex justify-between text-xs"><span class="text-muted">{{ $t(`directory.evaluation.${a.key}`) }}</span><span class="font-semibold text-ink"><span class="num">{{ a.value == null ? '—' : number(a.value, { minimumFractionDigits: 1, maximumFractionDigits: 1 }) }}</span></span></div>
        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-navy-50"><span class="block h-full rounded-full bg-accent" :style="{ width: `${(a.value ?? 0) * 20}%` }" /></div>
      </li>
    </ul>
    <p class="mt-3 text-2xs text-muted">{{ $t('directory.evaluation.by') }}<template v-if="value.date"><i class="sep" aria-hidden="true" /><span class="num">{{ date(value.date) }}</span></template></p>
  </Popover>
</template>

<style scoped>
.ev { position: relative; display: inline-flex; align-items: center; gap: 5px; min-height: 28px; padding: 2px 10px; border-radius: 999px; font-size: 0.8125rem; line-height: 1.25rem; white-space: nowrap; color: rgb(var(--c-teal-700)); background: rgb(var(--c-teal-50)); border: 1px solid rgba(var(--accent-rgb), 0.45); }
.ev b { font-weight: 700; font-size: 0.9375rem; }
.ev__of { font-size: 0.75rem; }
.ev--btn { cursor: pointer; transition: background-color 0.15s ease; }
/* a finger-sized hit area around the 28 px pill */
.ev--btn::after { content: ''; position: absolute; inset: -7px -2px; }
.ev--btn:hover { background: rgb(var(--c-teal-100)); }
.ev--none { color: var(--chip-off); background: var(--chip-off-bg); border-color: transparent; }
</style>
