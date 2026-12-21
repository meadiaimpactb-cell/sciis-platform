<script setup lang="ts">
/** Opportunity owner workspace — profile (components/ws/Profile.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="owner" :title="$t('ws.pages.profile.title')" :sub="$t('ws.pages.profile.sub.owner')" icon="user">
    <template #default="{ listing }"><WsProfile :listing="listing" /></template>
  </WsFrame>
</template>
