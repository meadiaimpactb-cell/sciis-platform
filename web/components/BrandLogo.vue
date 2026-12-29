<script setup lang="ts">
/**
 * Official SCII logo. `variant="full"` renders the logo of the page's language: the Arabic drawing on Arabic pages,
 * the English one on English pages (utils/councilLogo.ts); `variant="mark"` renders the emblem only (SVG, 100×136).
 * `lang` names the language where it is not the page's own: a paper printed in one language carries that language's logo.
 * By default it follows the theme: the white logo on the dark palette, the navy one on the light palette (both images
 * are rendered; CSS shows one, the hidden lazy one is never fetched). `tone` forces one.
 * Explicit width/height attributes reserve space before the image loads (no layout shift); in a place narrower than
 * the logo it stands smaller, whole.
 */
const props = withDefaults(defineProps<{ variant?: 'full' | 'mark'; tone?: 'auto' | 'white' | 'navy'; size?: 'sm' | 'md' | 'lg'; eager?: boolean; lang?: 'ar' | 'en' }>(), { variant: 'full', tone: 'auto', size: 'md', eager: false, lang: undefined })
const { locale } = useI18n()
const heights = { full: { sm: 32, md: 40, lg: 52 }, mark: { sm: 32, md: 40, lg: 56 } }
const h = computed(() => heights[props.variant][props.size])
const full = computed(() => councilLogo(props.lang ?? locale.value, h.value))
const w = computed(() => (props.variant === 'full' ? full.value.width : Math.round((h.value * 100) / 136)))
const src = computed(() => (props.variant === 'full' ? { white: full.value.white, navy: full.value.navy } : { white: '/brand/mark-white.svg', navy: '/brand/mark.svg' }))
const shown = computed(() => (props.tone === 'auto' ? (['white', 'navy'] as const) : [props.tone]))
// the council's name as set in admin → settings
const { name } = usePlatformContact()
</script>

<template>
  <img
    v-for="t in shown"
    :key="t"
    :src="src[t]"
    :alt="name"
    :width="w"
    :height="h"
    :style="{ height: h + 'px', width: 'auto', minWidth: 0, maxWidth: '100%', objectFit: 'contain' }"
    class="select-none"
    :class="tone === 'auto' && (t === 'white' ? 'on-dark' : 'on-light')"
    :loading="eager ? 'eager' : 'lazy'"
    :fetchpriority="eager ? 'high' : 'auto'"
    decoding="async"
  >
</template>
