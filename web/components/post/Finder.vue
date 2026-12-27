<script setup lang="ts">
/**
 * Above the media centre's list: a search that answers while typing, the companies with their logos and how many
 * articles each has, the topic, and the order. Every choice goes to the address (useMediaList).
 */
import type { MediaChoice, MediaList } from '~/composables/useMediaList'

const props = defineProps<{ list: MediaList }>()
const l = props.list
const { t } = useI18n()
const { number } = useFormat()
const uid = useId()

const term = ref(l.ask.value.q ?? '')
// back, forward and «clear» change the words from outside; a space still being typed is left alone
watch(() => l.ask.value.q, (v) => { if ((v ?? '') !== term.value.trim()) term.value = v ?? '' })
const send = () => { if (term.value.trim() !== (l.ask.value.q ?? '')) void l.set({ q: term.value.trim() }, { replace: true }) }
const typing = useDebounceFn(send, 280)
const field = ref<HTMLInputElement | null>(null)
/** Enter closes a phone's keyboard, so the results below are in view. */
const submit = () => { send(); if (matchMedia('(pointer: coarse)').matches) field.value?.blur() }
const wipe = () => { term.value = ''; send(); field.value?.focus() }

const companies = computed<MediaChoice[]>(() => l.meta.value?.publishers ?? [])
const topics = computed<MediaChoice[]>(() => l.meta.value?.topics ?? [])
const nameOf = (c: MediaChoice) => c.name ?? t('news.council')
// the number beside «all» follows the search and the topic, like the ones beside each company
const all = computed(() => companies.value.reduce((n, c) => n + c.count, 0))
const chosen = computed(() => (companies.value.some((c) => c.key === l.ask.value.publisher) ? l.ask.value.publisher! : ''))
const pick = (key: string) => l.set({ publisher: key })

const rail = ref<HTMLElement | null>(null)
/** On a phone the companies slide sideways: the chosen one (from a shared address) is brought into view. */
const reveal = () => {
  const box = rail.value
  const on = box?.querySelector<HTMLElement>('[aria-pressed="true"]')
  if (box && on && box.scrollWidth > box.clientWidth) box.scrollLeft += on.getBoundingClientRect().left - box.getBoundingClientRect().left - (box.clientWidth - on.offsetWidth) / 2
}
onMounted(() => watch(chosen, () => nextTick(reveal), { immediate: true }))
</script>

<template>
  <form class="mf" role="search" :aria-label="$t('news.find.label')" @submit.prevent="submit">
    <div class="mf__row">
      <label class="mf__search">
        <span class="sr-only">{{ $t('news.find.label') }}</span>
        <UiIcon name="search" />
        <input ref="field" v-model="term" type="search" enterkeyhint="search" autocomplete="off" :placeholder="$t('news.find.placeholder')" @input="typing">
        <button v-if="term" type="button" class="kbd-focus" :aria-label="$t('news.find.wipe')" @click="wipe"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M7 7l10 10M17 7L7 17" /></svg></button>
      </label>
      <div class="mf__picks">
        <label v-if="topics.length > 1" class="mf__pick" :for="`${uid}-topic`"><span>{{ $t('news.find.topic') }}</span>
          <select :id="`${uid}-topic`" class="select-chevron" :value="topics.some((c) => c.key === l.ask.value.topic) ? l.ask.value.topic : ''" @change="l.set({ topic: ($event.target as HTMLSelectElement).value })">
            <option value="">{{ $t('news.find.allTopics') }}</option>
            <option v-for="c in topics" :key="c.key" :value="c.key" :disabled="!c.count && c.key !== l.ask.value.topic">{{ c.name }} ({{ number(c.count) }})</option>
          </select>
        </label>
        <label class="mf__pick" :for="`${uid}-sort`"><span>{{ $t('news.find.sort') }}</span>
          <select :id="`${uid}-sort`" class="select-chevron" :value="l.ask.value.sort === 'newest' ? 'newest' : ''" @change="l.set({ sort: ($event.target as HTMLSelectElement).value })">
            <option value="">{{ $t('news.find.byCompany') }}</option>
            <option value="newest">{{ $t('news.find.newest') }}</option>
          </select>
        </label>
      </div>
    </div>

    <div v-if="companies.length > 1" ref="rail" class="mf__rail" role="group" :aria-label="$t('news.find.company')">
      <button type="button" class="mf__co mf__co--all kbd-focus" :aria-pressed="!chosen" @click="pick('')"><span class="mf__name">{{ $t('news.find.all') }}<small class="num">{{ $t('news.count', { n: number(all) }, all) }}</small></span></button>
      <button v-for="c in companies" :key="c.key" type="button" class="mf__co kbd-focus" :aria-pressed="chosen === c.key" :disabled="!c.count && chosen !== c.key" @click="pick(c.key)">
        <PostPublisherLogo :company="c" />
        <span class="mf__name">{{ nameOf(c) }}<small class="num">{{ $t('news.count', { n: number(c.count) }, c.count) }}</small></span>
      </button>
    </div>
  </form>
</template>

<style scoped>
.mf { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; }
.mf__row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; }
.mf__search { position: relative; display: flex; flex: 1 1 320px; align-items: center; color: rgb(var(--c-muted)); }
.mf__search > svg { position: absolute; inset-inline-start: 18px; pointer-events: none; }
.mf__search input { width: 100%; height: 52px; padding-inline: 50px; border: 1px solid rgb(var(--c-input-border)); border-radius: 999px; background: rgb(var(--c-field)); color: rgb(var(--c-ink)); font-size: 1rem; }
.mf__search input::-webkit-search-cancel-button { display: none; }
.mf__search input:focus { outline: none; border-color: rgb(var(--c-teal-700)); box-shadow: 0 0 0 4px rgba(var(--accent-rgb), 0.25); }
.mf__search button { position: absolute; inset-inline-end: 4px; display: grid; width: 44px; height: 44px; place-items: center; border-radius: 999px; color: rgb(var(--c-muted)); }
.mf__search button:hover { color: rgb(var(--c-ink)); }
.mf__search button svg { width: 18px; height: 18px; }
.mf__picks { display: flex; flex: 0 1 auto; gap: 12px; }
.mf__pick { display: grid; flex: 1 1 0; gap: 4px; min-width: 0; font-size: 13px; color: rgb(var(--c-muted)); }
.mf__pick select { width: 100%; height: 52px; padding-inline: 18px 40px; border: 1px solid rgb(var(--c-input-border)); border-radius: 999px; background-color: rgb(var(--c-field)); color: rgb(var(--c-ink)); font-size: 0.9375rem; text-overflow: ellipsis; }
.mf__pick select:focus-visible { outline: none; border-color: rgb(var(--c-teal-700)); box-shadow: 0 0 0 4px rgba(var(--accent-rgb), 0.25); }
.mf__rail { display: flex; gap: 10px; }
.mf__co { display: flex; flex: 1 1 0; align-items: center; gap: 12px; min-width: 0; min-height: 68px; padding: 8px 10px; border: 1px solid rgb(var(--c-border)); border-radius: 18px; background: rgb(var(--c-surface)); color: rgb(var(--c-ink)); text-align: start; transition: border-color 0.15s ease, background-color 0.15s ease; }
.mf__co--all { flex: 0 1 auto; padding-inline: 20px; }
.mf__co:hover:not(:disabled) { border-color: rgb(var(--c-teal-700)); }
.mf__co:disabled { opacity: 0.5; }
.mf__co[aria-pressed='true'] { border-color: rgb(var(--c-teal-700)); background: rgb(var(--c-teal-50)); box-shadow: inset 0 0 0 1px rgb(var(--c-teal-700)); }
.mf__name { min-width: 0; font-size: 15px; font-weight: 600; line-height: 1.5; }
.mf__name small { display: block; font-size: 13px; font-weight: 400; line-height: 1.5; color: rgb(var(--c-muted)); }
/* narrower than the row needs: the companies slide sideways, the next one always partly in view */
@media (max-width: 1099px) {
  .mf__rail { margin-inline: -2rem; padding: 3px 2rem; overflow-x: auto; scroll-snap-type: x proximity; scroll-padding-inline: 2rem; scrollbar-width: none; }
  .mf__rail::-webkit-scrollbar { display: none; }
  .mf__co { flex: 0 0 auto; scroll-snap-align: start; }
}
@media (min-width: 1100px) {
  .mf__rail { flex-wrap: wrap; }
  .mf__co:not(.mf__co--all) { flex-basis: 200px; }
}
@media (max-width: 767px) {
  .mf__picks { flex: 1 1 100%; }
}
@media (max-width: 639px) {
  .mf__rail { margin-inline: -1rem; padding-inline: 1rem; scroll-padding-inline: 1rem; }
}
@media (prefers-reduced-motion: reduce) { .mf__co { transition: none; } }
</style>
