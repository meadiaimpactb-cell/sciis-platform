<script setup lang="ts">
/** Startup workspace — updates (components/ws/Updates.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="startup" :title="$t('ws.pages.updates.title')" :sub="$t('ws.pages.updates.sub.startup')" icon="message">
    <template #default="{ listing }"><WsUpdates :listing="listing" /></template>
  </WsFrame>
</template>
