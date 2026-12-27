<script setup lang="ts">
/**
 * Search of the site from the header: a full-screen sheet on phones, a dialog on wider screens. Shows up to four
 * companies, four opportunities and four articles of the media centre while typing; Enter opens the full results of the
 * first kind that found something.
 */
import type { ContentItem } from '~/types/api'
import type { ListingCard } from '~/types/directory'

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()
const api = useApi()
const localePath = useLocalePath()
const { date } = useFormat()
const { title: titleOf } = useContentText()
const { moduleOpen } = usePlatformContact()
/** The directories the council keeps open (admin → settings → «أقسام الموقع»). */
const kinds = computed(() => (['startups', 'opportunities'] as const).filter((k) => moduleOpen(`/${k}`)))
const q = ref('')
const busy = ref(false)
const found = ref<{ startups: ListingCard[], opportunities: ListingCard[], news: ContentItem[], newsTotal: number } | null>(null)
const input = ref<HTMLInputElement | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined
let seq = 0
/** The words the shown results belong to. */
let answered = ''

const run = async () => {
  const words = q.value.trim()
  if (words.length < 2) { seq++; busy.value = false; found.value = null; answered = ''; return }
  const mine = ++seq
  busy.value = true
  const get = (kind: 'startups' | 'opportunities') => (kinds.value.includes(kind) ? api.get<{ data: ListingCard[] }>(`/directory/${kind}`, { q: words, per_page: 4 }).then((r) => r.data).catch(() => []) : Promise.resolve([]))
  const articles = api.get<{ data: ContentItem[], meta: { total: number } }>('/public/media', { q: words, per_page: 4 }).catch(() => ({ data: [], meta: { total: 0 } }))
  const [startups, opportunities, news] = await Promise.all([get('startups'), get('opportunities'), articles])
  if (mine !== seq) return
  found.value = { startups, opportunities, news: news.data, newsTotal: news.meta.total }
  answered = words
  busy.value = false
}
watch(q, () => { clearTimeout(timer); timer = setTimeout(run, 280) })
watch(() => props.open, async (v) => {
  if (!v) return
  await nextTick()
  input.value?.focus()
})
const go = (kind: 'startups' | 'opportunities' | 'news') => {
  emit('close')
  return navigateTo({ path: localePath(`/${kind}`), query: q.value.trim() ? { q: q.value.trim() } : {} })
}
const total = computed(() => (found.value ? found.value.startups.length + found.value.opportunities.length + found.value.news.length : 0))
/** Enter pressed before the answer came: wait for it, then open the results. */
const enter = async () => {
  if (answered !== q.value.trim()) { clearTimeout(timer); await run() }
  const f = answered === q.value.trim() ? found.value : null
  const kind = f && [...kinds.value, 'news' as const].find((k) => f[k].length)
  if (kind) return go(kind)
}
</script>

<template>
  <Modal :open="open" :title="$t('nav.search.title')" size="md" @close="emit('close')">
    <form role="search" @submit.prevent="enter">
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
        <section v-if="found.news.length" class="mt-5">
          <h3 class="mb-2 text-sm font-semibold text-muted">{{ $t('nav.search.news') }}</h3>
          <ul class="divide-y divide-border rounded-2xl border border-border">
            <li v-for="n in found.news" :key="`${n.kind}-${n.id}`"><NuxtLink :to="$localePath(postPath(n))" class="flex items-center gap-3 px-4 py-3 hover:bg-ink/5" @click="emit('close')">
              <span class="grid h-11 w-16 shrink-0 place-items-center overflow-hidden rounded-lg bg-ink/5 text-muted"><img v-if="n.meta?.cover?.url" :src="n.meta.cover.url" alt="" width="64" height="44" class="h-full w-full object-cover" decoding="async"><UiIcon v-else name="file" /></span>
              <span class="min-w-0"><span class="line-clamp-2 font-medium leading-6 text-ink">{{ titleOf(n) }}</span><span class="block truncate text-sm text-muted"><bdi v-if="n.author">{{ n.author.name }}</bdi><i v-if="n.author && n.published_at" class="sep" aria-hidden="true" /><bdi v-if="n.published_at" class="num">{{ date(n.published_at) }}</bdi></span></span>
            </NuxtLink></li>
          </ul>
          <button v-if="found.newsTotal > found.news.length" type="button" class="link mt-1 inline-flex min-h-11 items-center text-sm kbd-focus" @click="go('news')">{{ $t('nav.search.moreNews', { n: found.newsTotal }) }}</button>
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
