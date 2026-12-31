<script setup lang="ts">
/**
 * The lit openings of the Najdi façade in the home photograph (najdi-evening), drawn over it so they can be put out
 * and lit again. The photograph itself shows every lamp burning: this layer covers each opening with a shadow
 * (multiplied into the picture, so the wall's grain stays) and lifts the shadows one after another when the page
 * opens, along the way someone walking through the house would light them. Afterwards a lamp wavers now and then
 * for a short while, and the ones near the pointer burn brighter.
 *
 * Nothing is lit before the photograph itself has arrived and the page is alive (`is-on`): a lamp catching over an
 * empty wall would be a fault, a house that waits a moment in the dusk is not. The stage says when the first lamp is
 * due, counted from the page's first paint (`--lamps-t0`); whatever of that has already passed is taken off.
 *
 * The shapes are in the photograph's own pixels (1536 x 1024) and the layer is laid out exactly as the picture is
 * (cover, around the same focal point), so they stay on the openings at every screen size. Only this photograph has
 * them: a photo uploaded in the panel shows as it is.
 */
import { SITE_PHOTOS } from '~/utils/sitePhotos'

const props = defineProps<{ live: boolean }>()

const PHOTO = SITE_PHOTOS['najdi-evening']
// apex, lower corner, lower corner of each opening, then the moment it lights (ms after the first one)
const LAMPS: [string, number][] = [
  // the three on the low wall beside the entrance, from the ground up
  ['318.5,666.5 307,699.5 331,699.5', 0],
  ['318.5,624.5 307,655.5 331,655.5', 150],
  ['318.5,582.5 307,613.5 330.5,613.5', 280],
  // the row over the doorway, across the tower
  ['564,481 548.5,520.5 580,520.5', 560],
  ['608,486 592.5,523.5 622.5,523.5', 680],
  ['650,488.5 635.5,525.5 664.5,525.5', 790],
  ['692.5,492.5 677.5,529.5 706.5,529.5', 890],
  ['733,496 718.5,531.5 746.5,531.5', 980],
  ['773,498.5 759.5,534.5 788.5,534.5', 1060],
  // the pyramid above it: three, two, then the one at the top
  ['617.5,396 604.5,425 629.5,425', 1340],
  ['665.5,400.5 653,429.5 677.5,429.5', 1430],
  ['715.5,406.5 703,435 727,435', 1510],
  ['639,355 627,384 651,384', 1700],
  ['690,361 677.5,389.5 701.5,389.5', 1780],
  ['663,314 650.5,344 675.5,344', 1990],
  // the low wing at the far side
  ['905,675 894.5,701.5 915.5,701.5', 2240],
  ['933.5,675 923,701.5 944,701.5', 2310],
  ['962.5,675.5 952,702 973,702', 2370],
  ['992.5,676 982,702.5 1003,702.5', 2420],
  ['1084,678 1073.5,704 1094.5,704', 2470],
]

const root = ref<HTMLElement | null>(null)
const lit = ref(false)
// a page the visitor landed on has been on screen since its first paint; one they walked to starts counting here
const landed = import.meta.client && useNuxtApp().isHydrating
const dim = ref(-1) // the lamp that wavers just now
const near = ref<number[]>([]) // how strongly each lamp answers the pointer (0 to 1)
let waver: ReturnType<typeof setTimeout> | undefined
let until = 0
let frame = 0
let point: { x: number; y: number } | null = null

const reduced = () => matchMedia('(prefers-reduced-motion: reduce)').matches
const stopWaver = () => { clearTimeout(waver); waver = undefined; dim.value = -1 }
// a lamp dips and comes back; they waver for half a minute after the page opens, then the picture rests
const startWaver = () => {
  stopWaver()
  if (!props.live || !lit.value || reduced() || Date.now() > until) return
  waver = setTimeout(() => {
    dim.value = Math.floor(Math.random() * LAMPS.length)
    waver = setTimeout(() => { dim.value = -1; startWaver() }, 420)
  }, 2200 + Math.random() * 2600)
}

// the pointer: lamps within reach burn brighter, the nearest the most
const answer = () => {
  frame = 0
  const el = root.value
  if (!el || !point) { near.value = []; return }
  const reach = Math.max(90, el.getBoundingClientRect().width * 0.075)
  near.value = [...el.querySelectorAll<SVGPolygonElement>('.lamps__glow polygon')].map((p) => {
    const r = p.getBoundingClientRect()
    const d = Math.hypot(point!.x - (r.left + r.width / 2), point!.y - (r.top + r.height / 2))
    return d < reach ? Math.round((1 - d / reach) * 100) / 100 : 0
  })
}
const onMove = (e: PointerEvent) => {
  if (e.pointerType === 'touch') return
  point = { x: e.clientX, y: e.clientY }
  frame ||= requestAnimationFrame(answer)
}
const onLeave = () => { point = null; frame ||= requestAnimationFrame(answer) }

const light = () => {
  const el = root.value
  if (!el || lit.value) return
  const due = Number.parseFloat(getComputedStyle(el).getPropertyValue('--lamps-t0')) || 340
  const shown = performance.getEntriesByName('first-contentful-paint')[0]?.startTime ?? 0
  const passed = landed ? Math.max(0, performance.now() - shown) : 0
  el.style.setProperty('--lamps-t0', `${Math.round(Math.max(140, due - passed))}ms`)
  lit.value = true
  until = Date.now() + 36000
  startWaver()
}

let stage: HTMLElement | null = null
let photo: HTMLImageElement | null = null
onMounted(() => {
  photo = root.value?.parentElement?.querySelector('img') ?? null
  if (!photo || (photo.complete && photo.naturalWidth)) light()
  else photo.addEventListener('load', light, { once: true })
  if (reduced() || !matchMedia('(hover: hover) and (pointer: fine)').matches) return
  stage = root.value?.closest<HTMLElement>('[data-lamps-stage]') ?? null
  stage?.addEventListener('pointermove', onMove, { passive: true })
  stage?.addEventListener('pointerleave', onLeave, { passive: true })
})
watch(() => props.live, startWaver)
onBeforeUnmount(() => {
  stopWaver()
  photo?.removeEventListener('load', light)
  if (frame) cancelAnimationFrame(frame)
  stage?.removeEventListener('pointermove', onMove)
  stage?.removeEventListener('pointerleave', onLeave)
})
</script>

<template>
  <div ref="root" class="lamps" :class="[lit && 'is-on', !live && 'lamps--rest']" aria-hidden="true" :style="{ '--ar': PHOTO.w / PHOTO.h }">
    <svg class="lamps__dark" :viewBox="`0 0 ${PHOTO.w} ${PHOTO.h}`" preserveAspectRatio="none">
      <polygon v-for="([points, at], i) in LAMPS" :key="i" :points="points" :class="i === dim && 'is-dim'" :style="{ '--at': `${at}ms` }" />
    </svg>
    <svg class="lamps__glow" :viewBox="`0 0 ${PHOTO.w} ${PHOTO.h}`" preserveAspectRatio="none">
      <polygon v-for="([points, at], i) in LAMPS" :key="i" :points="points" :style="{ '--at': `${at}ms`, opacity: near[i] ? near[i] * 0.85 : undefined }" />
    </svg>
  </div>
</template>

<style scoped>
/* laid out as the photograph under it is: it covers its frame around the focal point 50% 38% (utils/sitePhotos.ts) */
.lamps {
  --w: max(100cqw, calc(100cqh * var(--ar)));
  --h: max(100cqh, calc(100cqw / var(--ar)));
  position: absolute;
  left: calc((100cqw - var(--w)) * 0.5);
  top: calc((100cqh - var(--h)) * 0.38);
  width: var(--w);
  height: var(--h);
  pointer-events: none;
}
.lamps svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
/* the shadow that puts a lamp out: lifted in turn when the page opens (`--lamps-t0` is set by the stage) */
.lamps__dark { mix-blend-mode: multiply; }
.lamps__dark polygon {
  fill: #46291f;
  stroke: #46291f;
  stroke-width: 1.6;
  stroke-linejoin: round;
  opacity: 0;
  transition: opacity 520ms cubic-bezier(0.22, 1, 0.36, 1);
  animation: lamp-on 900ms cubic-bezier(0.22, 1, 0.36, 1) backwards;
  animation-delay: calc(var(--lamps-t0, 400ms) + var(--at));
}
.lamps__dark polygon.is-dim { opacity: 0.42; transition-duration: 160ms; }
/* the flame catching: a moment brighter than it will burn, then it settles */
.lamps__glow { mix-blend-mode: screen; }
.lamps__glow polygon {
  fill: #ffb44a;
  opacity: 0;
  transition: opacity 380ms cubic-bezier(0.22, 1, 0.36, 1);
  animation: lamp-catch 1100ms cubic-bezier(0.22, 1, 0.36, 1) backwards;
  animation-delay: calc(var(--lamps-t0, 400ms) + var(--at));
}
@keyframes lamp-on { from { opacity: 1; } }
@keyframes lamp-catch { 0% { opacity: 0; } 22% { opacity: 0.9; } 100% { opacity: 0; } }
.lamps:not(.is-on) polygon, .lamps--rest polygon { animation-play-state: paused; }
@media (prefers-reduced-motion: reduce) {
  .lamps__dark polygon, .lamps__glow polygon { animation: none; transition: none; }
}
</style>
