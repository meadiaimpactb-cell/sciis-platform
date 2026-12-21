<script setup lang="ts">
import type { Person, TeamTab } from '~/types/directory'

const props = defineProps<{ data: TeamTab }>()
const emit = defineEmits<{ request: [] }>()
const { t } = useI18n()
const groups = computed(() => (['founders', 'board', 'advisors'] as const).map((k) => ({ key: k, people: openValue(props.data[k]) ?? [] as Person[] })).filter((g) => g.people.length))
const headcount = computed(() => (openValue(props.data.headcount) ?? []).map((h) => ({ label: String(h.year), values: { count: h.count } })))
</script>

<template>
  <div class="space-y-10">
    <ListingLocked v-if="isLocked(data.founders)" :reason="data.founders.reason" shape="cards" @request="emit('request')" />
    <ListingSection v-for="g in groups" :key="g.key" :title="$t(`directory.team.${g.key}`)">
      <ul class="grid gap-5 sm:grid-cols-2">
        <li v-for="p in g.people" :key="p.name" class="flex gap-4 rounded-3xl border border-border bg-surface p-5">
          <UserAvatar :name="p.name" :src="p.photo_url" size="lg" />
          <div class="min-w-0"><p class="font-semibold text-ink">{{ p.name }}</p><p v-if="p.role" class="text-sm text-accent-text">{{ p.role }}</p><p v-if="p.bio" class="mt-1 text-sm text-text">{{ p.bio }}</p><a v-if="p.linkedin" :href="p.linkedin" target="_blank" rel="noopener nofollow" class="link mt-1 inline-block text-sm">LinkedIn</a></div>
        </li>
      </ul>
    </ListingSection>
    <ListingGated :value="data.headcount" shape="bars" @request="emit('request')"><ListingChartBox v-if="headcount.length" :title="$t('directory.team.headcount')" :rows="headcount" :series="[{ key: 'count', label: t('directory.team.employees') }]"><ListingSourceTag class="mt-4" :meta="data.meta" /></ListingChartBox></ListingGated>
    <ListingGated :value="data.jobs" shape="rows" @request="emit('request')"><template #default="{ value }"><ListingSection :title="$t('directory.team.jobs')"><ul class="divide-y divide-border rounded-3xl border border-border bg-surface"><li v-for="(j, i) in value" :key="i" class="flex items-center justify-between gap-3 p-5"><span class="font-medium text-ink">{{ j.title }}</span><a v-if="j.url" :href="j.url" target="_blank" rel="noopener nofollow" class="link text-sm">{{ $t('directory.team.apply') }}</a></li></ul></ListingSection></template></ListingGated>
  </div>
</template>
