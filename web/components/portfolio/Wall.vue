<script setup lang="ts">
/**
 * The banner of «مشاريعنا»: the real logos on white plates, three columns of them seen through the emblem's arc. They land
 * one after another when the page opens, then the columns slide past each other by a few pixels as the page scrolls
 * and with the pointer. Decorative: every project is listed, with its name, right below.
 */
import type { PortfolioProject } from '~/types/api'

const props = defineProps<{ items: PortfolioProject[] }>()
const PER_COLUMN = 4
const columns = computed(() => {
  // one plate for each different logo (two projects of one brand share it); a short list repeats to fill the wall
  const seen = new Set<string>()
  const logos = props.items.filter((p) => p.logo?.url && !seen.has(p.logo.url) && !!seen.add(p.logo.url))
  if (!logos.length) return []
  return [0, 1, 2].map((c) => Array.from({ length: PER_COLUMN }, (_, r) => logos[(r * 3 + c) % logos.length]!))
})
const root = ref<HTMLElement | null>(null)
useViewProgress(root, { from: 0.2, to: -0.6 })
usePointerDrift(root, { max: 10 })
</script>

<template>
  <div ref="root" class="pwall" aria-hidden="true">
    <div v-for="(col, c) in columns" :key="c" class="pwall__col">
      <div v-for="(p, r) in col" :key="r" class="pwall__cell" :style="{ '--i': r * 2 + c }"><PortfolioLogo :name="p.name" :logo="p.logo" eager class="pwall__plate" /></div>
    </div>
  </div>
</template>

<style scoped>
.pwall { --p: 0; --mx: 0; --my: 0; position: absolute; inset: 0; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; padding: 0 14px; background: #1a2658; }
.pwall__col { --dir: 1; display: flex; flex-direction: column; gap: 14px; margin-top: -34px; transform: translate3d(calc(var(--mx) * 0.6px), calc(var(--dir) * (var(--p) * 60px + var(--my) * 1px)), 0); }
.pwall__col:nth-child(2) { --dir: -1; margin-top: -92px; }
.pwall__cell { flex: none; animation: pwall-land 900ms cubic-bezier(0.22, 1, 0.36, 1) both; animation-delay: calc(220ms + var(--i) * 70ms); }
.pwall__plate { --k: clamp(46px, 5.4vw, 78px); height: clamp(96px, 10.4vw, 146px); border-radius: 14px; }
@keyframes pwall-land { from { opacity: 0; transform: translate3d(0, 46px, 0); } }
@media (max-width: 1023px) {
  .pwall { gap: 10px; padding: 0 10px; }
  .pwall__col { gap: 10px; margin-top: -26px; }
  .pwall__col:nth-child(2) { margin-top: -64px; }
  .pwall__plate { --k: clamp(44px, 11vw, 84px); height: clamp(80px, 19vw, 150px); border-radius: 12px; }
}
@media (prefers-reduced-motion: reduce) { .pwall__cell { animation: none; } .pwall__col { transform: none; } }
</style>
