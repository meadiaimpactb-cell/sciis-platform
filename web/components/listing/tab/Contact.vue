<script setup lang="ts">
import type { ContactTab, ListingProfile } from '~/types/directory'

const props = defineProps<{ data: ContactTab, item: ListingProfile }>()
const emit = defineEmits<{ request: [] }>()
const socials = computed(() => Object.entries(openValue(props.data.socials) ?? {}).filter(([, v]) => v))
const founder = computed(() => openValue(props.data.founder))
const bare = (u: string) => u.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '')
</script>

<template>
  <div class="space-y-8">
    <dl class="grid gap-x-8 gap-y-5 rounded-3xl border border-border bg-surface p-6 sm:grid-cols-2 [&_dt]:text-sm [&_dt]:text-muted">
      <div v-if="data.website"><dt>{{ $t('directory.links.website') }}</dt><dd><ListingGated :value="data.website" inline><template #default="{ value }"><a :href="value as string" target="_blank" rel="noopener nofollow" class="link" dir="ltr">{{ bare(value as string) }}</a></template></ListingGated></dd></div>
      <div v-if="data.email"><dt>{{ $t('common.email') }}</dt><dd><ListingGated :value="data.email" inline><template #default="{ value }"><a :href="`mailto:${value}`" class="link break-all" dir="ltr">{{ value }}</a></template></ListingGated></dd></div>
      <div v-if="data.phone"><dt>{{ $t('directory.contact.phone') }}</dt><dd><ListingGated :value="data.phone" inline><template #default="{ value }"><a :href="`tel:${value}`" class="link num" dir="ltr">{{ value }}</a></template></ListingGated></dd></div>
      <div v-if="socials.length"><dt>{{ $t('directory.contact.socials') }}</dt><dd class="flex flex-wrap gap-x-4"><a v-for="[k, u] in socials" :key="k" :href="u" target="_blank" rel="noopener nofollow" class="link">{{ $t(`directory.links.${k}`) }}</a></dd></div>
    </dl>
    <section class="rounded-3xl border border-border bg-surface p-6">
      <h3 class="card-title">{{ $t('directory.contact.founder') }}</h3>
      <p v-if="founder" class="mt-2 text-text"><b class="text-ink">{{ founder.name }}</b><br><a v-if="founder.email" :href="`mailto:${founder.email}`" class="link" dir="ltr">{{ founder.email }}</a><template v-if="founder.phone"><i class="sep" aria-hidden="true" /><a :href="`tel:${founder.phone}`" class="link num" dir="ltr">{{ founder.phone }}</a></template></p>
      <ListingLocked v-else class="mt-3" shape="none" :reason="lockOf(data.founder) ?? 'request'" :title="$t('directory.contact.founderLocked')" @request="emit('request')" />
    </section>
    <ListingGated :value="data.address"><template #default="{ value }"><ListingMapBox v-if="value.text || value.lat" :point="value" /></template></ListingGated>
    <ListingContactForm :item="item" />
  </div>
</template>
