<script setup lang="ts">
/** Opportunity owner workspace — insights (components/ws/Insights.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="owner" :title="$t('ws.pages.insights.title')" :sub="$t('ws.pages.insights.sub.owner')" icon="chart">
    <template #default="{ listing }"><WsInsights :listing="listing" /></template>
  </WsFrame>
</template>
