<script setup lang="ts">
/**
 * Locked content: the shape of what is behind it (never its data), why it is closed and one next step.
 * reasons — members: join · pending: waiting for the membership decision · partners: partner investors only ·
 * `bare` keeps only the shape and the title (the action stands right under it).
 * request: opens after the company accepts a request (the page passes its own action in the `request` event).
 */
import type { LockReason } from '~/types/directory'

const props = withDefaults(defineProps<{ reason?: LockReason | null, shape?: 'lines' | 'bars' | 'rows' | 'cards' | 'none', title?: string, inline?: boolean, action?: boolean, bare?: boolean | null }>(), { reason: 'members', shape: 'lines', title: undefined, inline: false, action: true, bare: null })
/** A page with many locked blocks shows the reason and the button once; the rest keep their shape and title only. */
const quiet = computed(() => props.bare ?? (inject('lock-bare', false) && props.reason !== 'request'))
const emit = defineEmits<{ request: [] }>()
const auth = useAuthStore()
const { track } = useTrack()
const { joinPath } = usePlatformContact()
const cta = computed(() => {
  if (props.reason === 'pending') return { to: '/app/investor/dashboard', key: 'pending' }
  if (props.reason === 'partners') return { to: joinPath.value, key: 'partners' }
  if (props.reason === 'request') return null
  return auth.isAuthenticated && auth.isInvestor ? { to: '/app/investor/dashboard', key: 'finish' } : { to: joinPath.value, key: 'members' }
})
const click = () => track('locked_block_cta', { reason: props.reason ?? 'members' })
</script>

<template>
  <span v-if="inline" class="lock-inline"><svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6 8V6a4 4 0 1 1 8 0v2h.5A1.500 1.500 0 0 1 16 9.500v6a1.500 1.500 0 0 1-1.500 1.500h-9A1.500 1.500 0 0 1 4 15.500v-6A1.500 1.500 0 0 1 5.500 8H6Zm1.800 0h4.400V6a2.200 2.200 0 1 0-4.400 0v2Z" /></svg>{{ $t(`directory.locked.short.${reason ?? 'members'}`) }}</span>
  <div v-else class="lock" :class="shape === 'none' && 'lock--flat'">
    <div v-if="shape !== 'none'" class="lock__shape" :class="`lock__shape--${shape}`" aria-hidden="true">
      <template v-if="shape === 'bars'"><span v-for="(h, i) in [38, 55, 47, 72, 90]" :key="i" :style="{ height: `${h}%` }" /></template>
      <template v-else-if="shape === 'rows'"><span v-for="i in 4" :key="i"><i /><i /><i /></span></template>
      <template v-else-if="shape === 'cards'"><span v-for="i in 3" :key="i" /></template>
      <template v-else><span v-for="(w, i) in [92, 78, 85, 60]" :key="i" :style="{ width: `${w}%` }" /></template>
    </div>
    <div class="lock__box">
      <span class="lock__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7 11V8a5 5 0 0 1 10 0v3M5 11h14v10H5zM12 15v2.500" /></svg></span>
      <p class="lock__title">{{ title ?? $t(`directory.locked.title.${reason ?? 'members'}`) }}</p>
      <p v-if="!quiet" class="lock__text">{{ $t(`directory.locked.text.${reason ?? 'members'}`) }}</p>
      <AppButton v-if="cta && !quiet && (cta.to.startsWith('/app/') || $btn('listing.join'))" :data-btn="cta.to.startsWith('/app/') ? undefined : 'listing.join'" :to="cta.to" size="sm" class="mt-3" @click="click">{{ $t(`directory.locked.cta.${cta.key}`) }}</AppButton>
      <AppButton v-else-if="!cta && action && !quiet" size="sm" class="mt-3" @click="click(); emit('request')">{{ $t('directory.locked.cta.request') }}</AppButton>
    </div>
  </div>
</template>

<style scoped>
.lock-inline { display: inline-flex; align-items: baseline; gap: 4px; font-size: 0.8125rem; font-weight: 500; color: rgb(var(--c-muted)); }
.lock-inline svg { width: 14px; height: 14px; align-self: center; }
.lock { position: relative; overflow: hidden; border-radius: 22px; border: 1px solid rgb(var(--c-border)); background: rgb(var(--c-navy-50) / 0.6); min-height: 230px; display: grid; place-items: center; padding: 24px 16px; }
.lock--flat { min-height: 0; }
.lock__shape { position: absolute; inset: 20px; filter: blur(5px); opacity: 0.55; display: flex; gap: 14px; }
.lock__shape span { background: rgb(var(--c-muted) / 0.35); border-radius: 8px; }
.lock__shape--lines { flex-direction: column; justify-content: center; }
.lock__shape--lines span { height: 14px; }
.lock__shape--bars { align-items: flex-end; justify-content: space-around; }
.lock__shape--bars span { width: 12%; background: rgba(var(--accent-rgb), 0.5); }
.lock__shape--rows { flex-direction: column; }
.lock__shape--rows span { display: flex; justify-content: space-between; background: none; padding-block: 8px; border-bottom: 1px solid rgb(var(--c-border)); border-radius: 0; }
.lock__shape--rows i { display: block; height: 12px; width: 22%; border-radius: 6px; background: rgb(var(--c-muted) / 0.4); }
.lock__shape--cards span { flex: 1; border-radius: 16px; }
.lock__box { position: relative; max-width: 26rem; text-align: center; padding: 18px 20px; border-radius: 18px; background: rgb(var(--c-surface)); }
.lock--flat .lock__box { box-shadow: none; background: none; padding: 0; }
.lock__icon { display: inline-flex; width: 40px; height: 40px; align-items: center; justify-content: center; border-radius: 12px; color: rgb(var(--c-teal-700)); background: rgb(var(--c-teal-50)); border: 1px solid rgba(var(--accent-rgb), 0.5); }
.lock__icon svg { width: 20px; height: 20px; }
.lock__title { margin-top: 10px; font-weight: 600; color: rgb(var(--c-ink)); }
.lock__text { margin-top: 2px; font-size: 0.875rem; line-height: 1.5rem; color: rgb(var(--c-muted)); }
</style>
