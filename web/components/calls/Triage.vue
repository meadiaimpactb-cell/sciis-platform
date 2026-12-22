<script setup lang="ts">
/** CALL — what the team concluded about an opportunity: one of two conclusions, and «exceptional» beside either. */
import type { CallOutcome, CallTriage } from '~/utils/calls'
import { CALL_TRIAGE } from '~/utils/calls'

const props = defineProps<{ outcome: CallOutcome | null, exceptional: boolean, short?: boolean, disabled?: boolean }>()
const emit = defineEmits<{ (e: 'change', patch: { outcome?: CallOutcome | null, exceptional?: boolean }): void }>()
const on = (k: CallTriage) => (k === 'exc' ? props.exceptional : props.outcome === k)
const press = (k: CallTriage) => emit('change', k === 'exc' ? { exceptional: !props.exceptional } : { outcome: props.outcome === k ? null : k })
</script>

<template>
  <div class="tri" role="group" :aria-label="$t('calls.triage.label')">
    <button v-for="k in CALL_TRIAGE" :key="k" type="button" class="tri__b kbd-focus" :class="[`cat-${k}`, short && 'tri__b--short']" :aria-pressed="on(k)" :disabled="disabled" @click="press(k)">
      <UiIcon :name="k === 'exc' ? 'bolt' : on(k) ? 'check' : 'plus'" :class="k === 'exc' && on(k) && 'tri__bolt'" />{{ $t(`calls.triage.${short ? 'short.' : ''}${k}`) }}
    </button>
  </div>
</template>

<style scoped>
.tri { display: flex; flex-wrap: wrap; gap: 6px; }
.tri__b { display: inline-flex; align-items: center; gap: 6px; min-height: 36px; padding: 0 14px; border-radius: 999px; border: 1px solid rgba(var(--fg-rgb), 0.2); font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-ink)); white-space: nowrap; transition: background-color 150ms ease-out, border-color 150ms ease-out, color 150ms ease-out; }
.tri__b--short { min-height: 34px; padding: 0 12px; font-size: 0.8125rem; }
.tri__b:hover:not(:disabled) { background: rgba(var(--fg-rgb), 0.06); }
.tri__b[aria-pressed=true] { background: var(--cb); border-color: var(--cc); color: var(--cc); font-weight: 600; }
.tri__b:disabled { opacity: 0.5; cursor: not-allowed; }
.tri__bolt { fill: currentColor; }
@media (prefers-reduced-motion: reduce) { .tri__b { transition: none; } }
</style>
