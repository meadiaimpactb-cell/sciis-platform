<script setup lang="ts">
/** Opportunity owner workspace — documents (components/ws/Documents.vue). */
definePageMeta({ layout: 'portal', middleware: ['entrepreneur'] })
</script>

<template>
  <WsFrame kind="owner" :title="$t('ws.pages.documents.title')" :sub="$t('ws.pages.documents.sub.owner')" icon="folder">
    <template #default="{ listing }"><WsDocuments :listing="listing" /></template>
  </WsFrame>
</template>
