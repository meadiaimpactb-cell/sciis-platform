<script setup lang="ts">
/** Framed single-colour icon of an opportunity category: building, prayer-niche arch, heritage tower, briefcase. */
withDefaults(defineProps<{ category?: string | null, size?: 'sm' | 'md' | 'lg' }>(), { category: null, size: 'md' })
</script>

<template>
  <span class="cat-icon" :class="`cat-icon--${size}`" aria-hidden="true">
    <svg viewBox="0 0 24 24" fill="currentColor">
      <path v-if="category === 'real_estate'" fill-rule="evenodd" d="M4 21V4.6L13 2v19H4Zm2.2-13h1.9v2H6.200v-2Zm0 4h1.9v2H6.200v-2Zm3.200-4h1.900v2H9.400v-2Zm0 4h1.900v2H9.400v-2ZM6.200 16h5.100v5H6.200v-5ZM14.500 8.500 20 10.200V21h-5.500V8.500Zm1.800 3.700v1.800h1.900v-1.800h-1.900Zm0 3.700v1.800h1.900v-1.800h-1.900Z" />
      <path v-else-if="category === 'waqf'" fill-rule="evenodd" d="M12 1.800c1.200 2 7.500 4.900 7.500 10.700V22h-15v-9.500C4.500 6.700 10.800 3.800 12 1.800Zm0 5c-1 1.300-4.200 3-4.200 6.400V22h8.400v-8.800c0-3.400-3.200-5.100-4.200-6.400Zm0 3.600c.6.800 2.200 1.700 2.200 3.500V19H9.800v-5.100c0-1.800 1.600-2.700 2.200-3.500Z" />
      <path v-else-if="category === 'heritage_tourism'" fill-rule="evenodd" d="M7 22 8.300 7.500H7V2h2v2h2V2h2v2h2V2h2v5.500h-1.300L17 22H7Zm4-12.500v3h2v-3h-2Zm0 5v3h2v-3h-2ZM2.500 22l.8-8h3l-.7 8H2.500Zm15.900 0-.7-8h3l.8 8h-3.100Z" />
      <path v-else-if="category === 'professional'" fill-rule="evenodd" d="M8.500 6V4.500A2.500 2.500 0 0 1 11 2h2a2.500 2.500 0 0 1 2.500 2.500V6H20a2 2 0 0 1 2 2v4.200l-8 2.300v-1.200h-4v1.200l-8-2.300V8a2 2 0 0 1 2-2h4.500Zm2-1.500V6h3V4.500a.5.5 0 0 0-.5-.5h-2a.5.5 0 0 0-.5.500ZM2 14.300l8 2.300v1.200h4v-1.200l8-2.300V19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-4.700Z" />
      <path v-else fill-rule="evenodd" d="M12 2 22 8v8l-10 6L2 16V8l10-6Zm0 3.500L5.500 9.200v5.600l6.500 3.700 6.500-3.700V9.200L12 5.500Zm0 3.200 3.700 2.100v2.400L12 15.300l-3.700-2.100v-2.400L12 8.700Z" />
    </svg>
  </span>
</template>

<style scoped>
.cat-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: none;
  width: 48px;
  height: 48px;
  border-radius: 14px;
  border: 1.5px solid rgba(var(--accent-rgb), 0.6);
  color: rgb(var(--c-teal-700));
  background: rgb(var(--c-teal-50));
}
.cat-icon svg { width: 58%; height: 58%; }
.cat-icon--sm { width: 34px; height: 34px; border-radius: 10px; }
.cat-icon--lg { width: 64px; height: 64px; border-radius: 18px; }
</style>
