<script setup lang="ts">
/** Save an opportunity or follow a company. Icon-only on cards (with a name for screen readers), text on profiles. */
import type { ListingCard } from '~/types/directory'

const props = withDefaults(defineProps<{ item: ListingCard, kind?: 'save' | 'follow', text?: boolean }>(), { kind: undefined, text: false })
const { toggle, busy } = useBookmark()
const kind = computed(() => props.kind ?? (props.item.type === 'startup' ? 'follow' : 'save'))
const on = computed(() => (kind.value === 'save' ? props.item.saved : props.item.followed))
</script>

<template>
  <!-- switched off in admin → content → «الأزرار»: no new saves, while what is already saved can still be let go -->
  <button
    v-if="on || $btn(kind === 'follow' ? 'listing.follow' : 'listing.save')" :data-btn="on ? undefined : kind === 'follow' ? 'listing.follow' : 'listing.save'" type="button" class="save kbd-focus" :class="[on && 'save--on', text && 'save--text']" :aria-pressed="on" :disabled="busy !== null"
    :aria-label="text ? undefined : $t(`directory.bookmark.${kind}${on ? 'Remove' : ''}`)" :data-tip="text ? undefined : $t(`directory.bookmark.${kind}${on ? 'Remove' : ''}`)"
    @click.stop.prevent="toggle(item, kind)"
  >
    <svg v-if="kind === 'save'" viewBox="0 0 24 24" :fill="on ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M6 4h12v17l-6-4-6 4V4z" /></svg>
    <svg v-else viewBox="0 0 24 24" :fill="on ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1112 0c0 7 3 9 3 9H3s3-2 3-9M10.300 21a1.940 1.940 0 003.400 0" /></svg>
    <span v-if="text">{{ $t(`directory.bookmark.${kind}${on ? 'Done' : ''}`) }}</span>
  </button>
</template>

<style scoped>
.save { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-width: 44px; height: 44px; border-radius: 999px; color: rgb(var(--c-muted)); border: 1px solid transparent; background: transparent; transition: color 0.15s ease, border-color 0.15s ease, background-color 0.15s ease; }
.save svg { width: 19px; height: 19px; }
.save:hover { color: rgb(var(--c-teal-700)); background: rgb(var(--c-teal-50)); }
.save--on { color: rgb(var(--c-teal-700)); }
.save--text { padding-inline: 18px; font-size: 0.9375rem; font-weight: 500; border-color: rgb(var(--c-input-border)); color: rgb(var(--c-ink)); }
</style>
