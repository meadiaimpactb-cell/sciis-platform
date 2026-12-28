<script setup lang="ts">
/** The two buttons that move a row of an arranged list one place up or down, for whoever would rather not drag it. */
defineProps<{ /** nothing above it to pass */ first: boolean; /** nothing below it */ last: boolean; up: string; down: string; disabled?: boolean }>()
defineEmits<{ move: [by: -1 | 1] }>()
</script>

<template>
  <button type="button" class="ord__btn kbd-focus" data-act="up" :disabled="first || disabled" :aria-label="up" @click="$emit('move', -1)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 15l-6-6-6 6" /></svg></button>
  <button type="button" class="ord__btn kbd-focus" data-act="down" :disabled="last || disabled" :aria-label="down" @click="$emit('move', 1)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></button>
</template>
