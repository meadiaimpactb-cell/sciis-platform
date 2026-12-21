<script setup lang="ts">
/**
 * The quick search at the top of a directory: the council's matching criteria side by side, each one tap away, with the
 * number of results as they change. Which criteria appear and in what order: admin → content → «التصفية وطلب الاتصال».
 * Each criterion is a native select laid over its own text, so phones open their own picker.
 */
import type { ListingFilter } from '~/composables/useListingFilters'
import type { ListingList } from '~/composables/useListingList'

const props = defineProps<{ list: ListingList, target: string }>()
const l = props.list
const { t, te } = useI18n()
const { quick, listed } = useListingFilters(l)
const looking = useLookingFor()
const own = (group: string, key: string, fallback: string) => (te(`directory.finder.${group}.${key}`) ? t(`directory.finder.${group}.${key}`) : fallback)
const name = (i: ListingFilter) => own('label', i.key, i.label)
const any = (i: ListingFilter) => own('any', i.key, t('directory.finder.anyValue'))
const value = (i: ListingFilter) => l.query.value[i.param!] ?? ''
const shown = (i: ListingFilter) => {
  const v = value(i).split(',').filter(Boolean)
  if (!v.length) return any(i)
  return v.length > 1 ? t('directory.finder.several', { n: v.length }) : i.options?.find((o) => o.key === v[0])?.label ?? v[0]!
}
const active = computed(() => quick.value.filter((i) => value(i)))
const choose = (i: ListingFilter, v: string) => l.set({ [i.param!]: v || null }, { replace: true })
const clear = () => l.set(Object.fromEntries(quick.value.map((i) => [i.param!, null])), { replace: true })
const total = computed(() => l.meta.value?.total ?? 0)
// what was looked for goes along to the sign-up and the investment profile
watch(() => [l.query.value.category, l.query.value.region, l.query.value.stage], ([category, region, stage]) => {
  if (import.meta.client && (category || region || stage)) looking.keep({ category: category ?? l.fixed.category, region, stage })
})
const show = () => document.getElementById(props.target)?.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
</script>

<template>
  <section v-if="quick.length" class="finder" :aria-label="$t(`directory.finder.title.${l.kind}`)">
    <h2 class="finder__title">{{ $t(`directory.finder.title.${l.kind}`) }}</h2>
    <div class="finder__row">
      <label v-for="i in quick" :key="i.key" class="finder__cell" :class="value(i) && 'finder__cell--on'">
        <span class="finder__name">{{ name(i) }}</span>
        <span class="finder__value" aria-hidden="true"><span class="truncate">{{ shown(i) }}</span><UiIcon name="chevron-down" /></span>
        <select :value="value(i)" @change="choose(i, ($event.target as HTMLSelectElement).value)">
          <option value="">{{ any(i) }}</option>
          <option v-if="value(i).includes(',')" :value="value(i)">{{ shown(i) }}</option>
          <option v-for="o in i.options" :key="o.key" :value="o.key">{{ o.label }}</option>
        </select>
      </label>
    </div>
    <div class="finder__end">
      <p role="status" aria-live="polite"><template v-if="listed === false">{{ $t(`directory.finder.nothing.${l.kind}`) }}</template><template v-else-if="active.length && !l.loading.value">{{ total ? $t('directory.results', { n: total }, total) : $t('directory.finder.noMatch') }}</template><template v-else>{{ $t('directory.finder.hint') }}</template></p>
      <button v-if="active.length" type="button" class="link min-h-11 px-1 text-sm kbd-focus" @click="clear">{{ $t('directory.finder.clear') }}</button>
      <AppButton v-if="active.length" class="ms-auto max-sm:w-full" :loading="l.loading.value" @click="show">{{ $t(total ? 'directory.finder.show' : 'directory.finder.next') }}</AppButton>
    </div>
  </section>
</template>

<style scoped>
.finder { padding: clamp(18px, 2.4vw, 28px); border-radius: 22px; border: 1px solid rgb(var(--c-border)); background: rgb(var(--c-surface)); }
.finder__title { font: 700 1.1875rem/1.6 var(--fd); color: rgb(var(--c-ink)); }
.finder__row { display: grid; margin-top: 14px; grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr)); border-block: 1px solid rgba(var(--fg-rgb), 0.16); }
.finder__cell { position: relative; display: block; min-width: 0; padding: 14px 18px; cursor: pointer; transition: background-color 180ms ease-out; }
.finder__cell + .finder__cell { border-inline-start: 1px solid rgba(var(--fg-rgb), 0.16); }
.finder__cell:hover { background: rgba(var(--accent-rgb), 0.08); }
.finder__name { display: block; font-size: 0.8125rem; line-height: 1.4rem; color: rgb(var(--c-muted)); }
.finder__value { display: flex; align-items: center; justify-content: space-between; gap: 8px; font-size: 1rem; line-height: 1.75rem; color: rgb(var(--c-ink)); }
.finder__value svg { flex: none; width: 16px; height: 16px; color: rgb(var(--c-muted)); }
.finder__cell--on { box-shadow: inset 0 -3px 0 rgb(var(--accent-rgb)); }
.finder__cell--on .finder__value { font-weight: 600; }
.finder__cell select { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; font-size: 1rem; }
.finder__cell select option { color: #24306c; background: #fff; }
.finder__cell:focus-within { outline: 2px solid var(--accent-text); outline-offset: -2px; }
.finder__end { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; min-height: 48px; margin-top: 14px; font-size: 0.9375rem; line-height: 1.75rem; color: var(--t2); }
@media (max-width: 639px) {
  .finder__row { grid-template-columns: minmax(0, 1fr); }
  .finder__cell { padding-inline: 4px; }
  .finder__cell + .finder__cell { border-inline-start: 0; border-top: 1px solid rgba(var(--fg-rgb), 0.12); }
}
</style>
