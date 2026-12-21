<script setup lang="ts">
/** The seat of a member: partner or affiliate, founding partner, relationship manager and renewal date. */
import type { Membership, Paginated } from '~/types/api'
import { parseApiError } from '~/utils/apiError'
import { toastApiError, toastSuccess } from '~/utils/notify'

const props = defineProps<{ membership: Membership }>()
const emit = defineEmits<{ saved: [] }>()
const { t } = useI18n()
const api = useApi()
const auth = useAuthStore()
const { data: options } = useDirectoryOptions()
const form = reactive({ tier: 'affiliate', is_founding_partner: false, relationship_manager_id: '' as string, renews_on: '' })
watch(() => props.membership, (m) => Object.assign(form, { tier: m.tier ?? m.tier_requested ?? 'affiliate', is_founding_partner: !!m.is_founding_partner, relationship_manager_id: m.relationship_manager ? String(m.relationship_manager.id) : '', renews_on: m.renews_on ?? '' }), { immediate: true })
const staff = ref<{ id: number, name: string }[]>([])
onMounted(() => api.get<Paginated<{ id: number, name: string }>>('/admin/users', { role: 'membership_officer,matching_officer,super_admin', per_page: 100 }).then((r) => { staff.value = r.data ?? [] }).catch(() => {}))
const managers = computed(() => {
  const list = [...staff.value]
  const own = props.membership.relationship_manager
  if (own && !list.some((x) => x.id === own.id)) list.unshift(own)
  return list.map((x) => ({ value: String(x.id), label: x.name }))
})
const busy = ref(false)
const errors = ref<Record<string, string>>({})
const save = async () => {
  busy.value = true
  errors.value = {}
  try {
    await api.patch(`/admin/memberships/${props.membership.id}/tier`, { tier: form.tier, is_founding_partner: form.tier === 'partner' && form.is_founding_partner, relationship_manager_id: form.relationship_manager_id ? Number(form.relationship_manager_id) : null, renews_on: form.renews_on || null })
    toastSuccess(t('ladm.tier.saved'))
    emit('saved')
  } catch (e) {
    const p = parseApiError(e)
    if (Object.keys(p.errors).length) errors.value = p.errors
    else void toastApiError(e)
  } finally { busy.value = false }
}
</script>

<template>
  <form class="card card-pad space-y-4" @submit.prevent="save">
    <h3 class="card-title">{{ $t('ladm.tier.title') }}</h3>
    <p v-if="membership.tier_requested_label && membership.tier_requested !== membership.tier" class="text-sm text-muted">{{ $t('ladm.tier.requested', { v: membership.tier_requested_label }) }}</p>
    <FormField v-model="form.tier" type="select" name="tier" required :label="$t('ladm.tier.tier')" :options="(options?.tiers ?? []).map((x) => ({ value: x.key, label: x.label }))" :error="errors.tier" />
    <FormField v-if="form.tier === 'partner'" v-model="form.is_founding_partner" type="checkbox" name="is_founding_partner" :label="$t('ladm.tier.founding')" :help="options ? $t('ladm.tier.seats', { n: options.founding.taken, all: options.founding.seats }) : undefined" :error="errors.is_founding_partner" />
    <FormField v-model="form.relationship_manager_id" type="select" name="relationship_manager_id" :label="$t('ladm.tier.manager')" :help="$t('ladm.tier.managerHelp')" :options="managers" :error="errors.relationship_manager_id" />
    <FormField v-model="form.renews_on" type="date" name="renews_on" :label="$t('ladm.tier.renews')" :error="errors.renews_on" />
    <AppButton v-if="auth.canAny('memberships.approve')" type="submit" block variant="secondary" :loading="busy">{{ $t('ladm.tier.save') }}</AppButton>
  </form>
</template>
