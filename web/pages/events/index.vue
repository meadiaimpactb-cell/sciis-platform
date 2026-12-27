<script setup lang="ts">
/** News and events are one page, the media centre: the former /events list leads there (saved links, old menus). */
definePageMeta({ redirect: (to) => ({ path: to.path.replace(/\/events\/?$/, '/news'), query: to.query }) })
</script>

<template><div /></template>
