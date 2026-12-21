<script setup lang="ts">
/** Member network — only members who chose to be listed, with name, short bio and interests; ask the council for an introduction. */
import { toastSuccess } from '~/utils/notify'

definePageMeta({ layout: 'portal', middleware: ['investor'] })
const { t } = useI18n()
useHead({ title: t('iw.network.title') })
const api = useApi()
const auth = useAuthStore()
const { dateTime } = useFormat()
type Member = { id: string, name: string, bio: string | null, tier: string | null, interests: string[], introduction_open: boolean }
type Res = { data: Member[], meta: { total: number, shown: number, limited: boolean, listed: boolean } }
const q = ref('')
const { data, loading, refresh, error } = useAsyncResource(() => (auth.isApprovedMember ? api.get<Res>('/investor/network/members', { q: q.value || undefined }) : Promise.resolve(null)))
const intros = useAsyncResource(() => (auth.isApprovedMember ? api.get<{ data: { id: string, member: string | null, note: string | null, status: string, status_label: string, council_note: string | null, created_at: string | null }[] }>('/investor/network/introductions').then((r) => r.data).catch(() => []) : Promise.resolve([])))
let timer: ReturnType<typeof setTimeout> | undefined
watch(q, () => { clearTimeout(timer); timer = setTimeout(refresh, 300) })
const target = ref<Member | null>(null)
const note = ref('')
const busy = ref(false)
const ask = async () => {
  if (!target.value) return
  busy.value = true
  try {
    await api.post('/investor/network/introductions', { member_id: target.value.id, note: note.value || null })
    toastSuccess(t('iw.network.sent'))
    target.value = null; note.value = ''
    await Promise.all([refresh(), intros.refresh()])
  } finally { busy.value = false }
}
</script>

<template>
  <div>
    <PageHeader :title="$t('iw.network.title')" :sub="$t('iw.network.sub')" />
    <MemberGate>
      <InlineAlert v-if="data && !data.meta.listed" tone="info" class="mb-6">{{ $t('iw.network.notListed') }} <NuxtLink :to="$localePath('/app/investor/settings')" class="link">{{ $t('iw.network.listMe') }}</NuxtLink></InlineAlert>
      <InlineAlert v-if="error" tone="warning" class="mb-6">{{ $t('iw.network.off') }}</InlineAlert>
      <FormField v-model="q" name="q" type="text" :label="$t('iw.network.search')" class="max-w-sm" />
      <div v-if="loading && !data" class="mt-6 h-48 animate-pulse rounded-3xl bg-field" />
      <ul v-else-if="data?.data.length" class="mt-6 grid gap-5 md:grid-cols-2 xl:grid-cols-3" role="list">
        <li v-for="m in data.data" :key="m.id" class="flex flex-col rounded-3xl border border-border bg-surface p-5">
          <div class="flex items-center gap-3"><UserAvatar :name="m.name" size="md" /><div class="min-w-0"><p class="truncate font-semibold text-ink">{{ m.name }}</p><p v-if="m.tier" class="text-sm text-muted">{{ m.tier }}</p></div></div>
          <p v-if="m.bio" class="mt-3 flex-1 text-sm text-t2">{{ m.bio }}</p>
          <ul v-if="m.interests.length" class="mt-3 flex flex-wrap gap-1.5"><li v-for="x in m.interests" :key="x" class="rounded-full bg-teal-50 px-2.5 py-0.5 text-xs text-accent-text">{{ x }}</li></ul>
          <AppButton class="mt-4 self-start" variant="secondary" size="sm" :disabled="m.introduction_open || !data.meta.listed" @click="target = m">{{ m.introduction_open ? $t('iw.network.pending') : $t('iw.network.introduce') }}</AppButton>
        </li>
      </ul>
      <EmptyState v-else-if="data" class="mt-6" :title="$t('iw.network.empty')" />
      <p v-if="data?.meta.limited" class="mt-4 text-sm text-muted num">{{ $t('iw.network.limited', { n: data.meta.shown, m: data.meta.total }) }}</p>
      <SectionCard v-if="intros.data.value?.length" class="mt-10" :title="$t('iw.network.mine')" flush>
        <ul class="divide-y divide-border"><li v-for="i in intros.data.value" :key="i.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3"><span><span class="font-medium text-ink">{{ i.member }}</span><span v-if="i.created_at" class="ms-2 text-sm text-muted">{{ dateTime(i.created_at) }}</span><span v-if="i.council_note" class="block text-sm text-t2">{{ i.council_note }}</span></span><StateChip :tone="i.status === 'introduced' ? 'ok' : i.status === 'declined' ? 'bad' : 'wait'">{{ i.status_label }}</StateChip></li></ul>
      </SectionCard>
    </MemberGate>
    <Modal :open="!!target" :title="$t('iw.network.askTitle', { name: target?.name ?? '' })" @close="target = null">
      <p class="mb-4 text-t2">{{ $t('iw.network.askText') }}</p>
      <FormField v-model="note" type="textarea" name="note" :label="$t('iw.network.note')" :maxlength="500" />
      <template #footer><AppButton variant="ghost" @click="target = null">{{ $t('common.cancel') }}</AppButton><AppButton :loading="busy" @click="ask">{{ $t('iw.network.send') }}</AppButton></template>
    </Modal>
  </div>
</template>
