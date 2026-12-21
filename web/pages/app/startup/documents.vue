<script setup lang="ts">
/** Startup workspace — documents (components/ws/Documents.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="startup" :title="$t('ws.pages.documents.title')" :sub="$t('ws.pages.documents.sub.startup')" icon="folder">
    <template #default="{ listing }"><WsDocuments :listing="listing" /></template>
  </WsFrame>
</template>
