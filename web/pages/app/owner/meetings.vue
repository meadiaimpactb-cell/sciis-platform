<script setup lang="ts">
/** Opportunity owner workspace — meetings (components/ws/Meetings.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="owner" :title="$t('ws.pages.meetings.title')" :sub="$t('ws.pages.meetings.sub.owner')" icon="calendar">
    <template #default="{ listing }"><WsMeetings :listing="listing" /></template>
  </WsFrame>
</template>
