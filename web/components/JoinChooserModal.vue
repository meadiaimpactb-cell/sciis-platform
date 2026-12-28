<script setup lang="ts">
/**
 * «أنا…» join chooser: investor (choose a seat on /membership), startup, or opportunity owner — each card goes to its
 * sign-up, with a quieter link to the page that explains it first. One instance lives in the default layout; open it
 * with useJoinChooser().open($event). Its colours, icons, order and words are the council's: admin → content →
 * «نافذة الانضمام» (utils/joinWindow.ts).
 */
import { JOIN_CARD_KEYS, JOIN_CARDS, joinLook, joinSurface, type JoinCardKey, type JoinWindowLook } from '~/utils/joinWindow'

const props = defineProps<{ /** as it is saved (useJoinWindow) */ saved?: Partial<JoinWindowLook> | null }>()
const { isOpen, close } = useJoinChooser()
const localePath = useLocalePath()
const route = useRoute()
const { t } = useI18n()
const { callRequest, joinPath } = usePlatformContact()
const { $btn } = useNuxtApp()
const { theme, sync } = useSiteTheme()
// the theme on the page now: it may have been set before anything here asked for it
watch(isOpen, (v) => { if (v) sync() }, { immediate: true })
watch(() => route.fullPath, () => { if (isOpen.value) close(false) })

const look = computed(() => joinLook(props.saved))
const night = computed(() => theme.value === 'dark')
const parts = computed(() => {
  const { header, body, footer, accent } = look.value.colors
  return { header: joinSurface(header, accent, night.value), body: joinSurface(body, accent, night.value), footer: joinSurface(footer, accent, night.value) }
})
const to = computed<Record<JoinCardKey, [string, string]>>(() => ({
  investor: [localePath(joinPath.value), localePath('/auth/register?type=investor_affiliate')],
  startup: [localePath('/auth/register?type=startup'), localePath('/for-startups')],
  owner: [localePath('/auth/register?type=opportunity_owner'), localePath('/for-opportunity-owners')],
}))
const hasFoot = computed(() => $btn('join.tools') || $btn('join.login') || (callRequest.value && $btn('join.call')))
// a narrower window when the council keeps fewer paths
const size = computed(() => (JOIN_CARD_KEYS.filter((k) => $btn(JOIN_CARDS[k].button)).length > 1 ? 'lg' : 'md'))
</script>

<template>
  <Modal :open="isOpen" :title="$t('join.title')" :size="size" :parts="parts" @close="close()">
    <JoinWindowCards :look="look" :night="night" :to="to" :say="t" :shows="$btn" @go="close(false)" />
    <template v-if="hasFoot" #footer><JoinWindowFoot :say="t" :shows="$btn" :calls="callRequest" @go="close(false)" /></template>
  </Modal>
</template>
