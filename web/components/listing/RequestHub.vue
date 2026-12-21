<script setup lang="ts">
/**
 * What a profile page opens from its buttons: the request form, the side panel of a request already sent and the
 * document viewer. `ask(type)`, `show(id)` and `view(…)` are called by the page.
 */
import type { ListingProfile, RequestItem, RequestType } from '~/types/directory'
import { toastApiError } from '~/utils/notify'

const props = defineProps<{ item: ListingProfile }>()
const emit = defineEmits<{ changed: [] }>()
const type = ref<RequestType | null>(null)
const current = ref<RequestItem | null>(null)
const file = ref<{ share?: string | null, document?: string | null } | null>(null)
const { load } = useRequestApi('investor')
const auth = useAuthStore()
const route = useRoute()
const localePath = useLocalePath()

const name = computed(() => openValue(props.item.name) ?? '')
const ask = (t: RequestType) => {
  if (!auth.isAuthenticated) return navigateTo({ path: localePath('/auth/login'), query: { redirect: route.fullPath } })
  const row = props.item.actions.items.find((a) => a.type === t)
  if (row?.state === 'available') type.value = t
  else if (row?.state === 'open' && row.request) void show(row.request.id)
}
const show = async (id: string) => {
  try { current.value = await load(id) } catch (e) { void toastApiError(e) }
}
const view = (f: { share?: string | null, document?: string | null }) => { file.value = f }
const sent = () => emit('changed')
const update = (r: RequestItem) => { current.value = r; emit('changed') }
const quota = computed(() => props.item.actions.items.find((a) => a.type === type.value)?.quota ?? null)
const minTicket = computed(() => openValue(props.item.ask.terms)?.min_ticket ?? null)
defineExpose({ ask, show, view })
</script>

<template>
  <div>
    <RequestDialog v-if="type" open :type="type" :listing="{ id: item.id, path: item.path, name, type: item.type }" :consents="item.consents" :quota="quota" :min-ticket="minTicket" @close="type = null" @sent="sent" />
    <RequestPanel :item="current" side="investor" @close="current = null" @update="update" />
    <LazyRequestDeckViewer v-if="file" :share="file.share" :listing="item.id" :document="file.document" @close="file = null; emit('changed')" @pitch="file = null; ask('pitch')" />
  </div>
</template>
