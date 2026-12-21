<script setup lang="ts">
/** Opportunity owner workspace — updates (components/ws/Updates.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="owner" :title="$t('ws.pages.updates.title')" :sub="$t('ws.pages.updates.sub.owner')" icon="message">
    <template #default="{ listing }"><WsUpdates :listing="listing" /></template>
  </WsFrame>
</template>
