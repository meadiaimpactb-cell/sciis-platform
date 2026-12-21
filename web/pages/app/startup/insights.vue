<script setup lang="ts">
/** Startup workspace — insights (components/ws/Insights.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="startup" :title="$t('ws.pages.insights.title')" :sub="$t('ws.pages.insights.sub.startup')" icon="chart">
    <template #default="{ listing }"><WsInsights :listing="listing" /></template>
  </WsFrame>
</template>
