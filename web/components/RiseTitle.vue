<script setup lang="ts">
/**
 * A section heading that comes up word by word, each from behind its own line, when it reaches the screen: the way
 * the headline of the stage arrives (pages/index.vue, PageHero), carried to the headings further down the page.
 * A heading that is already on the screen when the page wakes up, a visitor who asked for less motion and a page
 * without JavaScript get the finished heading: nothing is ever hidden first (useEnter). The words are in the page
 * from the server, as plain text in reading order.
 */
const props = withDefaults(defineProps<{ text: string; tag?: 'h2' | 'h3' }>(), { tag: 'h2' })
const el = ref<HTMLElement | null>(null)
const enter = useEnter(el, { margin: '0px 0px -10% 0px' })
// once the words have arrived the heading is plain text again
const settled = ref(false)
watch(enter, (state) => { if (state === 'in') setTimeout(() => { settled.value = true }, 1500) })
const words = computed(() => props.text.split(/\s+/).filter(Boolean))
</script>

<template>
  <component :is="tag" ref="el" class="rise" :class="enter === 'armed' ? 'rise--armed' : enter === 'in' && !settled ? 'rise--in' : undefined">
    <template v-for="(w, i) in words" :key="i"><span class="rise__word"><span :style="{ '--i': Math.min(i, 9) }">{{ w }}</span></span>{{ ' ' }}</template>
  </component>
</template>

<style scoped>
/* the window of a word is cut only while it moves: at rest a heading is plain text, nothing clipped */
.rise__word, .rise__word > span { display: inline-block; }
.rise--armed .rise__word, .rise--in .rise__word { clip-path: inset(-0.2em -0.15em -0.36em -0.15em); }
/* far enough down that no mark above a letter (a hamza) shows through the line's window while the word waits */
.rise--armed .rise__word > span { transform: translate3d(0, 150%, 0); }
.rise--in .rise__word > span { transition: transform 850ms cubic-bezier(0.22, 1, 0.36, 1); transition-delay: calc(var(--i) * 55ms); }
</style>
