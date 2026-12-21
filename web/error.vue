<script setup lang="ts">
import type { NuxtError } from '#app'
const props = defineProps<{ error: NuxtError }>()
const code = computed(() => ([403, 404, 500].includes(props.error.statusCode ?? 500) ? (props.error.statusCode as number) : 500))
const handleBack = () => clearError({ redirect: '/' })
const { t } = useI18n()
// Error pages must never be indexed (avoids soft-404s when the static host serves the SPA shell).
useHead({ title: () => t(`errors.${code.value}.title`), meta: [{ name: 'robots', content: 'noindex, nofollow' }] })
</script>

<template>
  <div class="surface-hero relative min-h-screen flex items-center p-6">
    <OrbitBackdrop />
    <main class="container-x relative w-full">
      <BrandLogo />
      <p class="mt-14 text-[4.5rem] font-semibold leading-none text-ink num">{{ code }}</p>
      <h1 class="section-title mt-5 max-w-xl">{{ $t(`errors.${code}.title`) }}</h1>
      <p class="mt-3 max-w-lg text-lg text-t2">{{ $t(`errors.${code}.text`) }}</p>
      <AppButton class="mt-8" size="lg" @click="handleBack">{{ $t('errors.backHome') }}</AppButton>
    </main>
  </div>
</template>
