<script setup lang="ts">
/**
 * A yearly series as bars or a line, with a one-line summary in words and a table view. One value axis per chart —
 * a measure of another scale (growth, runway) goes into `extras`: the tooltip and the table carry it. Up to three series
 * (navy, teal, mid blue); the years run in the reading direction of the page.
 */
export interface ChartRow { label: string, values: Record<string, number | null>, note?: string | null }
export interface ChartSeries { key: string, label: string }
type Format = 'money' | 'number' | 'percent'
const props = withDefaults(defineProps<{
  title: string
  rows: ChartRow[]
  series: ChartSeries[]
  kind?: 'bar' | 'line'
  format?: Format
  extras?: (ChartSeries & { format: Format | 'months' })[]
  /** table only (small sets with no shape to show) */
  tableOnly?: boolean
}>(), { kind: 'bar', format: 'number', extras: () => [], tableOnly: false })

const { number } = useFormat()
const { moneyText, amount } = useMoney()
const { t, locale } = useI18n()
const rtl = computed(() => locale.value === 'ar')
const view = ref<'chart' | 'table'>(props.tableOnly ? 'table' : 'chart')
const id = useId()

const fmt = (v: number | null | undefined, f: Format | 'months' = props.format) => {
  if (v == null) return '—'
  if (f === 'money') return moneyText(v)
  if (f === 'percent') return `${number(v, { maximumFractionDigits: 1 })}%`
  if (f === 'months') return t('directory.chart.months', { n: number(v) })
  return number(v, { maximumFractionDigits: 0 })
}
const short = (v: number) => (props.format === 'money' ? amount(v) : props.format === 'percent' ? `${number(v)}%` : amount(v))

const box = ref<HTMLElement | null>(null)
const { width: measured } = useElementSize(box)
const W = computed(() => Math.max(260, Math.round(measured.value || 560)))
const H = 240
const PAD = { t: 26, b: 30, axis: 56 }
const top = computed(() => {
  const max = Math.max(1, ...props.rows.flatMap((r) => props.series.map((s) => r.values[s.key] ?? 0)))
  const pow = 10 ** Math.floor(Math.log10(max))
  const nice = [1, 2, 2.5, 5, 10].find((m) => m * pow >= max) ?? 10
  return nice * pow
})
const ticks = computed(() => [0, 0.5, 1].map((f) => ({ v: f * top.value, y: PAD.t + (1 - f) * (H - PAD.t - PAD.b) })))
const y = (v: number) => PAD.t + (1 - v / top.value) * (H - PAD.t - PAD.b)
const plot = computed(() => W.value - PAD.axis)
const band = computed(() => plot.value / Math.max(1, props.rows.length))
/** centre of a year's band, mirrored on right-to-left pages */
const cx = (i: number) => (rtl.value ? W.value - PAD.axis - band.value * (i + 0.5) : PAD.axis + band.value * (i + 0.5))
const barW = computed(() => Math.min(24, (band.value * 0.7) / Math.max(1, props.series.length)))
const barX = (i: number, s: number) => {
  const total = props.series.length * barW.value + (props.series.length - 1) * 2
  const slot = rtl.value ? props.series.length - 1 - s : s
  return cx(i) - total / 2 + slot * (barW.value + 2)
}
const barPath = (x: number, v: number) => {
  const h = Math.max(0, H - PAD.b - y(v))
  const r = Math.min(4, h, barW.value / 2)
  const b = H - PAD.b
  return `M${x} ${b}V${b - h + r}Q${x} ${b - h} ${x + r} ${b - h}H${x + barW.value - r}Q${x + barW.value} ${b - h} ${x + barW.value} ${b - h + r}V${b}Z`
}
const lines = computed(() => props.series.map((s) => {
  const pts = props.rows.map((r, i) => ({ i, v: r.values[s.key] })).filter((p): p is { i: number, v: number } => p.v != null)
  return { key: s.key, pts, d: pts.map((p, k) => `${k ? 'L' : 'M'}${cx(p.i)} ${y(p.v)}`).join('') }
}))
const color = (s: number) => `var(--series-${s + 1})`
const active = ref<number | null>(null)
const tipLeft = computed(() => (active.value == null ? 0 : Math.min(Math.max(cx(active.value), 96), W.value - 96)))

/** «من … في 2022 إلى … في 2024» — the chart in words, for everyone and for screen readers. */
const summary = computed(() => {
  const s = props.series[0]
  const rows = props.rows.filter((r) => r.values[s.key] != null)
  if (!rows.length) return ''
  const a = rows[0]
  const b = rows[rows.length - 1]
  return rows.length === 1
    ? t('directory.chart.one', { label: s.label, value: fmt(a.values[s.key]), year: a.label })
    : t('directory.chart.fromTo', { label: s.label, a: fmt(a.values[s.key]), ya: a.label, b: fmt(b.values[s.key]), yb: b.label })
})
const lastIndex = (key: string) => props.rows.reduce((k, r, i) => (r.values[key] != null ? i : k), -1)
</script>

<template>
  <section class="cbox" :aria-labelledby="`${id}-t`">
    <header class="flex flex-wrap items-start justify-between gap-3">
      <div class="min-w-0"><h3 :id="`${id}-t`" class="text-lg font-bold text-ink">{{ title }}</h3><p v-if="summary" class="mt-1 text-xs text-muted">{{ summary }}</p></div>
      <div v-if="!tableOnly" class="cbox__toggle" role="group" :aria-label="$t('directory.chart.view')">
        <button v-for="v in (['chart', 'table'] as const)" :key="v" type="button" class="kbd-focus" :class="view === v && 'on'" :aria-pressed="view === v" @click="view = v">{{ $t(`directory.chart.${v}`) }}</button>
      </div>
    </header>
    <ul v-if="series.length > 1" class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-text"><li v-for="(s, i) in series" :key="s.key" class="inline-flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-[3px]" :style="{ background: color(i) }" aria-hidden="true" />{{ s.label }}</li></ul>

    <div v-show="view === 'chart'" ref="box" class="relative mt-4" @mouseleave="active = null">
      <svg :width="W" :height="H" :viewBox="`0 0 ${W} ${H}`" class="block max-w-full" role="img" :aria-label="summary">
        <g v-for="k in ticks" :key="k.v">
          <line :x1="rtl ? 0 : PAD.axis" :x2="rtl ? W - PAD.axis : W" :y1="k.y" :y2="k.y" stroke="rgb(var(--c-border))" stroke-width="1" />
          <text :x="rtl ? W - PAD.axis + 8 : PAD.axis - 8" :y="k.y + 4" :text-anchor="rtl ? 'start' : 'end'" class="cbox__tick" direction="ltr">{{ short(k.v) }}</text>
        </g>
        <template v-if="kind === 'bar'">
          <g v-for="(r, i) in rows" :key="r.label">
            <template v-for="(s, k) in series" :key="s.key">
              <path v-if="r.values[s.key] != null" :d="barPath(barX(i, k), r.values[s.key]!)" :fill="color(k)" :opacity="active == null || active === i ? 1 : 0.45" class="cbox__bar" />
            </template>
            <text v-if="series.length === 1 && i === lastIndex(series[0].key)" :x="cx(i)" :y="y(r.values[series[0].key]!) - 8" text-anchor="middle" class="cbox__value" direction="ltr">{{ short(r.values[series[0].key]!) }}</text>
          </g>
        </template>
        <template v-else>
          <g v-for="(l, k) in lines" :key="l.key">
            <path :d="l.d" fill="none" :stroke="color(k)" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
            <circle v-for="p in l.pts" :key="p.i" :cx="cx(p.i)" :cy="y(p.v)" :r="active === p.i ? 6 : 4.500" :fill="color(k)" stroke="rgb(var(--c-surface))" stroke-width="2" />
            <text v-if="l.pts.length" :x="cx(l.pts[l.pts.length - 1].i)" :y="y(l.pts[l.pts.length - 1].v) - 12" text-anchor="middle" class="cbox__value" direction="ltr">{{ short(l.pts[l.pts.length - 1].v) }}</text>
          </g>
        </template>
        <g v-for="(r, i) in rows" :key="`x-${r.label}`">
          <text :x="cx(i)" :y="H - 8" text-anchor="middle" class="cbox__tick" :class="active === i && 'cbox__tick--on'">{{ r.label }}</text>
          <rect :x="cx(i) - band / 2" y="0" :width="band" :height="H" fill="transparent" tabindex="0" class="cbox__hit" :aria-label="`${r.label}: ${series.map((s) => `${s.label} ${fmt(r.values[s.key])}`).join('، ')}`" role="img" @mouseenter="active = i" @focus="active = i" @blur="active = null" @click="active = i" />
        </g>
      </svg>
      <div v-if="active != null && rows[active]" class="cbox__tip" :style="{ left: `${tipLeft}px` }" aria-hidden="true">
        <b>{{ rows[active].label }}</b>
        <span v-for="(s, k) in series" :key="s.key"><i :style="{ background: color(k) }" />{{ s.label }}<em class="num">{{ fmt(rows[active].values[s.key]) }}</em></span>
        <span v-for="e in extras" :key="e.key" v-show="rows[active].values[e.key] != null">{{ e.label }}<em class="num">{{ fmt(rows[active].values[e.key], e.format) }}</em></span>
        <small v-if="rows[active].note">{{ rows[active].note }}</small>
      </div>
    </div>

    <div v-if="view === 'table'" class="mt-4 overflow-x-auto">
      <table class="table-base">
        <caption class="sr-only">{{ title }}</caption>
        <thead><tr><th scope="col">{{ $t('directory.chart.year') }}</th><th v-for="s in [...series, ...extras]" :key="s.key" scope="col">{{ s.label }}</th></tr></thead>
        <tbody><tr v-for="r in rows" :key="r.label"><th scope="row" class="!bg-transparent num">{{ r.label }}</th><td v-for="s in series" :key="s.key" class="num">{{ fmt(r.values[s.key]) }}</td><td v-for="e in extras" :key="e.key" class="num">{{ fmt(r.values[e.key], e.format) }}</td></tr></tbody>
      </table>
    </div>
    <slot />
  </section>
</template>

<style scoped>
.cbox { padding: 24px; border-radius: 22px; background: rgb(var(--c-surface)); border: 1px solid rgb(var(--c-border)); min-width: 0; }
.cbox__toggle { display: inline-flex; padding: 3px; border-radius: 999px; background: rgb(var(--c-navy-50)); }
.cbox__toggle button { min-height: 34px; padding-inline: 14px; border-radius: 999px; font-size: 0.875rem; color: rgb(var(--c-muted)); }
.cbox__toggle button.on { background: rgb(var(--c-surface)); color: rgb(var(--c-ink)); font-weight: 600; box-shadow: 0 1px 3px rgba(var(--shadow-rgb), 0.16); }
.cbox__tick { font-size: 12.5px; fill: rgb(var(--c-muted)); font-family: var(--fb); }
.cbox__tick--on { fill: rgb(var(--c-ink)); font-weight: 600; }
.cbox__value { font-size: 13.5px; font-weight: 600; fill: rgb(var(--c-ink)); font-family: var(--fb); }
.cbox__bar { transition: opacity 0.15s ease; }
.cbox__hit { outline: none; cursor: default; }
.cbox__hit:focus-visible { stroke: rgb(var(--c-teal-700)); stroke-width: 2; }
.cbox__tip { position: absolute; top: 0; transform: translateX(-50%); pointer-events: none; display: grid; gap: 4px; min-width: 180px; padding: 10px 12px; border-radius: 12px; background: var(--tip-bg); color: var(--tip-fg); font-size: 0.8125rem; line-height: 1.3rem; box-shadow: var(--shadow-pop); z-index: 5; }
.cbox__tip span { display: flex; align-items: center; gap: 6px; }
.cbox__tip i { width: 9px; height: 9px; border-radius: 3px; outline: 1px solid rgba(255, 255, 255, 0.5); }
.cbox__tip em { margin-inline-start: auto; padding-inline-start: 14px; font-style: normal; font-weight: 600; }
.cbox__tip small { opacity: 0.8; }
@media (max-width: 480px) { .cbox { padding: 18px; } }
</style>
