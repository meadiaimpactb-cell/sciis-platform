<script setup lang="ts">
const localePath = useLocalePath()
</script>

<!--
  Auth layout: the brand side is a night panel (logo, tagline, the membership points and a photo cut by the emblem's
  quarter circle, running off the panel's foot) that stays in view while the form side scrolls; the form side sits on the
  page colour with a top bar (logo on phones, language, theme). Below 1024 px only the form side is shown.
-->
<template>
  <div class="min-h-screen grid lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] bg-bg">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:start-2 focus:z-50 bg-surface text-ink px-3 py-2 rounded-lg shadow">{{ $t('app.skipToContent') }}</a>
    <aside data-theme="dark" class="surface-hero hidden lg:flex lg:sticky lg:top-0 lg:h-screen flex-col gap-10 px-12 pt-12 xl:px-14">
      <NuxtLink :to="localePath('/')" class="kbd-focus rounded-lg w-fit"><BrandLogo size="lg" /></NuxtLink>
      <div class="max-w-[30rem]">
        <p class="enter-rise font-display text-3xl font-bold leading-[1.5] text-ink">{{ $t('app.tagline') }}</p>
        <ul class="q-list mt-8" role="list"><li v-for="(p, i) in ($tm('home.investorPath.points') as string[])" :key="i" class="enter-rise" :style="{ '--i': i + 2 }">{{ $rt(p) }}</li></ul>
      </div>
      <Disclaimer variant="dark" class="mt-auto [@media(min-height:760px)]:mt-0" />
      <div class="auth-photo enter-unveil hidden min-h-0 flex-1 [@media(min-height:760px)]:block"><EmblemWindow edge><SitePhoto name="riyadh-dusk" alt="" sizes="640px" class="h-full w-full" /></EmblemWindow></div>
    </aside>
    <div class="flex flex-col min-w-0">
      <DemoBanner />
      <div class="flex items-center justify-between gap-3 px-4 py-4 sm:px-6 lg:px-10 lg:py-6">
        <NuxtLink :to="localePath('/')" class="lg:hidden kbd-focus rounded-lg"><BrandLogo size="sm" /></NuxtLink>
        <span class="hidden lg:block" />
        <div class="flex items-center gap-2">
          <LangSwitch pill />
          <SiteThemeToggle />
        </div>
      </div>
      <main id="main" tabindex="-1" class="flex-1 flex items-start lg:items-center justify-center px-4 pb-12 sm:px-6 lg:px-10 lg:pb-16 focus:outline-none">
        <div class="w-full max-w-xl min-w-0 animate-fade-up"><slot /></div>
      </main>
    </div>
  </div>
</template>

<style scoped>
/* the photo leaves the panel at its outer edge; the emblem's curve faces the form */
.auth-photo { --r: clamp(120px, 24vh, 260px); margin-inline: -3rem; }
@media (min-width: 1280px) { .auth-photo { margin-inline: -3.5rem; } }
</style>
