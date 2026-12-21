<script setup lang="ts">
/**
 * Frame of every company workspace page: loads the account's profiles, keeps a startup out of /app/owner (and the
 * reverse), offers to create the profile when there is none, and hands the current one to the page.
 */
import type { WsListing } from '~/types/directory'

const props = defineProps<{ kind: 'startup' | 'owner', title: string, sub?: string, icon?: string }>()
defineSlots<{ default(p: { listing: WsListing }): unknown, actions?(p: { listing: WsListing }): unknown }>()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const localePath = useLocalePath()
const { state, loading, load, current } = useCompany()
useHead({ title: props.title })

onMounted(async () => {
  const w = auth.me?.workspace
  if (w && w !== props.kind && (w === 'startup' || w === 'owner')) {
    await navigateTo(localePath(route.path.replace(`/app/${props.kind}/`, `/app/${w}/`)), { replace: true })
    return
  }
  await load()
})
const mine = computed(() => state.value.listings.filter((l) => l.workspace === props.kind))
const pick = (id: string) => router.replace({ query: { ...route.query, l: id } })
</script>

<template>
  <div>
    <PageHeader :title="title" :sub="sub" :icon="icon">
      <template v-if="current && ($slots.actions || mine.length > 1)" #actions>
        <label v-if="mine.length > 1" class="flex items-center gap-2 text-sm text-white/80"><span class="sr-only">{{ $t('ws.switch') }}</span>
          <select class="input !h-10 !w-auto !py-1" :value="current.id" @change="pick(($event.target as HTMLSelectElement).value)"><option v-for="l in mine" :key="l.id" :value="l.id">{{ l.name }}</option></select>
        </label>
        <slot name="actions" :listing="current" />
      </template>
    </PageHeader>
    <div v-if="!state.loaded && (loading || !state.failed)" class="space-y-4" aria-busy="true"><span class="skeleton block h-40 rounded-3xl" /><div class="grid gap-4 md:grid-cols-3"><span v-for="i in 3" :key="i" class="skeleton h-28 rounded-3xl" /></div></div>
    <EmptyState v-else-if="state.failed" icon="alert" :title="$t('directory.error.title')" :text="$t('directory.error.text')"><AppButton @click="load(true)">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <WsStart v-else-if="!current" :kind="kind" />
    <slot v-else :listing="current" />
  </div>
</template>
