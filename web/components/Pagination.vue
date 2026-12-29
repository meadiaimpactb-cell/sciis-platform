<script setup lang="ts">
/**
 * Pages of a list: previous, the numbers, next, in one bar. There are always seven places in it, so «next» stays under
 * the finger while the numbers change. Where the bar has no room (phones, narrow panels) the numbers become a list to
 * jump from. `perPage`, when known, says which results are on this page. `quiet` leaves out the line that says how many
 * results there are (a list whose size is not to be shown); a screen reader still hears which page opened.
 */
const props = defineProps<{ page: number; lastPage: number; total: number; perPage?: number; quiet?: boolean }>()
const emit = defineEmits<{ 'update:page': [page: number] }>()
const { number } = useFormat()

const places = computed<(number | null)[]>(() => {
  const { page: p, lastPage: n } = props
  if (n <= 7) return Array.from({ length: n }, (_, i) => i + 1)
  if (p <= 4) return [1, 2, 3, 4, 5, null, n]
  if (p >= n - 3) return [1, null, n - 4, n - 3, n - 2, n - 1, n]
  return [1, null, p - 1, p, p + 1, null, n]
})
const from = computed(() => (props.perPage ? (props.page - 1) * props.perPage + 1 : 0))
const to = computed(() => (props.perPage ? Math.min(props.total, props.page * props.perPage) : 0))
const go = (p: number) => { if (p >= 1 && p <= props.lastPage && p !== props.page) emit('update:page', p) }
</script>

<template>
  <nav v-if="lastPage > 1" class="pgn" :aria-label="$t('common.pages')">
    <div class="pgn__bar">
      <button type="button" class="pgn__step kbd-focus" :disabled="page <= 1" @click="go(page - 1)"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6" /></svg><span>{{ $t('common.previous') }}</span></button>
      <ol class="pgn__list">
        <li v-for="(p, i) in places" :key="p ?? `gap-${i}`">
          <button v-if="p" type="button" class="pgn__no num kbd-focus" :aria-current="p === page ? 'page' : undefined" :aria-label="$t('common.pageOf', { page: number(p), total: number(lastPage) })" @click="go(p)">{{ number(p) }}</button>
          <span v-else class="pgn__gap" aria-hidden="true">…</span>
        </li>
      </ol>
      <label class="pgn__jump"><span class="sr-only">{{ $t('common.goToPage') }}</span>
        <select class="select-chevron num" :value="page" @change="go(Number(($event.target as HTMLSelectElement).value))"><option v-for="p in lastPage" :key="p" :value="p">{{ $t('common.pageOf', { page: number(p), total: number(lastPage) }) }}</option></select>
      </label>
      <button type="button" class="pgn__step kbd-focus" :disabled="page >= lastPage" @click="go(page + 1)"><span>{{ $t('common.next') }}</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg></button>
    </div>
    <p v-if="quiet" class="sr-only" aria-live="polite">{{ $t('common.pageOf', { page: number(page), total: number(lastPage) }) }}</p>
    <p v-else class="pgn__sum num" aria-live="polite">{{ perPage ? $t('common.rangeOf', { from: number(from), to: number(to), total: number(total) }) : $t('common.resultCount', { n: number(total) }) }}</p>
  </nav>
</template>

<style scoped>
.pgn { container-type: inline-size; display: grid; grid-template-columns: minmax(0, 1fr); justify-items: center; gap: 10px; }
.pgn__bar { display: flex; align-items: center; justify-content: space-between; gap: 6px; max-width: 100%; padding: 5px; border: 1px solid rgb(var(--c-border)); border-radius: 999px; background: rgb(var(--c-surface)); }
.pgn__list { display: flex; align-items: center; gap: 2px; margin: 0; padding: 0; list-style: none; }
.pgn__no, .pgn__gap { display: grid; min-width: 44px; height: 44px; padding-inline: 6px; place-items: center; border-radius: 999px; font-size: 15px; font-weight: 500; color: rgb(var(--c-ink)); }
.pgn__gap { min-width: 28px; padding: 0; color: rgb(var(--c-muted)); }
.pgn__no { transition: background-color 0.15s ease; }
.pgn__no:hover { background: rgb(var(--c-ink) / 0.07); }
.pgn__no[aria-current] { background: rgb(var(--c-ink)); color: rgb(var(--c-surface)); font-weight: 700; cursor: default; }
.pgn__step { display: inline-flex; align-items: center; gap: 6px; height: 44px; padding-inline: 14px; border-radius: 999px; font-size: 15px; font-weight: 600; color: rgb(var(--c-ink)); transition: background-color 0.15s ease; }
.pgn__step:hover:not(:disabled) { background: rgb(var(--c-ink) / 0.07); }
.pgn__step:disabled { opacity: 0.4; cursor: default; }
.pgn__step svg { width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
[dir='rtl'] .pgn__step svg { transform: scaleX(-1); }
.pgn__jump { display: none; }
.pgn__jump select { height: 44px; padding-inline-start: 16px; border-radius: 999px; background-color: rgb(var(--c-ink) / 0.05); color: rgb(var(--c-ink)); font-size: 15px; font-weight: 600; }
.pgn__jump select:focus-visible { outline: 3px solid rgba(var(--accent-rgb), 0.55); outline-offset: 1px; }
.pgn__sum { font-size: 14px; line-height: 1.6; color: rgb(var(--c-muted)); }
@container (max-width: 599px) {
  .pgn__list { display: none; }
  .pgn__jump { display: block; }
  .pgn__bar { width: 100%; max-width: 26rem; }
}
/* a card on a small phone: the arrows alone, their words are still read out */
@container (max-width: 339px) {
  .pgn__step { position: relative; width: 44px; padding: 0; justify-content: center; }
  .pgn__step span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
  .pgn__jump { min-width: 0; }
  .pgn__jump select { max-width: 100%; }
}
@media (prefers-reduced-motion: reduce) { .pgn__no, .pgn__step { transition: none; } }
</style>
