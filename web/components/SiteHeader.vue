<script setup lang="ts">
/**
 * Public header (council specification). The logo leads the bar from the side the language starts on: the right
 * edge in Arabic, the left edge in English, and it is the drawing of that language (utils/councilLogo.ts). Beside it the navigation — about, investors, impact opportunities (a
 * panel of categories), startups, media centre, each a short menu — and at the far end search, language, theme,
 * sign-in, «الملف التعريفي» (the council's profile PDF, a download: useProfileFile), «قدّم فرصتك» (straight to the
 * sign-up form of an opportunity owner) and «انضم إلى المجلس» (→ /membership, or sign-up while that page is closed);
 * for a signed-in member the account menu takes the place of the session buttons, while the council's team sees the
 * site as a visitor does (its way back is AdminEditButton). Below 1280 px: the logo, search, the buttons that fit
 * and the button of a full-screen menu at the far end. The links come from the layout
 * (useSiteNavigation — editable in admin → content → «القوائم»).
 *
 * The three actions that close the bar are one capsule in the council's navy. A teal pill rests under «انضم إلى
 * المجلس», the main one, and glides to whichever of the three the pointer or the keyboard is on; how much of the
 * capsule shows follows the room the menu leaves (the styles below).
 *
 * On a page that opens on a stage (the home page: pages/index.vue; inner pages: PageHero, marked with
 * `definePageMeta({ stage: true })`) the bar floats over it: clear, in the night palette and set inside the stage's
 * frame while the page is at its top, the solid bar of every other page once the visitor scrolls.
 */
import type { ResolvedNavLink } from '~/composables/useSiteNavigation'
import { NAV_MEGA_KEY } from '~/utils/siteNavigation'

defineProps<{ links: ResolvedNavLink[] }>()
const auth = useAuthStore()
const localePath = useLocalePath()
const route = useRoute()
const { joinPath, moduleOpen, name: councilName } = usePlatformContact()
const canSearch = computed(() => moduleOpen('/startups') || moduleOpen('/opportunities'))
const { t, locale } = useI18n()
// the Arabic drawing on Arabic pages, the English one on English pages; the styles below set how tall it stands
const logo = computed(() => councilLogo(locale.value, 40))
const { fileSize } = useFormat()
const { file: profile, href: profileHref } = useProfileFile()
// «قدّم فرصتك» opens the form itself, not the page that introduces it
const submitTo = computed(() => localePath('/auth/register?type=opportunity_owner'))
const profileTip = computed(() => (profile.value ? t('nav.profileFileTip', { size: fileSize(profile.value.size) }) : ''))
const open = ref(false)
const searching = ref(false)
// a page that opens on a stage (the home page, and every page marked `definePageMeta({ stage: true })`: PageHero):
// the bar lies over the stage until the page moves (or the phone menu opens under it). The answer follows the page
// that is on the screen, not the address: while the next page is still loading the bar keeps the look of this one.
const nuxtApp = useNuxtApp()
const stagedNow = () => route.path === localePath('/') || route.meta.stage === true
const staged = ref(stagedNow())
const offPage = nuxtApp.hook('page:finish', () => { staged.value = stagedNow() })
const scrolled = ref(false)
const over = computed(() => staged.value && !scrolled.value && !open.value)
const onScroll = () => { scrolled.value = window.scrollY > 24 }
const menu = ref<string | null>(null)
const nav = ref<HTMLElement | null>(null)
let hoverTimer: ReturnType<typeof setTimeout> | undefined

const isActive = (l: ResolvedNavLink) => isNavActive(l, route.path, l.external ? l.to : localePath(l.to.split('?')[0]))
// the pointer already opened it: the click that follows keeps it open instead of closing it in the visitor's face
let byHover = false
const toggle = (k: string) => { clearTimeout(hoverTimer); menu.value = menu.value === k && !byHover ? null : k; byHover = false }
const hover = (k: string | null) => {
  if (!window.matchMedia('(hover: hover)').matches) return
  clearTimeout(hoverTimer)
  hoverTimer = setTimeout(() => { byHover = !!k && menu.value !== k; menu.value = k }, k ? 90 : 180)
}
const closeMenu = (focus?: string) => {
  const k = menu.value
  menu.value = null
  if (focus && k) nav.value?.querySelector<HTMLElement>(`[data-menu="${k}"]`)?.focus()
}
onClickOutside(nav, () => { menu.value = null })

// The far end chooses what it shows from its own width, by numbers measured with the council's words as they stand
// (the styles below). Words made longer in the panel would not fit in the room those numbers promise: whatever is
// missing is taken off the width the far end goes by, so it steps down as if the room were that much smaller.
const end = ref<HTMLElement | null>(null)
const squeeze = ref(0)
let lettersIn = false // words are measured in their own letters, never in the ones that stand in while those load
const fit = () => {
  const el = end.value
  if (!el || !lettersIn || !window.matchMedia('(min-width: 1280px)').matches) return
  const parts = [...el.children].map((x) => x.getBoundingClientRect()).filter((r) => r.width >= 1)
  if (!parts.length) return
  const over = Math.max(...parts.map((r) => r.right)) - Math.min(...parts.map((r) => r.left)) + 8 - el.clientWidth
  // under 516 px the far end is already at its most compact: nothing more to give
  if (over > 0 && el.clientWidth - squeeze.value >= 516) squeeze.value += Math.ceil(over)
}
const refit = () => { squeeze.value = 0; void nextTick(fit) }
useResizeObserver(end, fit)
onMounted(() => { void (document.fonts?.ready ?? Promise.resolve()).then(() => { lettersIn = true; refit() }) })

// The capsule's pill. It is laid under a part by that part's own place and width, so it fits whatever words the
// council wrote; before the page is alive the main part simply carries the teal itself (`is-live` hands it over).
type Part = 'profile' | 'submit' | 'join'
const cap = ref<HTMLElement | null>(null)
const capLive = ref(false)
const lead = ref<Part | ''>('join')
let tour: ReturnType<typeof setTimeout>[] = []
const place = (part?: Part) => {
  const el = cap.value
  if (!el) return
  const find = (k: string) => { const x = el.querySelector<HTMLElement>(`[data-seg="${k}"]`); return x?.offsetWidth ? x : null }
  const to = (part && find(part)) || find('join')
  lead.value = (to?.dataset.seg as Part | undefined) ?? ''
  if (!to) return
  el.style.setProperty('--px', `${to.offsetLeft}px`)
  el.style.setProperty('--pw', `${to.offsetWidth}px`)
}
const stopTour = () => { tour.forEach(clearTimeout); tour = [] }
const glide = (part: Part) => { stopTour(); place(part) }
const rest = () => { if (!tour.length) place() }
// once a visit, on a wide screen, the pill walks the three parts and comes home: they are one control, and it moves
const startTour = () => {
  try {
    if (sessionStorage.getItem('scii-cap') || !window.matchMedia('(min-width: 1280px) and (hover: hover) and (pointer: fine)').matches || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
    sessionStorage.setItem('scii-cap', '1')
  } catch { return }
  const t0 = document.documentElement.classList.contains('intro') ? 3900 : 2600
  tour = [
    setTimeout(() => place('profile'), t0),
    setTimeout(() => place('submit'), t0 + 640),
    setTimeout(() => { tour = []; place() }, t0 + 1280),
  ]
}
useResizeObserver(cap, () => { if (!tour.length) place() })
onMounted(async () => {
  onScroll()
  window.addEventListener('scroll', onScroll, { passive: true })
  // the session's own buttons take the place of the stand-ins one tick after the page comes alive
  await nextTick()
  place()
  requestAnimationFrame(() => { capLive.value = true; startTour() })
})
onBeforeUnmount(() => { stopTour(); offPage(); window.removeEventListener('scroll', onScroll) })
watch([locale, () => auth.isMember, profile, () => [t('nav.login'), t('nav.profileFile'), t('nav.submitOpportunity'), t('nav.joinCouncil')].join()], () => { refit(); void nextTick(() => place()) })
watch(() => route.fullPath, () => { open.value = false; menu.value = null })
watch(open, (v) => { if (import.meta.client) document.documentElement.classList.toggle('menu-open', v) })
</script>

<template>
  <header class="site-header site-surface" :class="[`site-header--${locale}`, staged && 'site-header--home', over && 'site-header--over']" :data-theme="over ? 'dark' : undefined" @keydown.esc="open = false; closeMenu('esc')">
    <DemoBanner />
    <div class="site-wrap site-header__bar">
      <NuxtLink :to="localePath('/')" class="site-header__logo kbd-focus" :aria-label="councilName">
        <!-- the light palette is the one a visitor starts on: its logo is fetched first, the other only when shown -->
        <img class="on-light" :src="logo.navy" :alt="councilName" :width="logo.width" :height="logo.height" fetchpriority="high" decoding="async">
        <img class="on-dark" :src="logo.white" :alt="councilName" :width="logo.width" :height="logo.height" loading="lazy" decoding="async">
      </NuxtLink>

      <nav ref="nav" class="site-header__nav" :aria-label="$t('nav.mainNavigation')">
        <div v-for="item in links" :key="item.to" class="site-header__item" :class="item.key === NAV_MEGA_KEY && 'site-header__item--mega'" @pointerenter="item.children.length && hover(item.to)" @pointerleave="item.children.length && hover(null)">
          <template v-if="item.children.length">
            <button type="button" class="site-header__link kbd-focus" :data-menu="item.to" :aria-expanded="menu === item.to" :aria-controls="`menu-${item.key ?? item.to}`" :aria-current="isActive(item) ? 'true' : undefined" @click="toggle(item.to)">
              {{ item.label }}<svg class="site-header__caret" width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m5 8 5 5 5-5" /></svg>
            </button>
            <Transition name="drop">
              <div v-show="menu === item.to" :id="`menu-${item.key ?? item.to}`" class="site-header__drop" :class="item.key === NAV_MEGA_KEY && 'site-header__drop--mega'">
                <SiteMegaMenu v-if="item.key === NAV_MEGA_KEY" :link="item" :open="menu === item.to" />
                <ul v-else class="p-2">
                  <li v-for="c in item.children" :key="c.to">
                    <a v-if="c.external" :href="c.to" target="_blank" rel="noopener" class="site-header__drop-link">{{ c.label }}</a>
                    <NuxtLink v-else :to="localePath(c.to)" class="site-header__drop-link" :aria-current="route.path === localePath(c.to) ? 'page' : undefined">{{ c.label }}</NuxtLink>
                  </li>
                </ul>
              </div>
            </Transition>
          </template>
          <a v-else-if="item.external" :href="item.to" target="_blank" rel="noopener" class="site-header__link kbd-focus">{{ item.label }}</a>
          <NuxtLink v-else :to="localePath(item.to)" class="site-header__link kbd-focus" :aria-current="isActive(item) ? 'page' : undefined">{{ item.label }}</NuxtLink>
        </div>
      </nav>

      <div ref="end" class="site-header__end" :style="squeeze ? { paddingInlineStart: `${squeeze}px` } : undefined">
        <button v-if="canSearch && $btn('header.search')" type="button" class="site-icon-btn kbd-focus" :aria-label="$t('nav.search.open')" :title="$t('nav.search.open')" @click="searching = true"><UiIcon name="search" /></button>
        <LangSwitch v-if="$btn('header.language')" pill class="site-header__wide" />
        <SiteThemeToggle v-if="$btn('header.theme')" class="site-header__wide site-header__theme" />
        <!-- Session-dependent: public pages are cached for everyone, so this renders on the client; the fallback is the
             signed-out pair (same size) so nothing shifts. -->
        <ClientOnly>
          <NuxtLink v-if="!auth.isMember && $btn('header.login')" :to="localePath('/auth/login')" class="site-btn site-btn--outline site-header__wide kbd-focus">{{ $t('nav.login') }}</NuxtLink>
          <template #fallback>
            <NuxtLink v-if="$btn('header.login')" :to="localePath('/auth/login')" class="site-btn site-btn--outline site-header__wide">{{ $t('nav.login') }}</NuxtLink>
          </template>
        </ClientOnly>
        <!-- a fine line parts what a visitor sets (search, language, palette, sign-in) from what they came to do -->
        <i v-if="(profile && $btn('header.profile')) || $btn('header.submit') || $btn('header.join')" class="site-header__sep" aria-hidden="true" />
        <!-- the capsule: the council's profile (a PDF, the same for everyone: no file, no part), then the two a
             visitor signs up through. A member has the account menu instead of those two. -->
        <div v-if="(profile && $btn('header.profile')) || $btn('header.submit') || $btn('header.join')" ref="cap" class="site-header__cap" :class="capLive && 'is-live'" :data-lead="lead" @pointerleave="rest" @focusout="rest">
          <i class="site-header__pill" aria-hidden="true" />
          <a v-if="profile && $btn('header.profile')" :href="profileHref" data-seg="profile" class="site-header__seg site-header__profile" :class="lead === 'profile' && 'is-on'" :title="profileTip" download rel="nofollow" @pointerenter="glide('profile')" @focus="glide('profile')">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path class="site-header__arrow" d="M12 4v12M7 11l5 5 5-5" /><path d="M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3" /></svg><span>{{ $t('nav.profileFile') }}</span>
          </a>
          <ClientOnly>
            <template v-if="!auth.isMember">
              <NuxtLink v-if="$btn('header.submit')" :to="submitTo" data-seg="submit" class="site-header__seg site-header__submit" :class="lead === 'submit' && 'is-on'" @pointerenter="glide('submit')" @focus="glide('submit')"><UiIcon name="plus" /><span>{{ $t('nav.submitOpportunity') }}</span></NuxtLink>
              <NuxtLink v-if="$btn('header.join')" :to="localePath(joinPath)" data-seg="join" class="site-header__seg site-header__join" :class="lead === 'join' && 'is-on'" @pointerenter="glide('join')" @focus="glide('join')"><UiIcon name="users" /><span>{{ $t('nav.joinCouncil') }}</span></NuxtLink>
            </template>
            <template #fallback>
              <NuxtLink v-if="$btn('header.submit')" :to="submitTo" data-seg="submit" class="site-header__seg site-header__submit"><UiIcon name="plus" /><span>{{ $t('nav.submitOpportunity') }}</span></NuxtLink>
              <NuxtLink v-if="$btn('header.join')" :to="localePath(joinPath)" data-seg="join" class="site-header__seg site-header__join is-on"><UiIcon name="users" /><span>{{ $t('nav.joinCouncil') }}</span></NuxtLink>
            </template>
          </ClientOnly>
        </div>
        <ClientOnly><AccountMenu v-if="auth.isMember" /></ClientOnly>
        <button
          type="button"
          class="site-icon-btn site-header__menu kbd-focus"
          :aria-expanded="open"
          aria-controls="site-menu"
          :aria-label="open ? $t('common.closeMenu') : $t('common.openMenu')"
          @click="open = !open"
        >
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path v-if="!open" d="M4 7h16M4 12h16M4 17h16" /><path v-else d="M6 6l12 12M18 6L6 18" /></svg>
        </button>
      </div>
    </div>

    <!-- phone / tablet: a full-screen menu -->
    <div v-show="open" id="site-menu" class="site-header__panel">
      <nav class="site-wrap" :aria-label="$t('nav.mainNavigation')">
        <ul class="site-header__panel-list">
          <li v-for="item in links" :key="item.to">
            <details v-if="item.children.length" class="site-header__group" :open="isActive(item)">
              <summary class="site-header__panel-link">{{ item.label }}<svg class="site-header__caret" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 8 5 5 5-5" /></svg></summary>
              <ul class="site-header__sub">
                <li v-for="c in item.children" :key="c.to">
                  <a v-if="c.external" :href="c.to" target="_blank" rel="noopener" class="site-header__sub-link">{{ c.label }}</a>
                  <NuxtLink v-else :to="localePath(c.to)" class="site-header__sub-link" :aria-current="route.path === localePath(c.to) ? 'page' : undefined"><ListingCategoryIcon v-if="c.key?.startsWith('cat_')" :category="c.key.slice(4)" size="sm" />{{ c.label }}</NuxtLink>
                </li>
              </ul>
            </details>
            <a v-else-if="item.external" :href="item.to" target="_blank" rel="noopener" class="site-header__panel-link">{{ item.label }}</a>
            <NuxtLink v-else :to="localePath(item.to)" class="site-header__panel-link" :aria-current="isActive(item) ? 'page' : undefined">{{ item.label }}</NuxtLink>
          </li>
        </ul>
        <!-- what a visitor came to do leads, the settings of the page close the menu -->
        <div class="site-header__panel-actions">
          <ClientOnly>
            <NuxtLink v-if="auth.isMember" :to="localePath(auth.homePath)" class="site-btn site-btn--primary site-header__panel-main">{{ $t('nav.account.home') }}</NuxtLink>
            <template v-else>
              <NuxtLink v-if="$btn('header.join')" :to="localePath(joinPath)" class="site-btn site-btn--primary site-header__panel-main site-header__join"><UiIcon name="users" /><span>{{ $t('nav.joinCouncil') }}</span></NuxtLink>
              <NuxtLink v-if="$btn('header.submit')" :to="submitTo" class="site-btn site-btn--secondary site-header__panel-main site-header__submit"><UiIcon name="plus" /><span>{{ $t('nav.submitOpportunity') }}</span></NuxtLink>
            </template>
          </ClientOnly>
          <a v-if="profile && $btn('header.profile')" :href="profileHref" class="site-btn site-btn--outline site-header__panel-file site-header__profile" :title="profileTip" download rel="nofollow">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12M7 11l5 5 5-5" /><path d="M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3" /></svg><span>{{ $t('nav.profileFile') }}</span>
          </a>
          <ClientOnly>
            <NuxtLink v-if="!auth.isMember && $btn('header.login')" :to="localePath('/auth/login')" class="site-btn site-btn--outline">{{ $t('nav.login') }}</NuxtLink>
          </ClientOnly>
          <LangSwitch v-if="$btn('header.language')" pill />
          <SiteThemeToggle v-if="$btn('header.theme')" />
          <CalendarSwitch site />
        </div>
      </nav>
    </div>
    <SiteSearch :open="searching" @close="searching = false" />
  </header>
</template>

<style scoped>
.site-header {
  position: sticky;
  top: 0;
  z-index: 40;
  border-bottom: 1px solid rgba(var(--fg-rgb), 0.08);
  transition: border-color 0.3s ease;
}
/* A page that opens on a stage. The bar is laid over the stage, so it is out of the page's flow there at every moment
   (nothing jumps when it changes). At the top of the page it is clear, wears the night palette (`data-theme` on the
   element) and stands inside the stage's frame: `--fi` is the frame's margin, the same number as in pages/index.vue
   and components/PageHero.vue. */
.site-header--home { position: fixed; inset: 0 0 auto; }
.site-header--over { --fi: 16px; background: transparent; border-bottom-color: transparent; }
.site-header--over::before { opacity: 0; }
.site-header--over .site-header__bar { margin-top: var(--fi); }
.site-header--over .site-header__link { color: rgba(var(--fg-rgb), 0.92); }
.site-header--over .site-header__link:hover,
.site-header--over .site-header__link[aria-expanded='true'] { background: rgba(var(--fg-rgb), 0.13); }
@media (max-width: 1023px) {
  .site-header--over { --fi: 10px; }
}
/* The frosted surface is a layer behind the bar, not the header itself: a backdrop filter on the header would make
   it the frame of everything fixed inside it, and the phone menu would open no taller than the bar. */
.site-header::before {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  /* near-opaque so it reads the same over the dark home hero and the light inner pages */
  background: rgba(var(--bg0-rgb), 0.94);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  transition: opacity 0.3s ease;
}
.site-header__bar {
  position: relative;
  min-height: 72px;
  padding-block: 10px;
  display: grid;
  /* the logo leads from the edge the language starts on (right in Arabic, left in English), the navigation follows
     it, and the buttons close the bar at the far edge; the spare width opens between the last two */
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  column-gap: clamp(16px, 2.2vw, 32px);
  transition: margin-top 0.4s cubic-bezier(0.23, 1, 0.32, 1);
}
.site-header__nav { display: flex; align-items: center; gap: 2px; min-width: 0; }
.site-header__item { position: relative; }
.site-header__item--mega { position: static; }
.site-header__link {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-height: 44px;
  padding-inline: 6px;
  border-radius: 10px;
  font: 500 13.5px var(--fb);
  color: var(--t2);
  white-space: nowrap;
  transition: color 0.15s ease, background-color 0.15s ease;
}
.site-header__link:hover,
.site-header__link[aria-expanded='true'] { color: var(--fg); background: rgba(var(--fg-rgb), 0.05); }
.site-header__link[aria-current] { color: var(--fg); box-shadow: inset 0 -2px 0 var(--accent-hi); border-radius: 10px 10px 0 0; }
.site-header__caret { opacity: 0.7; transition: transform 0.15s ease; flex: none; }
.site-header__link[aria-expanded='true'] .site-header__caret,
.site-header__group[open] .site-header__caret { transform: rotate(180deg); }
.site-header__drop {
  position: absolute;
  inset-inline-start: 0;
  top: calc(100% + 10px);
  min-width: 15rem;
  border-radius: 18px;
  background: var(--bg1);
  border: 1px solid rgba(var(--fg-rgb), 0.1);
  box-shadow: 0 24px 48px -24px rgba(var(--shadow-rgb), 0.45);
  z-index: 50;
}
.site-header__drop::before { content: ''; position: absolute; inset-inline: 0; top: -12px; height: 12px; }
/* the opportunities panel is as wide as the page's measure and hangs from the bar, not from its link */
.site-header__drop--mega { inset-inline: 32px; top: 100%; max-height: calc(100svh - 84px); overflow-y: auto; border-radius: 22px; }
.site-header__item--mega .site-header__link { position: relative; }
.site-header__item--mega .site-header__link[aria-expanded='true']::after { content: ''; position: absolute; inset: 100% -8px auto; height: 18px; }
.site-header__drop-link { display: flex; align-items: center; min-height: 44px; padding-inline: 12px; border-radius: 12px; font: 500 14.5px var(--fb); color: var(--t2); }
.site-header__drop-link:hover,
.site-header__drop-link[aria-current='page'] { background: rgba(var(--fg-rgb), 0.06); color: var(--fg); }
.drop-enter-active, .drop-leave-active { transition: opacity 0.15s ease, transform 0.15s ease; }
.drop-enter-from, .drop-leave-to { opacity: 0; transform: translateY(-4px); }
.site-header__logo { display: inline-flex; align-items: center; justify-self: start; flex: none; min-width: 0; max-width: 100%; border-radius: 6px; }
/* the logo of one language: two lines of words beside the mark, about five times as wide as it is tall */
.site-header__logo img { height: 40px; width: auto; min-width: 0; max-width: 100%; object-fit: contain; }
/* The far end. What a visitor sets (search, language, palette, sign-in) stays quiet: plain words and bare icons.
   A fine line, then the three actions, which are what the eye should find. */
.site-header__end { display: flex; align-items: center; justify-content: flex-end; gap: 2px; min-width: 0; }
.site-header__menu { display: none; }
.site-header__end :deep(.site-btn--outline),
.site-header__end :deep(.site-icon-btn) { border-color: transparent; font-size: 14px; }
.site-header__end :deep(.site-btn--outline) { padding-inline: 12px; }
.site-header__sep { flex: none; width: 1px; height: 24px; margin-inline: 8px 10px; background: rgba(var(--fg-rgb), 0.16); }

/* The three actions are one capsule: the council's navy on the light bar, clear night glass with a fine line over
   the stage and in the night palette. Their words are set in the face of the headings, a weight above the menu
   beside them. The pill is the identity's teal, lit from above; the part it lies under reads in dark ink. */
.site-header__cap {
  --cap-bg: #24306c;
  --cap-line: rgba(255, 255, 255, 0);
  position: relative;
  isolation: isolate;
  flex: none;
  display: flex;
  align-items: center;
  height: 46px;
  padding: 4px;
  border-radius: 999px;
  background: var(--cap-bg);
  box-shadow: inset 0 0 0 1px var(--cap-line), 0 12px 22px -16px rgba(var(--shadow-rgb), 0.7);
  transition: background-color 0.3s ease, box-shadow 0.3s ease;
}
.site-header__cap:not(:has(.site-header__seg)) { display: none; }
[data-theme='dark'] .site-header__cap { --cap-bg: rgba(255, 255, 255, 0.07); --cap-line: rgba(255, 255, 255, 0.2); }
/* over a stage the capsule is cut from the stage's own quiet night (tokens.css `--stage`), not the brighter navy of the night theme */
.site-header--over .site-header__cap { --cap-bg: rgba(var(--stage-rgb), 0.5); --cap-line: rgba(255, 255, 255, 0.3); }
.site-header__pill {
  position: absolute;
  z-index: -1;
  inset-block: 4px;
  left: 0;
  width: var(--pw, 0);
  border-radius: 999px;
  transform: translateX(var(--px, 0));
  background: linear-gradient(180deg, #67c1b5, #4dab9e);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.42), inset 0 -1px 0 rgba(7, 16, 42, 0.12);
  opacity: 0;
  pointer-events: none;
}
.site-header__cap.is-live .site-header__pill { opacity: 1; transition: transform 0.34s cubic-bezier(0.23, 1, 0.32, 1), width 0.34s cubic-bezier(0.23, 1, 0.32, 1), opacity 0.2s ease; }
.site-header__cap.is-live[data-lead=''] .site-header__pill { opacity: 0; }
.site-header__seg {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  height: 38px;
  padding-inline: 12px 15px;
  border-radius: 999px;
  font: 700 14px var(--fd);
  color: #fff;
  white-space: nowrap;
  outline-offset: -4px;
  transition: color 0.2s ease, transform 0.16s cubic-bezier(0.23, 1, 0.32, 1);
}
/* a part is pressed over the capsule's whole height, not only over its own */
.site-header__seg::after { content: ''; position: absolute; inset: -4px 0; }
.site-header__seg:focus-visible { outline: 2px solid currentColor; }
.site-header__seg:active { transform: scale(0.97); }
.site-header__seg.is-on { color: var(--scii-teal-ink); }
.site-header__cap:not(.is-live) .site-header__seg.is-on { background: linear-gradient(180deg, #67c1b5, #4dab9e); }
.site-header__seg svg { flex: none; width: 16px; height: 16px; overflow: visible; transition: transform 0.4s cubic-bezier(0.23, 1, 0.32, 1); }
/* each part answers the pointer with one small move of its sign: the arrow drops into its tray, the plus turns */
.site-header__arrow { transition: transform 0.4s cubic-bezier(0.23, 1, 0.32, 1); }
.site-header__seg.site-header__profile:focus-visible .site-header__arrow { transform: translateY(3px); }
.site-header__seg.site-header__submit:focus-visible svg { transform: rotate(90deg); }
@media (hover: hover) and (pointer: fine) {
  .site-header__seg.site-header__profile:hover .site-header__arrow { transform: translateY(3px); }
  .site-header__seg.site-header__submit:hover svg { transform: rotate(90deg); }
}

.site-header__panel {
  position: fixed;
  inset: 72px 0 0;
  z-index: 45;
  background: var(--bg0);
  overflow-y: auto;
  overscroll-behavior: contain;
  padding-block: 8px 32px;
}
.site-header__panel-list { list-style: none; margin: 0; padding: 0; }
.site-header__panel-list > li + li { border-top: 1px solid rgba(var(--fg-rgb), 0.08); }
.site-header__panel-link {
  display: flex;
  align-items: center;
  justify-content: space-between;
  min-height: 56px;
  padding-inline: 4px;
  font: 600 17px var(--fd);
  color: var(--fg);
  cursor: pointer;
  list-style: none;
}
.site-header__panel-link::-webkit-details-marker { display: none; }
.site-header__sub { padding: 0 0 12px; }
.site-header__sub-link { display: flex; align-items: center; gap: 10px; min-height: 48px; padding-inline: 12px; border-radius: 12px; font: 500 15.5px var(--fb); color: var(--t2); }
.site-header__sub-link[aria-current='page'] { background: rgba(var(--accent-rgb), 0.12); color: var(--fg); }
.site-header__panel-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 16px; padding-top: 18px; border-top: 1px solid rgba(var(--fg-rgb), 0.1); }
/* pressed with a thumb: a full target, also for the one that ends up alone on its row */
.site-header__panel-actions > * { min-height: 44px; }
.site-header__panel-actions .site-btn { height: 44px; }
.site-header__panel-actions .site-header__panel-main { height: 48px; font: 700 15px var(--fd); }
.site-header__panel-main svg, .site-header__panel-file svg { flex: none; width: 17px; height: 17px; }
/* on a phone the bar has no room for the two main buttons: here each takes a row of its own, the main one first */
@media (max-width: 659px) {
  .site-header__panel-main { flex: 1 1 100%; }
}

/* A desktop bar: the logo, the menu, and the far end takes whatever is left. That last part is a size container,
   so what it shows follows the room it really has, not the screen's width: a council that shortens the menu gets
   the full look on a smaller screen, one that lengthens it gets the compact bar instead of links under buttons,
   and English, which runs longer, steps down earlier by itself. Under 1280 px the links go into the menu. */
@media (min-width: 1280px) {
  .site-header__panel { display: none !important; }
  .site-header__bar { max-width: 1680px; column-gap: 14px; grid-template-columns: auto auto minmax(0, 1fr); }
  .site-header__end { container: hend / inline-size; }
  /* the opportunities panel keeps the page's measure under the wider bar */
  .site-header__drop--mega { inset-inline: max(32px, calc((100% - 1200px) / 2)); }
  .site-header__nav { gap: 1px; }
  .site-header__link { padding-inline: 4px; }
  .site-header__end :deep(.site-btn--outline) { padding-inline: 8px; }
}
/* As the room shrinks the quietest thing gives way first: the palette switch (the footer keeps one), then the line
   and the signs of the three parts, then the words of «الملف التعريفي», which stays as its sign, and last the type
   steps down a size. The numbers are the measured widths of each state, with air to spare. */
@container hend (width < 720px) {
  .site-header__theme { display: none; }
}
@container hend (width < 674px) {
  .site-header__sep,
  .site-header__seg svg { display: none; }
  .site-header__seg { padding-inline: 15px; }
}
@container hend (width < 594px) {
  .site-header__seg.site-header__profile { padding-inline: 11px; }
  .site-header__seg.site-header__profile svg { display: block; }
  .site-header__seg.site-header__profile span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
}
@container hend (width < 516px) {
  .site-header__cap { height: 42px; padding: 3px; }
  .site-header__pill { inset-block: 3px; }
  .site-header__seg { height: 36px; padding-inline: 11px; font-size: 13px; }
  .site-header__seg.site-header__profile { padding-inline: 10px; }
  .site-header__end :deep(.site-btn--outline) { padding-inline: 6px; font-size: 13px; }
}
/* a browser too old to measure the far end gets the compact bar at every desktop width */
@supports not (container-type: inline-size) {
  @media (min-width: 1280px) {
    .site-header__theme,
    .site-header__sep,
    .site-header__seg svg { display: none; }
    .site-header__cap { height: 42px; padding: 3px; }
    .site-header__pill { inset-block: 3px; }
    .site-header__seg { height: 36px; padding-inline: 11px; font-size: 13px; }
    .site-header__seg.site-header__profile { padding-inline: 10px; }
    .site-header__seg.site-header__profile svg { display: block; }
    .site-header__seg.site-header__profile span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .site-header__end :deep(.site-btn--outline) { padding-inline: 6px; font-size: 13px; }
  }
}
/* The menu's own type and the logo step with the screen. Each step is sized so that, with the full default menu
   (six links), the far end never shows less on a wider screen than on a narrower one. English runs longer, so it
   takes each step later. */
@media (min-width: 1366px) {
  .site-header__bar { column-gap: 20px; }
  .site-header__link { font-size: 14px; }
}
@media (min-width: 1440px) {
  .site-header__link { font-size: 15px; }
  .site-header__logo img { height: 42px; }
}
@media (min-width: 1500px) {
  .site-header__nav { gap: 2px; }
  .site-header__link { padding-inline: 5px; }
}
/* the bar stops growing here (its measure is 1680 px) */
@media (min-width: 1680px) {
  .site-header__bar { column-gap: 28px; }
  .site-header__link { padding-inline: 7px; }
  .site-header__logo img { height: 44px; }
}
/* English: Latin letters read larger than Arabic ones at the same size, and its words are longer */
@media (min-width: 1280px) and (max-width: 1379px) {
  .site-header--en .site-header__bar { column-gap: 12px; }
  .site-header--en .site-header__logo img { height: 36px; }
}
@media (min-width: 1280px) and (max-width: 1447px) {
  .site-header--en .site-header__link { padding-inline: 3px; font-size: 13px; }
}
@media (min-width: 1448px) {
  .site-header--en .site-header__link { padding-inline: 4px; font-size: 14px; }
}
@media (min-width: 1680px) {
  .site-header--en .site-header__bar { column-gap: 24px; }
  .site-header--en .site-header__link { padding-inline: 6px; }
  .site-header--en .site-header__logo img { height: 42px; }
}
@media (max-width: 1279px) {
  .site-header__nav,
  .site-header__wide,
  .site-header__sep { display: none; }
  /* the menu button closes the bar; its icon lines up with the page edge */
  .site-header__menu { display: inline-flex; border-color: transparent; margin-inline-end: -12px; }
  /* the buttons keep their size and the logo takes what is left: on the narrowest phones it stands a little smaller */
  .site-header__bar { min-height: 72px; grid-template-columns: minmax(0, 1fr) auto; column-gap: 12px; }
}
/* A narrow bar keeps the logo at its size and lets the capsule's parts go into the menu one by one: «الملف
   التعريفي» becomes its sign and then goes, the other two lose their signs, then «قدّم فرصتك» goes, and on a phone
   the capsule itself (the menu opens on the three). */
@media (max-width: 1279px) {
  .site-header__cap { margin-inline-end: 4px; }
}
@media (max-width: 899px) {
  .site-header__seg.site-header__profile { padding-inline: 11px; }
  .site-header__seg.site-header__profile span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
}
@media (max-width: 819px) {
  .site-header__seg.site-header__submit svg,
  .site-header__seg.site-header__join svg { display: none; }
  .site-header__seg.site-header__submit,
  .site-header__seg.site-header__join { padding-inline: 15px; }
}
@media (max-width: 739px) {
  .site-header__seg.site-header__profile { display: none; }
}
@media (max-width: 659px) {
  .site-header__seg.site-header__submit { display: none; }
}
@media (max-width: 699px) {
  .site-header--en .site-header__seg.site-header__submit { display: none; }
}
@media (max-width: 480px) {
  .site-header__cap { display: none; }
  /* signed in: the avatar alone, so the logo keeps its room */
  .site-header__bar { column-gap: 8px; }
  .site-header__end { gap: 6px; }
  .site-header__end :deep(.acct) { width: 44px; padding: 0; justify-content: center; }
  .site-header__end :deep(.acct svg) { display: none; }
}
/* a member's capsule holds the profile alone: when that part is gone, so is the capsule */
@media (max-width: 739px) {
  .site-header__cap:not(:has(.site-header__submit, .site-header__join)) { display: none; }
}
@media (prefers-reduced-motion: reduce) {
  .drop-enter-active, .drop-leave-active, .site-header__caret { transition: none; }
  /* the pill is under the part at once, the signs answer at once, the bar changes without a glide */
  .site-header, .site-header::before, .site-header__bar, .site-header__cap, .site-header__cap.is-live .site-header__pill, .site-header__seg, .site-header__seg svg, .site-header__arrow { transition: none; }
  .site-header__seg:active { transform: none; }
}
</style>

<style>
/* The home page's opening (pages/index.vue): the stage first shows the council's mark alone; the bar comes in once
   the frame has opened. `intro` is on <html> only for that one opening and leaves by itself. */
html.intro .site-header--over { animation: site-header-in 700ms cubic-bezier(0.23, 1, 0.32, 1) 1350ms both; }
@keyframes site-header-in { from { opacity: 0; } }
</style>
