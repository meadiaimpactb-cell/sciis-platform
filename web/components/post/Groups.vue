<script setup lang="ts">
/**
 * The articles of one page of the media centre: company by company under its logo and name, or one plain list. Rows are
 * always full (postSpans). A company's heading never says how many articles it has (the council's rule); beside it stands
 * the way to that company's articles alone and, from there, the way back to all of them.
 */
import type { ContentItem } from '~/types/api'
import type { MediaChoice, MediaListMeta } from '~/composables/useMediaList'

const props = defineProps<{ items: ContentItem[]; meta: MediaListMeta | null; only?: boolean }>()
defineEmits<{ only: [key: string] }>()
const { t } = useI18n()

interface Group { key: string; company: MediaChoice | null; items: ContentItem[] }
const groups = computed<Group[]>(() => {
  if (props.meta?.sort !== 'grouped') return [{ key: 'all', company: null, items: props.items }]
  const out: Group[] = []
  for (const item of props.items) {
    // pinned articles open the page before any company
    const key = item.is_pinned ? 'pinned' : item.publisher ?? 'council'
    if (out.at(-1)?.key !== key) out.push({ key, company: item.is_pinned ? null : props.meta.publishers.find((p) => p.key === key) ?? null, items: [] })
    out.at(-1)!.items.push(item)
  }
  return out
})
const nameOf = (c: MediaChoice) => c.name ?? t('news.council')
const TWO = { 1: '', 2: 'sm:col-span-2' } as const
const SIX = { 2: 'lg:col-span-2', 3: 'lg:col-span-3', 6: 'lg:col-span-6' } as const
</script>

<template>
  <div class="pgs">
    <section v-for="g in groups" :key="g.key" :aria-labelledby="g.company ? `company-${g.key}` : undefined">
      <header v-if="g.company" class="pgs__head">
        <PostPublisherLogo :company="g.company" />
        <h2 :id="`company-${g.key}`" class="min-w-0 flex-1">{{ nameOf(g.company) }}</h2>
        <button v-if="only" type="button" class="link pgs__only kbd-focus" @click="$emit('only', '')">{{ $t('news.find.all') }}</button>
        <button v-else-if="g.company.count > g.items.length" type="button" class="link pgs__only kbd-focus" @click="$emit('only', g.key)">{{ $t('news.only', { name: nameOf(g.company) }) }}</button>
      </header>
      <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-6">
        <PostCard v-for="(s, i) in postSpans(g.items.length, true)" :key="`${g.items[i]!.kind}-${g.items[i]!.id}`" :item="g.items[i]!" :wide="i === 0" :unsigned="!!g.company?.name" :level="g.company ? 'h3' : 'h2'" :class="[TWO[s.two], SIX[s.six]]" />
      </div>
    </section>
  </div>
</template>

<style scoped>
.pgs { display: grid; grid-template-columns: minmax(0, 1fr); gap: 64px; }
.pgs__head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; margin-bottom: 20px; }
.pgs__head h2 { font: 700 clamp(1.25rem, 1.1rem + 0.6vw, 1.5rem)/1.5 var(--fd); color: rgb(var(--c-ink)); }
.pgs__only { display: inline-flex; align-items: center; min-height: 44px; font-size: 15px; }
@media (max-width: 767px) { .pgs { gap: 48px; } }
</style>
