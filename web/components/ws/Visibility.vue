<script setup lang="ts">
/** Who sees each block of a section: public, members, or on request only — never more open than the council allows. */
import type { VisibilityLevel, WsVisibility } from '~/types/directory'

defineProps<{ rows: WsVisibility[], busy: string | null, disabled?: boolean }>()
const emit = defineEmits<{ change: [key: string, level: VisibilityLevel] }>()
const LEVELS: VisibilityLevel[] = ['public', 'members', 'request']
const ICON: Record<VisibilityLevel, string> = { public: 'globe', members: 'users', request: 'lock' }
</script>

<template>
  <div v-if="rows.length" class="rounded-2xl border border-border bg-navy-50/50 p-4">
    <p class="font-semibold text-ink">{{ $t('ws.vis.title') }}</p>
    <p class="text-sm text-muted">{{ $t('ws.vis.lead') }}</p>
    <ul class="mt-3 divide-y divide-border">
      <li v-for="r in rows" :key="r.key" class="flex flex-wrap items-center justify-between gap-3 py-3">
        <span class="text-sm font-medium text-ink">{{ r.label }}</span>
        <span class="seg" role="radiogroup" :aria-label="r.label">
          <button
            v-for="l in LEVELS" :key="l" type="button" role="radio" class="seg__btn kbd-focus" :class="r.level === l && 'seg__btn--on'" :aria-checked="r.level === l"
            :disabled="disabled || busy === r.key || !r.options.includes(l)" :title="!r.options.includes(l) ? $t('ws.vis.limit') : undefined" @click="r.level !== l && emit('change', r.key, l)"
          ><UiIcon :name="ICON[l]" class="h-3.5 w-3.5" />{{ $t(`ws.vis.${l}`) }}</button>
        </span>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.seg { display: inline-flex; gap: 2px; padding: 3px; border-radius: 999px; background: rgb(var(--c-surface)); border: 1px solid rgb(var(--c-border)); }
.seg__btn { display: inline-flex; align-items: center; gap: 6px; min-height: 36px; padding: 0 12px; border-radius: 999px; font-size: 0.82rem; color: rgb(var(--c-text)); }
.seg__btn:disabled { opacity: 0.4; cursor: not-allowed; }
.seg__btn--on { background: #24306c; color: #fff; }
</style>
