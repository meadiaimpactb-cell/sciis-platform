<script setup lang="ts">
/**
 * UX — the "?" button beside a label or a column heading: hover, keyboard focus or a tap explains the field in plain
 * words (shared tooltip). Either a glossary term (`k`) or free text (`text`, with an optional bold `title`).
 */
import type { GlossaryKey } from '~/utils/glossary'

const props = defineProps<{ k?: GlossaryKey; text?: string; title?: string }>()
const g = useGlossary()
const body = computed(() => props.text ?? (props.k ? g.tip(props.k) : ''))
const head = computed(() => props.title ?? (props.k ? g.term(props.k) : ''))
</script>

<template>
  <button
    type="button" class="help-tip kbd-focus" data-tip-toggle
    :data-tip="body" :data-tip-title="head || undefined"
    :aria-label="head ? $t('help.whatIs', { term: head }) : $t('help.explain')"
  >
    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" aria-hidden="true"><path d="M9 9.2a3 3 0 1 1 4.4 2.6c-.9.5-1.4 1.2-1.4 2.2v.5" /><circle cx="12" cy="18.6" r=".9" fill="currentColor" stroke="none" /></svg>
  </button>
</template>
