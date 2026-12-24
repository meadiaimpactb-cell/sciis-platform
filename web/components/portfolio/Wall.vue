<script setup lang="ts">
/**
 * The banner of «مشاريعنا»: a tilted plane of the real logos on white plates; its columns glide past each other, slowly and
 * without end, and rest while the banner is off screen, when the visitor pauses them, and with reduced motion.
 * Decorative: every project is listed, with its name, right below.
 */
import type { PortfolioProject } from '~/types/api'

const props = defineProps<{ items: PortfolioProject[] }>()
const COLUMNS = 5
const PER_COLUMN = 6
const columns = computed(() => {
  // one plate for each different logo (two projects of one brand share it); a short list repeats to fill the wall
  const seen = new Set<string>()
  const logos = props.items.filter((p) => p.logo?.url && !seen.has(p.logo.url) && !!seen.add(p.logo.url))
  if (!logos.length) return []
  return Array.from({ length: COLUMNS }, (_, c) => Array.from({ length: PER_COLUMN }, (__, r) => logos[(r * COLUMNS + c) % logos.length]!))
})
const root = ref<HTMLElement | null>(null)
const away = ref(false)
const paused = ref(false)
usePointerDrift(root, { max: 12, onLive: (live) => { away.value = !live } })
</script>

<template>
  <div ref="root" class="pwall" :class="(away || paused) && 'pwall--still'">
    <div class="pwall__plane" aria-hidden="true">
      <div v-for="(col, c) in columns" :key="c" class="pwall__col" :style="{ '--c': c }">
        <div v-for="copy in 2" :key="copy" class="pwall__set">
          <PortfolioLogo v-for="(p, r) in col" :key="r" :name="p.name" :logo="p.logo" eager class="pwall__plate" />
        </div>
      </div>
    </div>
    <button type="button" class="site-icon-btn pwall__pause kbd-focus" :aria-pressed="paused" :aria-label="$t('platform.a11y.pauseMotion')" @click="paused = !paused">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path v-if="paused" d="M8 5v14l11-7z" /><path v-else d="M7 5h3.500v14H7zM13.500 5H17v14h-3.500z" /></svg>
    </button>
  </div>
</template>

<style scoped>
.pwall { --mx: 0; --my: 0; --gap: 18px; position: absolute; inset: 0; overflow: hidden; }
.pwall__plane { position: absolute; top: 50%; left: 50%; display: grid; grid-template-columns: repeat(5, 200px); gap: var(--gap); transform: translate(-50%, -50%) translate3d(calc(var(--mx) * 1px), calc(var(--my) * 1px), 0) rotate(-13deg); }
.pwall__col { animation: pwall-glide 64s linear infinite; will-change: transform; }
.pwall__col:nth-child(even) { animation-direction: reverse; animation-duration: 78s; }
.pwall__set { display: grid; gap: var(--gap); padding-bottom: var(--gap); }
.pwall__plate { --k: 82px; height: 132px; border-radius: 16px; box-shadow: 0 18px 34px -20px rgb(5 10 36 / 0.75); }
.pwall--still .pwall__col { animation-play-state: paused; }
.pwall__pause { position: absolute; inset-inline-end: 20px; bottom: 20px; border-color: transparent; background: rgb(19 28 74 / 0.86); color: #fff; }
.pwall__pause:hover { background: rgb(19 28 74); }
@keyframes pwall-glide { to { transform: translate3d(0, -50%, 0); } }
@media (max-width: 1023px) {
  .pwall { --gap: 12px; }
  .pwall__plane { grid-template-columns: repeat(5, clamp(116px, 24vw, 180px)); }
  .pwall__plate { --k: clamp(48px, 10vw, 76px); height: clamp(78px, 16vw, 120px); border-radius: 13px; }
  .pwall__pause { inset-inline-end: 12px; top: 12px; bottom: auto; }
}
@media (prefers-reduced-motion: reduce) { .pwall__col { animation: none; } .pwall__pause { display: none; } }
</style>
