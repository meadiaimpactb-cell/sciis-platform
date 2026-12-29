<script setup lang="ts">
/**
 * Public footer (design v3): the statement and contact pills on the start side, the link groups on the end
 * side, then the legal row with language, theme, calendar and "back to top". The layout renders it as
 * `<LazySiteFooter hydrate-on-visible>` — fully server-rendered (links crawlable), hydrated when it scrolls into view.
 * `ready` tells the layout that it is alive in this browser (see the note there).
 */
import type { ResolvedNavGroup } from '~/composables/useSiteNavigation'

// link groups from the layout (useSiteNavigation — editable in admin → content → «القوائم»)
defineProps<{ groups: ResolvedNavGroup[] }>()
const emit = defineEmits<{ ready: [] }>()
onMounted(() => emit('ready'))
const localePath = useLocalePath()
const { locale } = useI18n()
const logo = computed(() => councilLogo(locale.value, 44))
const contact = usePlatformContact()
const year = new Date().getFullYear()
const toTop = () => window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
</script>

<template>
  <!-- v5 — the footer is a navy brand band in both themes (a dark island) -->
  <footer data-theme="dark" class="site-footer site-surface">
    <div class="site-wrap site-footer__inner">
      <div class="site-footer__top">
        <div class="site-footer__brand">
          <!-- the logo of the page's language, in white: the footer is a navy band in both palettes -->
          <img class="site-footer__logo" :src="logo.white" :alt="contact.name.value" :width="logo.width" :height="logo.height" loading="lazy" decoding="async">
          <h2 class="site-footer__statement">{{ $t('landing.footer.statement') }}</h2>
          <p class="site-footer__tagline">{{ $t('landing.footer.tagline') }}</p>
          <div class="site-footer__contact">
            <a v-if="contact.email.value" :href="`mailto:${contact.email.value}`" class="site-footer__email kbd-focus" dir="ltr">{{ contact.email.value }}</a>
            <NuxtLink v-if="$btn('footer.contact')" :to="localePath('/contact')" class="site-btn site-btn--outline site-footer__pill kbd-focus">{{ $t('landing.footer.contact') }}</NuxtLink>
          </div>
          <SocialLinks v-if="contact.social.value.length" />
        </div>

        <nav class="site-footer__groups" :aria-label="$t('footer.quickLinks')">
          <section v-for="(g, i) in groups" :key="g.key" class="site-footer__group" :aria-labelledby="`ft-${i}`">
            <h3 :id="`ft-${i}`" class="site-footer__group-title">{{ g.title }}</h3>
            <template v-for="l in g.links" :key="l.to">
              <a v-if="l.external" :href="l.to" target="_blank" rel="noopener" class="site-footer__link">{{ l.label }}</a>
              <NuxtLink v-else :to="localePath(l.to)" class="site-footer__link">{{ l.label }}</NuxtLink>
            </template>
          </section>
        </nav>
      </div>

      <div class="site-footer__legal">
        <div class="site-footer__legal-text">
          <span class="site-footer__disclaimer">{{ $t('landing.footer.disclaimer') }}</span>
          <span>{{ $t('footer.rights', { year }) }}</span>
        </div>
        <div class="site-footer__tools">
          <!-- UX-05 — dates on the site in Gregorian / Hijri (this browser's choice) -->
          <CalendarSwitch v-if="$btn('footer.calendar')" site />
          <LangSwitch v-if="$btn('footer.language')" pill />
          <SiteThemeToggle v-if="$btn('footer.theme')" />
          <button v-if="$btn('footer.top')" type="button" class="site-icon-btn site-footer__top-btn kbd-focus" :aria-label="$t('landing.footer.top')" :title="$t('landing.footer.top')" @click="toTop">
            <svg width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M10 16V4M4.5 9.5 10 4l5.5 5.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </button>
        </div>
      </div>
    </div>
  </footer>
</template>

<style scoped>
.site-footer {
  position: relative;
  background: var(--bg-footer);
  /* laid out only when it nears the viewport (first-paint cost); the size is remembered after the first render */
  content-visibility: auto;
  contain-intrinsic-size: auto 760px;
  border-top: 1px solid rgba(var(--fg-rgb), 0.08);
}
.site-footer__inner {
  padding-block: 64px 24px;
  display: flex;
  flex-direction: column;
  gap: 48px;
}
.site-footer__top {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr));
  gap: 64px 96px;
  align-items: start;
}
.site-footer__brand {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 16px;
  max-width: 440px;
}
.site-footer__logo { height: 44px; margin-bottom: 6px; width: auto; max-width: 100%; object-fit: contain; }
.site-footer__statement { font: 700 var(--fs-card)/1.7 var(--fd); }
.site-footer__tagline { margin: 0; font: 400 var(--fs-body)/1.8 var(--fb); color: var(--t2); }
.site-footer__contact { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 6px; }
.site-footer__email {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  height: 44px;
  padding-inline: 18px;
  border-radius: 999px;
  border: 1px solid rgba(var(--accent-rgb), 0.4);
  color: var(--accent-text);
  font: 500 var(--fs-body) var(--fb);
  transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}
.site-footer__email:hover { background: var(--scii-teal); border-color: var(--scii-teal); color: var(--scii-teal-ink); }
.site-footer__pill { height: 44px; padding-inline: 18px; font-size: var(--fs-body); }

.site-footer__groups {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr));
  gap: 36px 28px;
}
.site-footer__group {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.site-footer__group-title {
  display: flex;
  align-items: baseline;
  gap: 10px;
  margin-bottom: 4px;
  font: 700 var(--fs-body)/1.6 var(--fd);
}
.site-footer__link {
  display: inline-block;
  min-height: 24px;
  /* the 10 px between two links belongs to them: each takes a finger, and the column keeps its rhythm */
  padding-block: 5px;
  margin-block: -5px;
  font: 400 14.5px/1.7 var(--fb);
  color: var(--t2);
  transition: color 0.15s ease;
}
.site-footer__link:hover { color: var(--fg); }

.site-footer__legal {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 16px 32px;
  padding-top: 24px;
  border-top: 1px solid rgba(var(--fg-rgb), 0.1);
}
.site-footer__legal-text {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 24px;
  font: 400 var(--fs-small)/1.6 var(--fb);
  color: var(--t3);
}
.site-footer__disclaimer { display: inline-flex; align-items: center; gap: 8px; }
.site-footer__tools { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.site-footer__top-btn:hover { background: var(--scii-teal); border-color: var(--scii-teal); color: var(--scii-teal-ink); }

@media (max-width: 640px) {
  .site-footer__inner { padding-block: 48px 24px; gap: 40px; }
  .site-footer__top { gap: 40px; }
  .site-footer__groups { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
