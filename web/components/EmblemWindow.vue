<script setup lang="ts">
/**
 * The emblem at the size of the page (design v7): a photograph cut by one quarter circle, followed by the same solid
 * quarter ring as the mark in the logo. `edge` lets it run to the edge of the screen (heroes); inside a column it keeps
 * its own frame. Arabic pages use the emblem's lower arc (photo at the left, curve at its lower right corner), English
 * pages the upper one (photo at the right, curve at its upper left corner) — the logo is never mirrored.
 */
withDefaults(defineProps<{ edge?: boolean }>(), { edge: false })
</script>

<template>
  <div class="ewin" :class="edge && 'ewin--edge'">
    <div class="ewin__photo"><slot /></div>
    <span class="ewin__ring" aria-hidden="true" />
    <slot name="over" />
  </div>
</template>

<style scoped>
.ewin {
  --ring: clamp(14px, 2.4vw, 34px);
  --gap: clamp(8px, 1.1vw, 16px);
  --out: calc(var(--gap) + var(--ring));
  position: relative;
  height: 100%;
  min-height: inherit;
}
.ewin__photo { position: absolute; overflow: hidden; background: var(--bg-footer); }
.ewin__ring {
  position: absolute;
  width: calc(var(--r, clamp(130px, 25vw, 360px)) + var(--out));
  height: calc(var(--r, clamp(130px, 25vw, 360px)) + var(--out));
  border: 0 solid var(--scii-teal);
  pointer-events: none;
}
[dir='rtl'] .ewin__photo { inset: 0 var(--out) var(--out) 0; border-radius: 22px 22px var(--r, clamp(130px, 25vw, 360px)) 22px; }
[dir='rtl'] .ewin__ring { right: 0; bottom: 0; border-right-width: var(--ring); border-bottom-width: var(--ring); border-bottom-right-radius: calc(var(--r, clamp(130px, 25vw, 360px)) + var(--out)); }
[dir='ltr'] .ewin__photo { inset: var(--out) 0 0 var(--out); border-radius: var(--r, clamp(130px, 25vw, 360px)) 22px 22px 22px; }
[dir='ltr'] .ewin__ring { left: 0; top: 0; border-left-width: var(--ring); border-top-width: var(--ring); border-top-left-radius: calc(var(--r, clamp(130px, 25vw, 360px)) + var(--out)); }
[dir='rtl'] .ewin--edge .ewin__photo { border-radius: 0 0 var(--r, clamp(130px, 25vw, 360px)); }
[dir='ltr'] .ewin--edge .ewin__photo { border-radius: var(--r, clamp(130px, 25vw, 360px)) 0 0; }
</style>
