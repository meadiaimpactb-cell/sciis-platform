<script setup lang="ts">
/** Status chip: always text and icon, never colour alone. Tones of the specification: ok, wait, bad, off. */
const props = withDefaults(defineProps<{ tone?: 'ok' | 'wait' | 'bad' | 'off', icon?: string, label?: string }>(), { tone: 'off', icon: undefined, label: undefined })
const ICONS = { ok: 'checkCircle', wait: 'clock', bad: 'xCircle', off: 'info' } as const
const name = computed(() => props.icon ?? ICONS[props.tone])
</script>

<template>
  <span class="state-chip" :class="`state-chip--${tone}`"><UiIcon :name="name" /><slot>{{ label }}</slot></span>
</template>

<style scoped>
.state-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  min-height: 26px;
  padding: 2px 10px;
  border-radius: 999px;
  font-size: 0.78125rem;
  line-height: 1.25rem;
  font-weight: 500;
  white-space: nowrap;
}
.state-chip--ok { color: var(--chip-ok); background: var(--chip-ok-bg); }
.state-chip--wait { color: var(--chip-wait); background: var(--chip-wait-bg); }
.state-chip--wait :deep(svg) { color: var(--chip-wait-icon); }
.state-chip--bad { color: var(--chip-bad); background: var(--chip-bad-bg); }
.state-chip--off { color: var(--chip-off); background: var(--chip-off-bg); }
</style>
