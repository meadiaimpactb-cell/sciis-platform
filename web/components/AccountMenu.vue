<script setup lang="ts">
/** After sign-in the header's «join» button becomes this menu: the portal, requests, account settings, sign out. */
import { confirmDialog } from '~/utils/notify'

const auth = useAuthStore()
const { t } = useI18n()
const localePath = useLocalePath()
const { requestsPath } = useWorkspace()
const pop = ref<{ close: (focus?: boolean) => void } | null>(null)
const tier = computed(() => auth.me?.membership?.tier_label ?? null)
const out = async () => {
  pop.value?.close()
  if (!(await confirmDialog(t('nav.account.logoutTitle'), t('nav.account.logoutText'), t('nav.account.logout'), 'warning'))) return
  if (await auth.logout()) await navigateTo(localePath('/'))
}
</script>

<template>
  <Popover ref="pop" align="end" width="17rem" :label="$t('nav.account.menu')">
    <template #trigger="{ toggle, attrs }">
      <button type="button" class="acct kbd-focus" v-bind="attrs" :aria-label="$t('nav.account.menu')" @click="toggle"><UserAvatar :name="auth.me?.name ?? ''" size="sm" /><span class="acct__name">{{ auth.me?.name }}</span><svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 8 5 5 5-5" /></svg></button>
    </template>
    <div class="px-2 pb-2 pt-1">
      <p class="truncate px-2 font-semibold text-ink">{{ auth.me?.name }}</p>
      <p class="truncate px-2 text-sm text-muted">{{ tier ?? auth.me?.type_label }}</p>
      <ul class="mt-2 border-t border-border pt-2">
        <li><NuxtLink :to="localePath(auth.homePath)" class="acct__item" @click="pop?.close()"><UiIcon name="home" />{{ $t('nav.account.home') }}</NuxtLink></li>
        <li v-if="requestsPath"><NuxtLink :to="localePath(requestsPath)" class="acct__item" @click="pop?.close()"><UiIcon name="inbox" />{{ $t('nav.account.requests') }}</NuxtLink></li>
        <li><NuxtLink :to="localePath(auth.isInvestor ? '/app/investor/settings' : '/app/account')" class="acct__item" @click="pop?.close()"><UiIcon name="settings" />{{ $t('nav.account.settings') }}</NuxtLink></li>
        <li class="mt-1 border-t border-border pt-1"><button type="button" class="acct__item w-full" @click="out"><UiIcon name="logout" />{{ $t('nav.account.logout') }}</button></li>
      </ul>
    </div>
  </Popover>
</template>

<style scoped>
.acct { display: inline-flex; align-items: center; gap: 8px; height: 44px; padding-inline: 6px 12px; border-radius: 999px; border: 1px solid rgba(var(--fg-rgb), 0.18); color: var(--fg); font: 500 14px var(--fb); max-width: 15rem; }
.acct:hover { background: rgba(var(--fg-rgb), 0.06); }
.acct__name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
@media (max-width: 640px) { .acct__name { display: none; } .acct { padding-inline: 4px 8px; } }
.acct__item { display: flex; align-items: center; gap: 10px; min-height: 44px; padding-inline: 8px; border-radius: 10px; color: rgb(var(--c-text)); font-size: 0.9375rem; text-align: start; }
.acct__item:hover { background: rgb(var(--c-ink) / 0.06); color: rgb(var(--c-ink)); }
</style>
