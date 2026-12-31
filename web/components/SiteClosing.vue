<script setup lang="ts">
/**
 * The stage that closes an inner page (design v10), the pair of the one that opens it (PageHero): a photograph of
 * Riyadh at night inside the council's frame, one line and one button on the side a line starts on. Without `to` the
 * button opens the join chooser and the copy defaults to the home page's call to join. Night in both themes; the
 * frame opens to its place when the band reaches the screen, and the photograph moves a little slower than the page
 * while the band crosses it. The footer sits flush under it (theme-site.css).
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
// the frame waits a little closed while the band is below the screen and opens as it arrives
const enter = useEnter(root, { margin: '0px 0px -18% 0px' })
</script>

<template>
  <section v-if="$btn(button) || more" ref="root" data-theme="dark" class="closing" :class="enter === 'armed' ? 'closing--armed' : enter === 'in' ? 'closing--in' : undefined" :aria-labelledby="id">
    <div class="closing__film" aria-hidden="true">
      <div class="closing__photo"><SitePhoto :name="photo" alt="" sizes="100vw" /></div>
      <i class="closing__veil" />
    </div>
    <i class="closing__frame" aria-hidden="true" />
    <div class="container-x closing__inner">
      <div class="closing__copy">
        <RiseTitle :id="id" class="closing__title" :text="title ?? $t('landing.cta.title')" />
        <p v-reveal class="closing__text">{{ text ?? $t('landing.cta.text') }}</p>
        <div v-reveal class="closing__actions">
          <NuxtLink v-if="to && $btn(button)" :to="localePath(to)" class="site-btn site-btn--primary site-btn--xl kbd-focus">{{ label }}</NuxtLink>
          <button v-else-if="$btn(button)" type="button" class="site-btn site-btn--primary site-btn--xl kbd-focus" aria-haspopup="dialog" @click="join.open($event)">{{ label ?? $t('landing.cta.join') }}</button>
          <NuxtLink v-if="more" :data-btn="more.button" :to="localePath(more.to)" class="site-link kbd-focus">{{ more.label }}</NuxtLink>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
/* the stage's own night (tokens.css `--stage`) and its frame, set in from the edges by `--fi` as on PageHero */
.closing { --fi: 16px; --bg0: var(--stage); --bg0-rgb: var(--stage-rgb); position: relative; isolation: isolate; overflow: hidden; background: var(--bg0); color: var(--fg); }
.closing__film { position: absolute; inset: 0; z-index: -1; clip-path: inset(var(--fi)); transition: clip-path 1100ms cubic-bezier(0.23, 1, 0.32, 1); }
.closing__photo { position: absolute; inset: 0; }
.closing__photo :deep(img) { scale: 1.14; translate: 0 calc((0.5 - var(--p, 0.5)) * 9%); }
/* the night navy comes from the side of the words and thins out over the city */
.closing__veil { position: absolute; inset: 0; background: var(--closing-side), rgba(var(--bg0-rgb), 0.2); }
[dir='rtl'] .closing { --closing-side: linear-gradient(to left, rgba(var(--bg0-rgb), 0.96), rgba(var(--bg0-rgb), 0.86) 30%, rgba(var(--bg0-rgb), 0.36) 56%, rgba(var(--bg0-rgb), 0) 76%); }
[dir='ltr'] .closing { --closing-side: linear-gradient(to right, rgba(var(--bg0-rgb), 0.96), rgba(var(--bg0-rgb), 0.86) 30%, rgba(var(--bg0-rgb), 0.36) 56%, rgba(var(--bg0-rgb), 0) 76%); }
.closing__frame { position: absolute; inset: var(--fi); pointer-events: none; box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.24); transition: inset 1100ms cubic-bezier(0.23, 1, 0.32, 1), opacity 700ms cubic-bezier(0.23, 1, 0.32, 1); }
.closing--armed .closing__film { clip-path: inset(calc(var(--fi) + 18px) calc(var(--fi) + 28px)); transition: none; }
.closing--armed .closing__frame { inset: calc(var(--fi) + 18px) calc(var(--fi) + 28px); opacity: 0; transition: none; }
.closing__inner { position: relative; padding-block: calc(var(--fi) + 88px); }
.closing__copy { max-width: 500px; }
.closing__title { font: 700 clamp(22px, 2.5vw, 32px)/1.5 var(--fd); text-wrap: balance; }
.closing__text { margin: 12px 0 0; font: 400 var(--fs-lead)/1.8 var(--fb); color: var(--t2); }
.closing__actions { margin-top: 30px; display: flex; flex-wrap: wrap; align-items: center; gap: 14px 28px; }
@media (max-width: 1023px) { .closing { --fi: 10px; } }
@media (max-width: 899px) {
  .closing__photo { inset: 0 0 auto; height: 290px; }
  .closing__veil, [dir] .closing__veil { background: linear-gradient(to bottom, rgba(var(--bg0-rgb), 0.2) 0, rgba(var(--bg0-rgb), 0.3) 40%, rgba(var(--bg0-rgb), 0.82) 72%, rgba(var(--bg0-rgb), 1) 290px); }
  .closing__inner { padding-block: 226px calc(var(--fi) + 50px); }
}
@media (max-width: 640px) { .closing__inner { padding-inline: 24px; } }
@media (prefers-reduced-motion: reduce) { .closing__photo :deep(img) { scale: 1; translate: none; } .closing__film, .closing__frame { transition: none; } }
</style>
