<script setup lang="ts">
/**
 * The nine published stages of every project as one journey: four stops (who works on each), the stages on a line, and
 * for the chosen stage what happens in it and its published time limit. Names come from the CMS (home → stages); a
 * list the council rewrites to another length has no matching explanations, so it shows its numbered names only.
 */
const props = defineProps<{ label: string; items: string[] }>()
const { t, te } = useI18n()

const STOPS = [3, 2, 3, 1] // stages in each stop
const ICONS = ['user', 'shield', 'folder', 'search', 'globe', 'heart', 'lock', 'users', 'chart']
const rich = computed(() => props.items.length === ICONS.length)
const stages = computed(() => props.items.map((name, i) => {
  let stop = 0
  let first = 0
  while (i >= first + STOPS[stop]!) first += STOPS[stop++]!
  const time = `landing.stages.times.${i + 1}`
  return { name, icon: ICONS[i]!, stop: stop + 1, span: STOPS[stop]!, opens: i === first, detail: t(`landing.stages.details.${i + 1}`), time: te(time) ? t(time) : null }
}))
const active = ref(0)
const uid = useId()
const buttons = ref<HTMLElement[]>([])
// the journey unfolds stage by stage the first time it comes onto the screen
const trip = ref<HTMLElement | null>(null)
const enter = useEnter(trip, { margin: '0px 0px -22% 0px' })
const settled = ref(false)
watch(enter, (state) => { if (state === 'in') setTimeout(() => { settled.value = true }, 2400) })
const go = (i: number) => {
  active.value = i
  nextTick(() => buttons.value[i]?.focus({ preventScroll: true }))
}
</script>

<template>
  <div class="stages">
    <div class="site-wrap stages__inner">
      <div class="stages__head">
        <h2 class="stages__label">{{ label }}</h2>
        <p v-if="rich" class="stages__hint">{{ $t('landing.stages.hint') }}</p>
      </div>

      <ol v-if="rich" ref="trip" class="trip" :class="!settled && enter !== 'rest' && (enter === 'armed' ? 'trip--armed' : 'trip--armed trip--go')">
        <li v-for="(s, i) in stages" :key="i" class="trip__stage" :style="{ '--col': i + 1 }">
          <p v-if="s.opens" class="trip__stop" :class="s.stop === stages[active]!.stop && 'is-on'" :style="{ '--span': s.span }">
            <strong>{{ $t(`landing.stages.phases.${s.stop}.title`) }}</strong>
            <span>{{ $t(`landing.stages.phases.${s.stop}.who`) }}</span>
          </p>
          <button
            :ref="(el) => { if (el) buttons[i] = el as HTMLElement }" type="button" class="trip__btn kbd-focus" :class="{ 'is-on': i === active, 'is-past': i < active }"
            :aria-expanded="i === active" :aria-controls="`${uid}-${i}`" @click="active = i"
          >
            <span class="trip__dot"><UiIcon :name="s.icon" /></span>
            <span class="trip__name"><b>{{ i + 1 }}</b>{{ s.name }}</span>
          </button>
          <div :id="`${uid}-${i}`" class="trip__panel" :hidden="i !== active">
            <p class="trip__text">{{ s.detail }}</p>
            <dl class="trip__facts">
              <div><dt>{{ $t('landing.stages.who') }}</dt><dd>{{ $t(`landing.stages.phases.${s.stop}.who`) }}</dd></div>
              <div v-if="s.time"><dt>{{ $t('landing.stages.time') }}</dt><dd>{{ s.time }}</dd></div>
            </dl>
            <div class="trip__nav">
              <button type="button" class="site-icon-btn kbd-focus" :disabled="i === 0" :aria-label="$t('landing.stages.previous')" @click="go(i - 1)"><svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="ltr:rotate-180" aria-hidden="true"><path d="M8 4l6 6-6 6" /></svg></button>
              <button type="button" class="site-icon-btn kbd-focus" :disabled="i === stages.length - 1" :aria-label="$t('landing.stages.next')" @click="go(i + 1)"><svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="rtl:rotate-180" aria-hidden="true"><path d="M8 4l6 6-6 6" /></svg></button>
            </div>
          </div>
        </li>
      </ol>

      <ol v-else class="plain"><li v-for="(name, i) in items" :key="i"><b>{{ i + 1 }}</b>{{ name }}</li></ol>
    </div>
  </div>
</template>

<style scoped>
.stages { background: var(--bg-footer); --line: rgb(127 211 201 / 0.3); }
.stages__inner { padding-block: 44px 48px; }
.stages__head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 4px 32px; }
.site-surface .stages__label { font: 700 var(--fs-heading)/1.6 var(--fd); }
.stages__hint { font: 400 var(--fs-small)/1.7 var(--fb); color: var(--t3); }
.trip { list-style: none; margin: 28px 0 0; padding: 0; }
.trip__stop strong { display: block; font: 700 var(--fs-desc)/1.6 var(--fd); color: var(--fg); }
.trip__stop span { font: 400 var(--fs-small)/1.6 var(--fb); color: var(--t3); }
.trip__stop.is-on strong { color: var(--accent-hi); }
.trip__btn { position: relative; color: var(--t2); font: 500 var(--fs-small)/1.55 var(--fb); }
.trip__dot { position: relative; z-index: 1; display: grid; place-items: center; flex: none; width: 52px; height: 52px; border-radius: 50%; border: 1.5px solid var(--line); background: var(--bg-footer); color: var(--accent-hi); transition: background-color 0.2s, border-color 0.2s, color 0.2s; }
.trip__dot :deep(svg) { width: 22px; height: 22px; }
.trip__name b { font-weight: 600; color: var(--accent-hi); margin-inline-end: 6px; }
.trip__btn:hover .trip__dot, .is-past .trip__dot { border-color: var(--accent-hi); }
.trip__btn:hover, .trip__btn.is-on { color: var(--fg); }
.trip__btn.is-on .trip__name { font-weight: 600; }
.trip__btn.is-on .trip__dot { background: var(--accent-hi); border-color: var(--accent-hi); color: var(--bg-footer); }
.trip__panel[hidden] { display: none; }
.trip__text { font: 400 var(--fs-lead)/1.8 var(--fb); color: var(--fg); }
.trip__facts { display: flex; flex-wrap: wrap; gap: 12px 40px; margin: 0; }
.trip__facts dt { font: 400 var(--fs-small)/1.6 var(--fb); color: var(--t3); }
.trip__facts dd { margin: 0; font: 600 var(--fs-body)/1.7 var(--fb); color: var(--fg); }
.trip__nav { display: flex; gap: 8px; }
.trip__nav button:disabled { opacity: 0.35; cursor: default; }
.plain { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 16px 12px; list-style: none; margin: 18px 0 0; padding: 0; font: 500 var(--fs-small)/1.6 var(--fb); color: var(--t2); }
.plain b { display: block; font-size: 17px; color: var(--fg); }

/* wide: stops on the first row, the stages on one line, the explanation across the full width under them */
@media (min-width: 1024px) {
  .trip { display: grid; grid-template-columns: repeat(9, minmax(0, 1fr)); }
  .trip__stage { display: contents; }
  .trip__stop { grid-row: 1; grid-column: var(--col) / span var(--span); margin-inline-end: 20px; padding-bottom: 14px; margin-bottom: 26px; border-bottom: 2px solid var(--line); transition: border-color 0.2s; }
  .trip__stop.is-on { border-color: var(--accent-hi); }
  .trip__btn { grid-row: 2; grid-column: var(--col); display: flex; flex-direction: column; align-items: flex-start; gap: 12px; padding-inline-end: 12px; text-align: start; }
  .trip__btn::before { content: ''; position: absolute; top: 25px; inset-inline: 0; height: 2px; background: var(--line); }
  .trip__btn.is-past::before { background: var(--accent-hi); }
  .trip__stage:last-child .trip__btn::before { display: none; }
  .trip__panel { grid-row: 3; grid-column: 1 / -1; display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: 24px 48px; min-height: 112px; margin-top: 28px; padding: 22px 28px; border-radius: 16px; background: var(--bg0); }
}

/* narrow: the same journey top to bottom, the explanation opens under its stage */
@media (max-width: 1023px) {
  .stages__inner { padding-block: 36px 40px; }
  .trip { margin-top: 20px; }
  .trip__stop { padding: 16px 0 6px; }
  .trip__stage:first-child .trip__stop { padding-top: 0; }
  .trip__btn { display: flex; align-items: center; gap: 14px; width: 100%; padding-block: 5px; text-align: start; font-size: var(--fs-body); }
  .trip__dot { width: 42px; height: 42px; }
  .trip__dot :deep(svg) { width: 19px; height: 19px; }
  .trip__stage { position: relative; }
  .trip__btn::before { content: ''; position: absolute; inset-inline-start: 20px; top: 26px; bottom: -26px; width: 2px; background: var(--line); }
  .trip__stage:last-child .trip__btn::before, .trip__stage:has(+ .trip__stage .trip__stop) .trip__btn::before { display: none; }
  .trip__panel { display: grid; gap: 12px; margin: 4px 0 10px; padding-inline-start: 56px; }
  .trip__text { font-size: var(--fs-body); }
  .trip__nav { display: none; }
}
/* arrival: the stops are named, then each stage's circle appears and its line is drawn to the next one */
.trip--armed .trip__dot { opacity: 0; transform: scale(0.55); }
.trip--armed .trip__name, .trip--armed .trip__stop, .trip--armed .trip__panel { opacity: 0; transform: translate3d(0, 10px, 0); }
.trip--armed .trip__btn::before { transform: scaleX(0); }
[dir='rtl'] .trip--armed .trip__btn::before { transform-origin: right center; }
[dir='ltr'] .trip--armed .trip__btn::before { transform-origin: left center; }
.trip--go .trip__dot, .trip--go .trip__name, .trip--go .trip__stop, .trip--go .trip__panel, .trip--go .trip__btn::before { opacity: 1; transform: none; transition: opacity 600ms cubic-bezier(0.22, 1, 0.36, 1), transform 800ms cubic-bezier(0.22, 1, 0.36, 1); transition-delay: calc(var(--col) * 85ms); }
.trip--go .trip__btn::before { transition-delay: calc(var(--col) * 85ms + 120ms); }
.trip--go .trip__panel { transition-delay: 950ms; }
@media (max-width: 1023px) {
  [dir] .trip--armed .trip__btn::before { transform: scaleY(0); transform-origin: center top; }
  [dir] .trip--go .trip__btn::before { transform: none; }
}
@media (prefers-reduced-motion: reduce) { .trip__dot, .trip__stop { transition: none; } }
</style>
