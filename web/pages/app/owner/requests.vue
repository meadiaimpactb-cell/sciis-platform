<script setup lang="ts">
/** Opportunity owner workspace — requests (components/ws/Requests.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="owner" :title="$t('ws.pages.requests.title')" :sub="$t('ws.pages.requests.sub.owner')" icon="inbox">
    <template #default="{ listing }"><WsRequests :listing="listing" /></template>
  </WsFrame>
</template>
