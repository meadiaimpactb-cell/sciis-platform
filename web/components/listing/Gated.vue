<script setup lang="ts" generic="T">
/** Shows a value the viewer may see, its locked form when not, and nothing (or the `empty` slot) when it is blank. */
import type { Gated } from '~/types/directory'

const props = withDefaults(defineProps<{ value: Gated<T> | null | undefined, shape?: 'lines' | 'bars' | 'rows' | 'cards' | 'none', title?: string, inline?: boolean }>(), { shape: 'lines', title: undefined, inline: false })
const emit = defineEmits<{ request: [] }>()
const open = computed(() => openValue(props.value as Gated<T>) as T | null)
const blank = computed(() => open.value == null || (open.value as unknown) === '' || (Array.isArray(open.value) && !open.value.length))
</script>

<template>
  <ListingLocked v-if="isLocked(value)" :reason="value.reason" :shape="shape" :title="title" :inline="inline" @request="emit('request')" />
  <slot v-else-if="!blank" :value="open as T" />
  <slot v-else name="empty" />
</template>
