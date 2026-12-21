<script setup lang="ts">
/** Startup workspace — dashboard (components/ws/Dashboard.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="startup" :title="$t('ws.pages.dashboard.title')" :sub="$t('ws.pages.dashboard.sub.startup')" icon="home">
    <template #default="{ listing }"><WsDashboard :listing="listing" /></template>
  </WsFrame>
</template>
