<script setup lang="ts">
/** Loading placeholders with the size of the listing cards. */
withDefaults(defineProps<{ count?: number, mini?: boolean }>(), { count: 6, mini: false })
</script>

<template>
  <template v-for="i in count" :key="i">
    <div v-if="mini" class="lcard lcard--mini" aria-hidden="true"><div class="flex gap-3"><span class="skeleton h-12 w-12 !rounded-xl" /><span class="flex-1 space-y-2 pt-1"><span class="skeleton block h-5 w-2/3" /><span class="skeleton block h-4 w-1/2" /></span></div></div>
    <div v-else class="pcard" aria-hidden="true"><span class="skeleton block aspect-[3/2] w-full !rounded-[14px]" /><span class="skeleton mt-4 block h-5 w-2/3" /><span class="skeleton mt-2 block h-4 w-1/2" /><span class="skeleton mt-4 block h-10 w-full" /></div>
  </template>
</template>
