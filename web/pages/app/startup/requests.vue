<script setup lang="ts">
/** Startup workspace — requests (components/ws/Requests.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="startup" :title="$t('ws.pages.requests.title')" :sub="$t('ws.pages.requests.sub.startup')" icon="inbox">
    <template #default="{ listing }"><WsRequests :listing="listing" /></template>
  </WsFrame>
</template>
