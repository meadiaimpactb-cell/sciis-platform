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

// «الملف التعريفي» keeps its words only while the menu beside it has the room. A council that adds links to the menu,
// or gives them longer names, gets the button as an icon instead of a bar where the two run into each other.
const profileEl = ref<HTMLElement | null>(null)
const tight = ref(false)
let words = 0 // the width the words took, known from when they last showed
const fit = () => {
  const el = nav.value
  const items = el?.children
  if (!el || !items?.length) return
  // the links are in the menu (a narrow bar): nothing stands beside the button, it takes its words back
  if (!el.clientWidth) { tight.value = false; return }
  const a = items[0]!.getBoundingClientRect()
  const z = items[items.length - 1]!.getBoundingClientRect()
  const spare = el.clientWidth - (Math.max(a.right, z.right) - Math.min(a.left, z.left))
  if (!tight.value && spare < 0) {
    words = Math.max(0, (profileEl.value?.offsetWidth ?? 0) - 44)
    tight.value = words > 0
  } else if (tight.value && spare > words + 16) tight.value = false
}
useResizeObserver(nav, fit)
onMounted(() => { void document.fonts?.ready.then(fit) })
watch(profile, () => nextTick(fit))
watch(() => route.fullPath, () => { open.value = false; menu.value = null })
watch(open, (v) => { if (import.meta.client) document.documentElement.classList.toggle('menu-open', v) })
</script>

<template>
  <header class="site-header site-surface" :class="`site-header--${locale}`" @keydown.esc="open = false; closeMenu('esc')">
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

      <div class="site-header__end">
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
        <!-- The council's profile, a PDF: the same for everyone, so it is part of the page as built. No file, no button. -->
        <a v-if="profile && $btn('header.profile')" ref="profileEl" :href="profileHref" class="site-btn site-header__profile kbd-focus" :class="tight && 'site-header__profile--icon'" :title="profileTip" download rel="nofollow">
          <UiIcon name="download" /><span>{{ $t('nav.profileFile') }}</span>
        </a>
        <ClientOnly>
          <AccountMenu v-if="auth.isMember" />
          <template v-else>
            <NuxtLink v-if="$btn('header.submit')" :to="submitTo" class="site-btn site-btn--secondary site-header__submit kbd-focus">{{ $t('nav.submitOpportunity') }}</NuxtLink>
            <NuxtLink v-if="$btn('header.join')" :to="localePath(joinPath)" class="site-btn site-btn--primary site-header__join kbd-focus">{{ $t('nav.joinCouncil') }}</NuxtLink>
          </template>
          <template #fallback>
            <NuxtLink v-if="$btn('header.submit')" :to="submitTo" class="site-btn site-btn--secondary site-header__submit">{{ $t('nav.submitOpportunity') }}</NuxtLink>
            <NuxtLink v-if="$btn('header.join')" :to="localePath(joinPath)" class="site-btn site-btn--primary site-header__join">{{ $t('nav.joinCouncil') }}</NuxtLink>
          </template>
        </ClientOnly>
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
              <NuxtLink v-if="$btn('header.submit')" :to="submitTo" class="site-btn site-btn--secondary site-header__panel-main">{{ $t('nav.submitOpportunity') }}</NuxtLink>
              <NuxtLink v-if="$btn('header.join')" :to="localePath(joinPath)" class="site-btn site-btn--primary site-header__panel-main">{{ $t('nav.joinCouncil') }}</NuxtLink>
            </template>
          </ClientOnly>
          <a v-if="profile && $btn('header.profile')" :href="profileHref" class="site-btn site-btn--outline" :title="profileTip" download rel="nofollow"><UiIcon name="download" />{{ $t('nav.profileFile') }}</a>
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
.site-header__end { display: flex; align-items: center; justify-content: flex-end; gap: 8px; min-width: 0; }
.site-header__menu { display: none; }
/* one filled button leads; everything beside it is quiet text or a bare icon */
.site-header__end { gap: 2px; }
.site-header__end :deep(.site-btn--outline),
.site-header__end :deep(.site-icon-btn) { border-color: transparent; font-size: 14px; }
.site-header__end :deep(.site-btn--outline) { padding-inline: 12px; }
.site-header__join { margin-inline-start: 8px; }
/* «قدّم فرصتك»: the council's navy beside the teal of the main button, so the two are told apart at a glance */
.site-header__submit { margin-inline-start: 6px; }
.site-header__submit + .site-header__join { margin-inline-start: 6px; }
/* «الملف التعريفي»: a download beside the main button. An outline, so the filled button still leads the bar. */
.site-header__profile { gap: 7px; margin-inline-start: 6px; padding-inline: 13px; border-color: rgba(var(--fg-rgb), 0.26); color: var(--fg); font-weight: 600; }
.site-header__profile:hover { border-color: rgba(var(--fg-rgb), 0.45); background: rgba(var(--fg-rgb), 0.06); }
.site-header__profile svg { width: 17px; height: 17px; color: var(--accent-text); }
.site-header__profile + .site-header__join,
.site-header__profile ~ .site-header__join { margin-inline-start: 6px; }
/* no room for its words (set by `fit`; the steps below do the same where they are known not to fit): the icon alone */
.site-header__profile--icon { width: 44px; height: 44px; margin-inline-start: 0; padding: 0; border-color: transparent; }
.site-header__profile--icon span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
.site-header__profile--icon svg { width: 19px; height: 19px; color: currentColor; }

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
/* on a phone the bar has no room for the two main buttons: here they share the first row, each as wide as its half
   (in English, on the narrowest phones, the two do not fit side by side: each takes a row) */
@media (max-width: 659px) {
  .site-header__panel-main { flex: 1 1 calc(50% - 5px); }
}
@media (max-width: 359px) {
  .site-header--en .site-header__panel-main { flex-basis: 100%; }
}

/* A desktop bar holds the logo, six links and seven controls, three of them buttons with words. Each step below is
   sized so that the full menu and every control fit, in Arabic and in English (measured; `fit` above is what remains
   for a longer menu). Where the words do not all fit, the quietest thing gives way first: the theme switch (the footer
   keeps one), then the words of «الملف التعريفي», which stays as its icon. English runs longer than Arabic, so it
   takes each of those steps on a wider screen. Under 1280 px the links go into the menu. */
@media (min-width: 1280px) {
  .site-header__panel { display: none !important; }
  .site-header__bar { max-width: 1680px; column-gap: 14px; }
  /* the opportunities panel keeps the page's measure under the wider bar */
  .site-header__drop--mega { inset-inline: max(32px, calc((100% - 1200px) / 2)); }
  .site-header__nav { gap: 1px; }
  .site-header__link { padding-inline: 4px; }
  .site-header__profile:not(.site-header__profile--icon) svg { display: none; }
  .site-header__end :deep(.site-btn--outline) { padding-inline: 8px; }
  .site-header__submit,
  .site-header__join { padding-inline: 16px; }
}
@media (min-width: 1280px) and (max-width: 1365px) {
  .site-header__end .site-btn { padding-inline: 10px; font-size: 13px; }
  .site-header__submit,
  .site-header__submit + .site-header__join { margin-inline-start: 4px; }
  .site-header--en .site-header__bar { column-gap: 12px; }
  .site-header--en .site-header__logo img { height: 36px; }
  .site-header--en .site-header__end .site-btn { padding-inline: 9px; }
}
@media (min-width: 1280px) and (max-width: 1439px) {
  .site-header__theme { display: none; }
  .site-header--en .site-header__link { padding-inline: 3px; font-size: 13px; }
}
@media (min-width: 1366px) {
  .site-header__bar { column-gap: 20px; }
  .site-header__link { font-size: 14px; }
}
@media (min-width: 1440px) {
  .site-header__nav { gap: 2px; }
  .site-header__link { padding-inline: 5px; font-size: 15px; }
  .site-header__logo img { height: 42px; }
}
@media (min-width: 1440px) and (max-width: 1535px) {
  .site-header--en .site-header__theme { display: none; }
  .site-header--en .site-header__link { padding-inline: 4px; font-size: 14px; }
}
@media (min-width: 1680px) {
  .site-header__bar { column-gap: 28px; }
  .site-header__link { padding-inline: 9px; }
  .site-header__logo img { height: 44px; }
}
/* «الملف التعريفي» as its icon: beside the menu button on a tablet, and on the desktop bars its words do not fit */
@media (min-width: 740px) and (max-width: 899px), (min-width: 1280px) and (max-width: 1535px) {
  .site-header__profile { width: 44px; height: 44px; margin-inline-start: 0; padding: 0; border-color: transparent; }
  .site-header__profile span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
  .site-header__profile:not(.site-header__profile--icon) svg,
  .site-header__profile svg { display: block; width: 19px; height: 19px; color: currentColor; }
}
@media (min-width: 1536px) and (max-width: 1679px) {
  .site-header--en .site-header__profile { width: 44px; height: 44px; margin-inline-start: 0; padding: 0; border-color: transparent; }
  .site-header--en .site-header__profile span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
  .site-header--en .site-header__profile svg { display: block; width: 19px; height: 19px; color: currentColor; }
}
@media (max-width: 1279px) {
  .site-header__nav,
  .site-header__wide { display: none; }
  /* the menu button closes the bar; its icon lines up with the page edge */
  .site-header__menu { display: inline-flex; border-color: transparent; margin-inline-end: -12px; }
  /* the buttons keep their size and the logo takes what is left: on the narrowest phones it stands a little smaller */
  .site-header__bar { min-height: 72px; grid-template-columns: minmax(0, 1fr) auto; column-gap: 12px; }
}
/* A narrow bar keeps the logo at its size and lets the buttons go into the menu one by one: the profile first, then
   «قدّم فرصتك», and on a phone the main button too. */
@media (max-width: 739px) {
  .site-header__profile { display: none; }
}
@media (max-width: 659px) {
  .site-header__submit { display: none; }
}
@media (max-width: 480px) {
  .site-header__join { display: none; }
  /* signed in: the avatar alone, so the logo keeps its room */
  .site-header__bar { column-gap: 8px; }
  .site-header__end { gap: 6px; }
  .site-header__end :deep(.acct) { width: 44px; padding: 0; justify-content: center; }
  .site-header__end :deep(.acct svg) { display: none; }
}
@media (prefers-reduced-motion: reduce) {
  .drop-enter-active, .drop-leave-active, .site-header__caret { transition: none; }
}
</style>
