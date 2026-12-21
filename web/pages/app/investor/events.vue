<script setup lang="ts">
/** Member events: public, members-only and — for partners — partners-only, with the registration state. */
definePageMeta({ layout: 'portal', middleware: ['investor'] })
const { t } = useI18n()
useHead({ title: t('iw.events.title') })
const api = useApi()
const auth = useAuthStore()
const { dateTime } = useFormat()
type Ev = { slug: string, title: string, summary: string | null, starts_at: string | null, ends_at: string | null, location: string | null, audience: string, audience_label: string, registration_enabled: boolean, registration_url: string | null, registered: boolean, is_past: boolean }
const { data, loading } = useAsyncResource(() => (auth.isApprovedMember ? api.get<{ data: Ev[] }>('/investor/network/events').then((r) => r.data) : Promise.resolve(null)))
const coming = computed(() => (data.value ?? []).filter((e) => !e.is_past))
const past = computed(() => (data.value ?? []).filter((e) => e.is_past).reverse())
</script>

<template>
  <div>
    <PageHeader :title="$t('iw.events.title')" :sub="$t('iw.events.sub')" />
    <MemberGate>
      <div v-if="loading && !data" class="h-48 animate-pulse rounded-3xl bg-field" />
      <template v-else>
        <ul v-if="coming.length" class="grid gap-5 md:grid-cols-2" role="list">
          <li v-for="e in coming" :key="e.slug" class="rounded-3xl border border-border bg-surface p-6">
            <div class="flex flex-wrap items-center gap-2"><StateChip :tone="e.audience === 'public' ? 'off' : 'ok'">{{ e.audience_label }}</StateChip><StateChip v-if="e.registered" tone="ok" icon="check">{{ $t('iw.events.registered') }}</StateChip></div>
            <h2 class="mt-3 font-display text-lg font-bold text-ink">{{ e.title }}</h2>
            <p v-if="e.starts_at" class="mt-1 text-sm text-muted">{{ dateTime(e.starts_at) }}<span v-if="e.location"><i class="sep" aria-hidden="true" />{{ e.location }}</span></p>
            <p v-if="e.summary" class="mt-3 line-clamp-3 text-sm text-t2">{{ e.summary }}</p>
            <AppButton :to="`/events/${e.slug}`" variant="secondary" size="sm" class="mt-4">{{ e.registered ? $t('iw.events.view') : $t('iw.events.register') }}</AppButton>
          </li>
        </ul>
        <EmptyState v-else :title="$t('iw.events.empty')" />
        <template v-if="past.length">
          <h2 class="mt-10 font-display text-xl font-bold text-ink">{{ $t('iw.events.past') }}</h2>
          <ul class="mt-4 divide-y divide-border rounded-3xl border border-border bg-surface"><li v-for="e in past" :key="e.slug" class="flex flex-wrap justify-between gap-2 px-5 py-3"><NuxtLink :to="$localePath(`/events/${e.slug}`)" class="text-ink hover:text-accent-text">{{ e.title }}</NuxtLink><span v-if="e.starts_at" class="text-sm text-muted">{{ dateTime(e.starts_at) }}</span></li></ul>
        </template>
      </template>
    </MemberGate>
  </div>
</template>
