<script setup lang="ts">
/**
 * «أنا…» join chooser: investor (choose a seat on /membership), startup, or opportunity owner — each card goes to its
 * sign-up, with a quieter link to the page that explains it first. One instance lives in the default layout; open it
 * with useJoinChooser().open($event).
 */
const { isOpen, close } = useJoinChooser()
const localePath = useLocalePath()
const route = useRoute()
const { callRequest, joinPath } = usePlatformContact()
const { $btn } = useNuxtApp()
watch(() => route.fullPath, () => { if (isOpen.value) close(false) })

const paths = computed(() => [
  { key: 'investor', button: 'join.investor' as const, to: joinPath.value, alt: '/auth/register?type=investor_affiliate', icon: 'users' },
  { key: 'startup', button: 'join.startup' as const, to: '/auth/register?type=startup', alt: '/for-startups', icon: 'rocket' },
  { key: 'owner', button: 'join.owner' as const, to: '/auth/register?type=opportunity_owner', alt: '/for-opportunity-owners', icon: 'layers' },
].filter((p) => $btn(p.button)))
</script>

<template>
  <Modal :open="isOpen" :title="$t('join.title')" size="lg" @close="close()">
    <p class="-mt-1 mb-4 text-sm text-muted">{{ $t('join.sub') }}</p>
    <ul class="grid gap-4 sm:grid-cols-3" role="list">
      <li v-for="p in paths" :key="p.key" class="site-glass relative flex flex-col overflow-hidden p-5 transition hover:border-accent/60 focus-within:ring-2 focus-within:ring-accent-text">
        <span class="tile tile-teal" aria-hidden="true"><UiIcon :name="p.icon" /></span>
        <h3 class="card-title mt-4">
          <NuxtLink :to="localePath(p.to)" class="after:absolute after:inset-0 focus:outline-none" @click="close(false)">{{ $t(`join.${p.key}.title`) }}</NuxtLink>
        </h3>
        <p class="mt-1.5 flex-1 text-sm leading-6 text-muted">{{ $t(`join.${p.key}.text`) }}</p>
        <span class="mt-4 inline-flex items-center gap-1.5 text-sm font-semibold text-accent-text" aria-hidden="true">{{ $t(`join.${p.key}.cta`) }}<UiIcon name="arrow" class="rtl:-scale-x-100" /></span>
        <NuxtLink :to="localePath(p.alt)" class="relative z-10 mt-3 w-fit rounded text-xs text-muted underline-offset-4 hover:text-accent-text hover:underline kbd-focus" @click="close(false)">{{ $t(`join.${p.key}.alt`) }}</NuxtLink>
      </li>
    </ul>
    <div class="mt-5 flex flex-col justify-between gap-3 text-sm sm:flex-row sm:items-center">
      <p v-if="$btn('join.tools') || (callRequest && $btn('join.call'))" class="text-muted">{{ $t('join.notSure') }} <NuxtLink v-if="$btn('join.tools')" :to="localePath('/tools')" class="link font-medium" @click="close(false)">{{ $t('join.tryTools') }}</NuxtLink><template v-if="callRequest && $btn('join.call')"><template v-if="$btn('join.tools')"> {{ $t('join.or') }}</template> <NuxtLink :to="localePath('/request-call')" class="link font-medium" @click="close(false)">{{ $t('nav.requestCall') }}</NuxtLink></template></p>
      <p v-if="$btn('join.login')" class="text-muted">{{ $t('join.haveAccount') }} <NuxtLink :to="localePath('/auth/login')" class="link font-medium" @click="close(false)">{{ $t('nav.login') }}</NuxtLink></p>
    </div>
  </Modal>
</template>
