<script setup lang="ts">
/** Startup workspace — meetings (components/ws/Meetings.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="startup" :title="$t('ws.pages.meetings.title')" :sub="$t('ws.pages.meetings.sub.startup')" icon="calendar">
    <template #default="{ listing }"><WsMeetings :listing="listing" /></template>
  </WsFrame>
</template>
