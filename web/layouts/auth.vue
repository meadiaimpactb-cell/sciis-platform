<script setup lang="ts">
const localePath = useLocalePath()
</script>

<!--
  Auth layout: the brand side (AuthStory) stays in view while the form side scrolls; the form side sits on the page colour
  with a top bar (logo on phones, language, theme). Below 1024 px only the form side is shown.
-->
<template>
  <div class="min-h-screen grid lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] bg-bg" data-copy>
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:start-2 focus:z-50 bg-surface text-ink px-3 py-2 rounded-lg shadow">{{ $t('app.skipToContent') }}</a>
    <AuthStory />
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
