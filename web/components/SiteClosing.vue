<script setup lang="ts">
/**
 * The night band that closes an inner page (design v9), the same close as the home page: a photograph of Riyadh at
 * night melts into the navy behind one line and one button. Without `to` the button opens the join chooser and the
 * copy defaults to the home page's call to join. Dark in both themes; the photograph moves a little slower than the
 * page while the band crosses the screen. The footer sits flush under it (theme-site.css).
 */
import type { SiteButtonKey } from '~/utils/siteButtons'
import type { SitePhotoName } from '~/utils/sitePhotos'

withDefaults(defineProps<{
  /** its name in admin → content → «الأزرار»; with it switched off and no second link the whole band leaves the page */
  button: SiteButtonKey
  title?: string
  text?: string
  /** the button: its label, and where it leads (the join chooser when there is no `to`) */
  label?: string
  to?: string
  /** a quieter second way out, as a text link */
  more?: { label: string; to: string; button: SiteButtonKey } | null
  photo?: SitePhotoName
}>(), { title: undefined, text: undefined, label: undefined, to: undefined, more: null, photo: 'riyadh-night' })
const localePath = useLocalePath()
const join = useJoinChooser()
const id = useId()
const root = ref<HTMLElement | null>(null)
useViewProgress(root, { from: 1, to: -0.25 })
</script>

<template>
  <section v-if="$btn(button) || more" ref="root" data-theme="dark" class="closing" :aria-labelledby="id">
    <div class="closing__photo" aria-hidden="true"><SitePhoto :name="photo" alt="" sizes="(min-width: 900px) 62vw, 100vw" /></div>
    <div class="container-x closing__inner">
      <div v-reveal class="closing__copy">
        <h2 :id="id" class="closing__title">{{ title ?? $t('landing.cta.title') }}</h2>
        <p class="closing__text">{{ text ?? $t('landing.cta.text') }}</p>
        <div class="closing__actions">
          <NuxtLink v-if="to && $btn(button)" :to="localePath(to)" class="site-btn site-btn--primary site-btn--xl kbd-focus">{{ label }}</NuxtLink>
          <button v-else-if="$btn(button)" type="button" class="site-btn site-btn--primary site-btn--xl kbd-focus" aria-haspopup="dialog" @click="join.open($event)">{{ label ?? $t('landing.cta.join') }}</button>
          <NuxtLink v-if="more" :data-btn="more.button" :to="localePath(more.to)" class="site-link kbd-focus">{{ more.label }}</NuxtLink>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.closing { position: relative; overflow: hidden; background: var(--bg0); color: var(--fg); }
.closing__photo { position: absolute; inset-block: 0; inset-inline-end: 0; width: min(64%, 1040px); pointer-events: none; }
.closing__photo :deep(img) { scale: 1.14; translate: 0 calc((0.5 - var(--p, 0.5)) * 9%); }
.closing__photo::after { content: ''; position: absolute; inset: 0; background: rgba(var(--bg0-rgb), 0.3); }
[dir='rtl'] .closing__photo { mask-image: linear-gradient(to right, #000 30%, transparent 94%); }
[dir='ltr'] .closing__photo { mask-image: linear-gradient(to left, #000 30%, transparent 94%); }
.closing__inner { position: relative; padding-block: 96px; }
.closing__copy { max-width: 500px; }
.closing__title { font: 700 clamp(22px, 2.5vw, 32px)/1.5 var(--fd); text-wrap: balance; }
.closing__text { margin: 12px 0 0; font: 400 var(--fs-lead)/1.8 var(--fb); color: var(--t2); }
.closing__actions { margin-top: 30px; display: flex; flex-wrap: wrap; align-items: center; gap: 14px 28px; }
@media (max-width: 899px) {
  .closing__photo { inset: 0 0 auto; width: auto; height: 270px; }
  [dir] .closing__photo { mask-image: linear-gradient(to bottom, #000 45%, transparent); }
  .closing__photo::after { background: rgba(var(--bg0-rgb), 0.22); }
  .closing__inner { padding-block: 216px 60px; }
}
@media (prefers-reduced-motion: reduce) { .closing__photo :deep(img) { scale: 1; translate: none; } }
</style>
