<script setup lang="ts">
/** «أبلغني عند إضافة فرصة» — a message when something new is listed (in one category, or anywhere). */
import { toastApiError, toastSuccess } from '~/utils/notify'

const props = withDefaults(defineProps<{ type: 'startup' | 'opportunity', category?: string | null, active?: boolean, variant?: 'primary' | 'secondary' }>(), { category: null, active: false, variant: 'secondary' })
const api = useApi()
const auth = useAuthStore()
const { t } = useI18n()
const route = useRoute()
const localePath = useLocalePath()
const on = ref(props.active)
const busy = ref(false)
watch(() => props.active, (v) => { on.value = v })
const toggle = async () => {
  if (!auth.isAuthenticated) return navigateTo({ path: localePath('/auth/login'), query: { redirect: route.fullPath } })
  busy.value = true
  try {
    await api.put('/directory/subscriptions', { type: props.type, category: props.category, active: !on.value })
    on.value = !on.value
    void toastSuccess(t(on.value ? 'directory.subscribe.on' : 'directory.subscribe.off'))
  } catch (e) { void toastApiError(e) } finally { busy.value = false }
}
</script>

<template>
  <AppButton :variant="on ? 'outline' : variant" :loading="busy" :aria-pressed="on" @click="toggle"><UiIcon :name="on ? 'check' : 'bell'" />{{ $t(on ? 'directory.subscribe.done' : `directory.subscribe.${type}`) }}</AppButton>
</template>
