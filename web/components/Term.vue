<script setup lang="ts">
/**
 * UX — a specialised word explained in plain language: a dotted underline; hover, keyboard focus or a tap shows the
 * glossary definition and an example (shared tooltip, plugins/tooltips.client.ts). The slot overrides the wording.
 */
import type { GlossaryKey } from '~/utils/glossary'

const props = defineProps<{ k: GlossaryKey }>()
const g = useGlossary()
</script>

<template>
  <button type="button" class="term kbd-focus" data-tip-toggle :data-tip="g.tip(props.k)" :data-tip-title="g.term(props.k)"><slot>{{ g.term(props.k) }}</slot></button>
</template>
