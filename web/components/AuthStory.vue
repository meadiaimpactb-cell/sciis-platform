<script setup lang="ts">
/**
 * The brand side of sign-in and registration: three things a member gets, each with its own symbol, one plain sentence
 * and its own photograph. The line under the open one fills, then the next opens and the photograph changes with it;
 * choosing one stops the round, and so does the pause button. With reduced motion nothing changes by itself.
 */
import type { SitePhotoName } from '~/utils/sitePhotos'

const { tm, rt } = useI18n()
const localePath = useLocalePath()
const STORY: { photo: SitePhotoName; icon: string }[] = [
  { photo: 'najdi-evening', icon: 'chart' },
  { photo: 'agreement', icon: 'target' },
  { photo: 'entrepreneur-woman', icon: 'shield' },
]
const points = computed(() => {
  const titles = tm('home.investorPath.points') as string[]
  const texts = tm('auth.story') as string[]
  return STORY.map((s, i) => ({ ...s, title: titles[i] ? rt(titles[i]!) : '', text: texts[i] ? rt(texts[i]!) : '' })).filter((p) => p.title)
})
const at = ref(0)
const playing = ref(true)
// the other photographs come after the page is ready, so the first one never waits for them
const ready = ref(false)
onMounted(() => { setTimeout(() => { ready.value = true }, 1500) })
const choose = (i: number) => { at.value = i; playing.value = false }
const next = () => { if (playing.value) at.value = (at.value + 1) % points.value.length }
</script>

<template>
  <aside data-theme="dark" class="story">
    <div class="story__photos" aria-hidden="true">
      <template v-for="(p, i) in points" :key="p.photo"><div v-if="i === 0 || ready" class="story__photo" :class="i === at && 'story__photo--on'"><SitePhoto :name="p.photo" alt="" sizes="(min-width: 1024px) 46vw, 1px" :priority="i === 0" /></div></template>
    </div>
    <NuxtLink :to="localePath('/')" class="story__logo kbd-focus"><BrandLogo size="lg" /></NuxtLink>
    <div class="story__copy">
      <p class="story__title enter-rise">{{ $t('app.tagline') }}</p>
      <ul class="story__list" role="list">
        <li v-for="(p, i) in points" :key="p.photo" class="enter-rise" :style="{ '--i': i + 2 }">
          <button type="button" class="story__item kbd-focus" :aria-expanded="i === at" @click="choose(i)">
            <span class="story__icon"><UiIcon :name="p.icon" /></span>
            <span class="story__words"><span class="story__name">{{ p.title }}</span><span class="story__more"><span>{{ p.text }}</span></span></span>
            <span class="story__line" aria-hidden="true"><i v-if="i === at" :key="at" :class="playing ? 'is-running' : 'is-full'" @animationend="next" /></span>
          </button>
        </li>
      </ul>
      <div class="story__foot">
        <Disclaimer variant="dark" />
        <button type="button" class="site-icon-btn story__pause kbd-focus" :aria-pressed="!playing" :aria-label="$t('platform.a11y.pauseMotion')" @click="playing = !playing">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path v-if="!playing" d="M8 5v14l11-7z" /><path v-else d="M7 5h3.500v14H7zM13.500 5H17v14h-3.500z" /></svg>
        </button>
      </div>
    </div>
  </aside>
</template>

<style scoped>
.story { position: relative; isolation: isolate; overflow: hidden; display: none; flex-direction: column; justify-content: space-between; gap: 32px; padding: 44px 56px 28px; background: #131c4a; color: var(--fg); }
@media (min-width: 1024px) { .story { position: sticky; top: 0; display: flex; height: 100vh; min-height: 600px; } }
.story__photos { position: absolute; z-index: -1; inset: 0; }
.story__photos::after { content: ''; position: absolute; inset: 0; background: linear-gradient(to bottom, rgb(19 28 74 / 0.94), rgb(19 28 74 / 0.78) 15%, rgb(19 28 74 / 0.2) 30%, rgb(19 28 74 / 0.34) 40%, rgb(19 28 74 / 0.9) 60%, rgb(19 28 74 / 0.98)); }
.story__photo { position: absolute; inset: 0; opacity: 0; transition: opacity 1100ms cubic-bezier(0.22, 1, 0.36, 1); }
.story__photo :deep(img) { transform: scale(1.07); transition: transform 8s linear; }
.story__photo--on { opacity: 1; }
.story__photo--on :deep(img) { transform: none; }
.story__logo { width: fit-content; border-radius: 8px; }
.story__copy { max-width: 32rem; }
.story__title { font: 700 clamp(24px, 2.2vw, 31px)/1.5 var(--fd); color: #fff; text-wrap: balance; }
.story__list { margin-top: 24px; }
.story__item { position: relative; display: flex; width: 100%; align-items: flex-start; gap: 16px; padding-block: 14px; text-align: start; }
.story__icon { display: grid; flex: none; place-items: center; width: 28px; height: 28px; color: rgb(255 255 255 / 0.72); transition: color 300ms; }
.story__icon :deep(svg) { width: 24px; height: 24px; }
.story__name { display: block; font: 600 16.5px/1.7 var(--fb); color: rgb(255 255 255 / 0.86); transition: color 300ms; }
.story__more { display: grid; grid-template-rows: 0fr; opacity: 0; transition: grid-template-rows 420ms cubic-bezier(0.22, 1, 0.36, 1), opacity 300ms; }
.story__more > span { overflow: hidden; font: 400 15px/1.8 var(--fb); color: #ccd4ee; }
.story__item[aria-expanded='true'] .story__more { grid-template-rows: 1fr; opacity: 1; }
.story__item[aria-expanded='true'] .story__name, .story__item:hover .story__name { color: #fff; }
.story__item[aria-expanded='true'] .story__icon { color: #7fd1c5; }
.story__line { position: absolute; inset: auto 0 0; height: 2px; background: rgb(255 255 255 / 0.18); }
.story__line i { display: block; height: 100%; background: #7fd1c5; }
.story__line .is-running { animation: story-fill 7s linear both; }
[dir='rtl'] .story__line i { transform-origin: right center; }
[dir='ltr'] .story__line i { transform-origin: left center; }
.story__foot { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-top: 18px; }
.story__pause { flex: none; border-color: transparent; }
@keyframes story-fill { from { transform: scaleX(0); } }
@media (prefers-reduced-motion: reduce) { .story__line .is-running { animation: none; } .story__photo, .story__photo :deep(img), .story__more { transition: none; } .story__pause { display: none; } }
</style>
