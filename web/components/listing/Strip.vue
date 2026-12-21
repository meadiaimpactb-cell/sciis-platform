<script setup lang="ts">
/** A horizontal strip of small cards above a directory («جديد هذا الشهر», «حصلت على تمويل مؤخرًا»). */
import type { ListingCard } from '~/types/directory'

defineProps<{ title: string, items?: ListingCard[] | null }>()
</script>

<template>
  <section v-if="(items?.length ?? 0) > 1" :aria-label="title">
    <h2 class="mb-3 font-display text-xl font-bold text-ink">{{ title }}</h2>
    <div class="lstrip" tabindex="0" role="list" :aria-label="title"><div v-for="i in items" :key="i.id" role="listitem"><ListingCard :item="i" variant="mini" /></div></div>
  </section>
</template>
