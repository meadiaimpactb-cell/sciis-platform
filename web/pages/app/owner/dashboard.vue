<script setup lang="ts">
/** Opportunity owner workspace — dashboard (components/ws/Dashboard.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="owner" :title="$t('ws.pages.dashboard.title')" :sub="$t('ws.pages.dashboard.sub.owner')" icon="home">
    <template #default="{ listing }"><WsDashboard :listing="listing" /></template>
  </WsFrame>
</template>
