<script setup lang="ts">
import type { NuxtError } from '#app'
const props = defineProps<{ error: NuxtError }>()
const code = computed(() => ([403, 404, 500].includes(props.error.statusCode ?? 500) ? (props.error.statusCode as number) : 500))
const handleBack = () => clearError({ redirect: '/' })
const { t, locale } = useI18n()
// Error pages must never be indexed (avoids soft-404s when the static host serves the SPA shell).
useHead({ htmlAttrs: { lang: () => locale.value, dir: () => (locale.value === 'ar' ? 'rtl' : 'ltr') }, title: () => t(`errors.${code.value}.title`), meta: [{ name: 'robots', content: 'noindex, nofollow' }] })
</script>

<template>
  <div data-theme="dark" class="err">
    <div class="err__photo" aria-hidden="true"><SitePhoto name="najdi-evening" alt="" sizes="100vw" priority /></div>
    <main class="container-x relative w-full">
      <BrandLogo />
      <p class="mt-14 text-[4.5rem] font-semibold leading-none text-ink num">{{ code }}</p>
      <h1 class="section-title mt-5 max-w-xl">{{ $t(`errors.${code}.title`) }}</h1>
      <p class="mt-3 max-w-lg text-lg text-t2">{{ $t(`errors.${code}.text`) }}</p>
      <AppButton class="mt-8" size="lg" @click="handleBack">{{ $t('errors.backHome') }}</AppButton>
    </main>
  </div>
</template>

<style scoped>
.err { position: relative; isolation: isolate; display: flex; align-items: center; min-height: 100vh; padding-block: 48px; overflow: hidden; background: #131c4a; color: var(--fg); }
.err__photo { position: absolute; z-index: -1; inset-block: 0; inset-inline: 32% 0; -webkit-mask-image: linear-gradient(var(--to), transparent 4%, #000 62%); mask-image: linear-gradient(var(--to), transparent 4%, #000 62%); }
[dir='rtl'] .err__photo { --to: to left; }
[dir='ltr'] .err__photo { --to: to right; }
@media (max-width: 1023px) { .err__photo { inset-inline: 0; opacity: 0.34; -webkit-mask-image: none; mask-image: none; } }
</style>
