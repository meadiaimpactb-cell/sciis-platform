<script setup lang="ts">
/** Workspace pages that open after approval: until then, one reason and one way forward instead of an empty page. */
const auth = useAuthStore()
defineProps<{ title?: string }>()
</script>

<template>
  <slot v-if="auth.isApprovedMember" />
  <div v-else class="rounded-3xl border border-dashed border-border bg-surface px-6 py-14 text-center">
    <span class="tile tile-teal mx-auto" aria-hidden="true"><UiIcon name="shield" /></span>
    <h2 class="mt-4 font-display text-xl font-bold text-ink">{{ title ?? $t('iw.gate.title') }}</h2>
    <p class="mx-auto mt-2 max-w-md text-t2">{{ $t('iw.gate.text') }}</p>
    <AppButton to="/app/investor/dashboard" class="mt-6">{{ $t('iw.gate.cta') }}</AppButton>
  </div>
</template>
