<script setup lang="ts">
/** The logo of a company of the media centre on its white plate; the council's own mark for its news, the name's first letter when there is no logo. */
import type { MediaChoice } from '~/composables/useMediaList'

defineProps<{ company: MediaChoice }>()
</script>

<template>
  <PortfolioLogo v-if="company.logo" class="ppl" :name="company.name ?? ''" :logo="company.logo" />
  <span v-else class="ppl ppl--mark" aria-hidden="true"><img v-if="!company.name" src="/brand/mark.svg" alt="" width="40" height="40" loading="lazy" decoding="async"><template v-else>{{ company.name.charAt(0) }}</template></span>
</template>

<style scoped>
.ppl { --k: 38px; flex: none; width: 66px; height: 50px; border: 1px solid rgb(var(--c-border)); border-radius: 12px; }
.ppl--mark { display: grid; place-items: center; background: #fff; font: 700 20px/1 var(--fd); color: #24306c; }
.ppl--mark img { width: auto; height: 32px; }
</style>
