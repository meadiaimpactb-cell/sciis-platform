<script setup lang="ts">
/**
 * The request buttons of a profile, as the server says they stand for this viewer: available, already sent, used up for
 * this month, waiting after a refusal, closed, or for members only. The first one is the single main button.
 */
import type { ListingProfile, RequestAction, RequestType } from '~/types/directory'

const props = withDefaults(defineProps<{ item: ListingProfile, bar?: boolean }>(), { bar: false })
const emit = defineEmits<{ request: [RequestType], open: [string] }>()
const { date } = useFormat()
const auth = useAuthStore()
const { track } = useTrack()
const { joinPath } = usePlatformContact()
const { $btn } = useNuxtApp()
const items = computed(() => shownActions(props.item.actions, $btn))
const locked = computed(() => items.value.length > 0 && items.value.every((a) => a.state === 'locked'))
const reason = computed(() => items.value[0]?.reason ?? 'members')
const list = computed(() => (props.bar ? items.value.slice(0, 1) : items.value))
const lead = computed(() => items.value.find((a) => a.state === 'available')?.type ?? items.value[0]?.type)
const key = (type: RequestType) => requestKey(type, props.item.type)
const variant = (a: RequestAction) => (a.type === lead.value ? 'primary' : 'secondary')
const joinTo = computed(() => (reason.value === 'pending' || (auth.isAuthenticated && auth.isInvestor) ? '/app/investor/dashboard' : joinPath.value))
const quota = computed(() => items.value.filter((a) => a.quota?.limit != null && a.state !== 'hidden'))
</script>

<template>
  <div v-if="items.length" :class="bar ? 'contents' : 'grid gap-3'">
    <template v-if="locked">
      <AppButton v-if="joinTo.startsWith('/app/') || $btn('listing.join')" :data-btn="joinTo.startsWith('/app/') ? undefined : 'listing.join'" block size="lg" :to="joinTo" @click="track('locked_block_cta', { reason, place: 'actions' })">
        <UiIcon :name="reason === 'pending' ? 'clock' : 'M7 11V8a5 5 0 0110 0v3M5 11h14v10H5z'" />{{ $t(`directory.action.locked.${reason === 'pending' ? 'pending' : `${lead}`}`) }}
      </AppButton>
      <p v-if="!bar" class="text-sm text-muted">{{ $t(`directory.locked.text.${reason}`) }}</p>
    </template>
    <template v-for="a in list" v-else :key="a.type">
      <AppButton v-if="a.state === 'available'" :data-btn="`listing.${a.type}`" block :size="a.type === lead ? 'lg' : 'md'" :variant="variant(a)" @click="emit('request', a.type)">{{ $t(`request.dialog.title.${key(a.type)}`) }}</AppButton>
      <AppButton v-else-if="a.state === 'open'" block variant="secondary" @click="emit('open', a.request!.id)"><UiIcon name="checkCircle" class="text-accent-text" />{{ $t(`directory.action.sent.${key(a.type)}`) }}<i class="sep" aria-hidden="true" />{{ a.request!.status_label }}</AppButton>
      <div v-else :data-btn="`listing.${a.type}`">
        <AppButton block disabled variant="secondary">{{ $t(`request.dialog.title.${key(a.type)}`) }}</AppButton>
        <p v-if="!bar" class="mt-1.5 text-sm text-muted">{{ a.state === 'waiting' ? $t('directory.action.waiting', { v: date(a.available_on) }) : a.state === 'quota' ? $t('directory.action.quota', { n: a.quota?.limit ?? 0 }) : $t(`directory.action.closed.${key(a.type)}`) }}</p>
      </div>
    </template>
    <p v-if="!bar && !locked && quota.length" class="text-sm text-muted num"><template v-for="(a, i) in quota" :key="a.type"><br v-if="i" />{{ $t(`directory.action.left.${key(a.type)}`, { n: a.quota!.remaining ?? 0, m: a.quota!.limit }) }}</template></p>
  </div>
</template>
