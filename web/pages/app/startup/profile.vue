<script setup lang="ts">
/** Startup workspace — profile (components/ws/Profile.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="startup" :title="$t('ws.pages.profile.title')" :sub="$t('ws.pages.profile.sub.startup')" icon="user">
    <template #default="{ listing }"><WsProfile :listing="listing" /></template>
  </WsFrame>
</template>
