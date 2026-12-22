<script setup lang="ts">
/**
 * Search of the directory from the header: a full-screen sheet on phones, a dialog on wider screens. Shows up to four
 * companies and four opportunities while typing; Enter opens the startups directory filtered by the words.
 */
import type { ListingCard } from '~/types/directory'

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()
const api = useApi()
const localePath = useLocalePath()
const { moduleOpen } = usePlatformContact()
/** The directories the council keeps open (admin → settings → «أقسام الموقع»). */
const kinds = computed(() => (['startups', 'opportunities'] as const).filter((k) => moduleOpen(`/${k}`)))
const q = ref('')
const busy = ref(false)
const found = ref<{ startups: ListingCard[], opportunities: ListingCard[] } | null>(null)
const input = ref<HTMLInputElement | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined
let seq = 0

const run = async () => {
  const words = q.value.trim()
  if (words.length < 2) { found.value = null; return }
  const mine = ++seq
  busy.value = true
  const get = (kind: 'startups' | 'opportunities') => (kinds.value.includes(kind) ? api.get<{ data: ListingCard[] }>(`/directory/${kind}`, { q: words, per_page: 4 }).then((r) => r.data).catch(() => []) : Promise.resolve([]))
  const [startups, opportunities] = await Promise.all([get('startups'), get('opportunities')])
  if (mine !== seq) return
  found.value = { startups, opportunities }
  busy.value = false
}
watch(q, () => { clearTimeout(timer); timer = setTimeout(run, 280) })
watch(() => props.open, async (v) => {
  if (!v) return
  await nextTick()
  input.value?.focus()
})
const go = (kind: 'startups' | 'opportunities') => {
  emit('close')
  return navigateTo({ path: localePath(`/${kind}`), query: q.value.trim() ? { q: q.value.trim() } : {} })
}
const total = computed(() => (found.value ? found.value.startups.length + found.value.opportunities.length : 0))
</script>

<template>
  <Modal :open="open" :title="$t('nav.search.title')" size="md" @close="emit('close')">
    <form role="search" @submit.prevent="kinds[0] && go(kinds[0])">
      <label class="sr-only" for="site-search">{{ $t('nav.search.label') }}</label>
      <div class="relative">
        <UiIcon name="search" class="pointer-events-none absolute start-4 top-1/2 -translate-y-1/2 text-muted" />
        <input id="site-search" ref="input" v-model="q" type="search" class="input !h-12 !ps-11" :placeholder="$t('nav.search.placeholder')" autocomplete="off" data-autofocus>
      </div>
    </form>
    <div class="mt-4 min-h-[8rem]" aria-live="polite">
      <p v-if="busy" class="text-sm text-muted">{{ $t('components.results.searching') }}</p>
      <template v-else-if="found">
        <p v-if="!total" class="text-sm text-muted">{{ $t('nav.search.none') }}</p>
        <section v-for="kind in kinds" v-show="found[kind].length" :key="kind" class="mt-3">
          <h3 class="mb-2 text-sm font-semibold text-muted">{{ $t(`nav.search.${kind}`) }}</h3>
          <ul class="divide-y divide-border rounded-2xl border border-border">
            <li v-for="i in found[kind]" :key="i.id"><NuxtLink :to="$localePath(i.path ?? `/${kind}`)" class="flex items-center gap-3 px-4 py-3 hover:bg-ink/5" @click="emit('close')"><ListingLogo :src="i.logo_url" :name="openValue(i.name)" :size="36" /><span class="min-w-0"><span class="block truncate font-medium text-ink">{{ openValue(i.name) ?? $t('directory.hiddenName') }}</span><span class="block truncate text-sm text-muted">{{ i.tagline }}</span></span></NuxtLink></li>
          </ul>
        </section>
      </template>
      <p v-else class="text-sm text-muted">{{ $t('nav.search.hint') }}</p>
    </div>
    <template #footer>
      <AppButton v-if="kinds.includes('opportunities')" :variant="kinds.length > 1 ? 'secondary' : 'primary'" @click="go('opportunities')">{{ $t('nav.search.allOpportunities') }}</AppButton>
      <AppButton v-if="kinds.includes('startups')" @click="go('startups')">{{ $t('nav.search.allStartups') }}</AppButton>
    </template>
  </Modal>
</template>
