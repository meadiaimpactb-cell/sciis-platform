<script setup lang="ts">
/** The foot of the join window: help for whoever is not sure yet, and the way in for members. See JoinWindowCards.vue. */
import type { SiteButtonKey } from '~/utils/siteButtons'

const props = defineProps<{ say: (key: string) => string; shows: (key: SiteButtonKey) => boolean; /** «اطلب اتصالًا» is open (settings) */ calls: boolean }>()
defineEmits<{ (e: 'go'): void }>()
const localePath = useLocalePath()
const tools = computed(() => props.shows('join.tools'))
const call = computed(() => props.calls && props.shows('join.call'))
</script>

<template>
  <div class="jwf">
    <p v-if="tools || call" class="jwf__line">
      <span>{{ say('join.notSure') }}</span>
      <NuxtLink v-if="tools" :to="localePath('/tools')" class="link" @click="$emit('go')">{{ say('join.tryTools') }}</NuxtLink>
      <span v-if="tools && call">{{ say('join.or') }}</span>
      <NuxtLink v-if="call" :to="localePath('/request-call')" class="link" @click="$emit('go')">{{ say('join.call') }}</NuxtLink>
    </p>
    <p v-if="shows('join.login')" class="jwf__line">
      <span>{{ say('join.haveAccount') }}</span>
      <NuxtLink :to="localePath('/auth/login')" class="link" @click="$emit('go')">{{ say('join.login') }}</NuxtLink>
    </p>
  </div>
</template>

<style scoped>
.jwf { flex: 1 1 100%; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px 28px; font-size: 0.875rem; line-height: 1.8; color: rgb(var(--c-muted)); }
.jwf__line { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 6px; margin: 0; }
</style>
