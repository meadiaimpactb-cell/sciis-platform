<script setup lang="ts">
/**
 * «اطلب لقاءً تعريفيًا» — a visitor asks the council for a meeting about one project of «مشاريعنا». The window asks for a
 * mobile number and an e-mail, nothing else; the request lands in admin → «طلبات اللقاءات التعريفية»
 * (pages/app/admin/project-meetings.vue). After sending, the window stays and says what happens next.
 */
import { z } from 'zod'
import type { PortfolioProject } from '~/types/api'
import { emailField, phoneField } from '~/utils/validation'

const props = defineProps<{ project: PortfolioProject | null }>()
const emit = defineEmits<{ close: [] }>()
const api = useApi()
const auth = useAuthStore()
const applicant = useApplicant()
const localePath = useLocalePath()
const { track } = useTrack()

const schema = z.object({ phone: phoneField, email: emailField, website: z.string().optional() })
const empty = { phone: '', email: '', website: '' }
const form = useZodForm(schema as never, { ...empty })
const v = form.values as typeof empty
const errors = form.errors
const sent = ref(false)
const done = ref<HTMLElement | null>(null)
// focus waits on the form while the mobile field loads, then moves to it unless the visitor already went elsewhere
const formEl = ref<HTMLFormElement | null>(null)
const toPhone = () => { const f = formEl.value; if (f && document.activeElement === f) f.querySelector<HTMLInputElement>('input[type=tel]:not([disabled])')?.focus() }
// the name stays in the title while the window closes
const shown = ref<PortfolioProject | null>(props.project)

watch(() => props.project, (p) => {
  if (!p) return
  shown.value = p
  sent.value = false
  // what the visitor typed in another form of this visit, else the member's own account (never a team account)
  const kept = import.meta.client ? applicant.read() : null
  const me = auth.isMember ? auth.me : null
  form.reset({ phone: kept?.phone || me?.phone || '', email: kept?.email || me?.email || '' } as never)
}, { immediate: true })

const submit = () => form.submit(async () => {
  const p = shown.value
  if (!p) return
  await api.post(`/public/portfolio/${p.slug}/meeting-requests`, { phone: v.phone, email: v.email.trim(), website: v.website || undefined })
  applicant.keep({ ...(applicant.read() ?? {}), phone: v.phone, email: v.email.trim() })
  track('project_meeting_requested', { project: p.slug })
  sent.value = true
  await nextTick()
  done.value?.focus()
})
</script>

<template>
  <Modal :open="!!project" :title="shown ? $t('portfolio.meet.title', { name: shown.name }) : ''" size="sm" @close="emit('close')">
    <div v-if="sent" ref="done" tabindex="-1" role="status" class="pmeet__done outline-none">
      <UiIcon name="checkCircle" class="h-9 w-9 text-accent-text" />
      <h3 class="pmeet__h">{{ $t('portfolio.meet.sentTitle') }}</h3>
      <p class="pmeet__p">{{ $t('portfolio.meet.sentText', { name: shown?.name ?? '' }) }}</p>
    </div>
    <form v-else id="pmeet-form" ref="formEl" tabindex="-1" data-autofocus class="grid gap-5 outline-none" novalidate @submit.prevent="submit">
      <p class="pmeet__p">{{ $t('portfolio.meet.lead') }}</p>
      <PhoneField v-model="v.phone" name="phone" :label="$t('common.phone')" :error="errors.phone" required @ready="toPhone" />
      <FormField v-model="v.email" name="email" type="email" autocomplete="email" ltr :label="$t('common.email')" :error="errors.email" required />
      <div class="hidden" aria-hidden="true"><label for="pmeet-website">Website</label><input id="pmeet-website" v-model="v.website" type="text" tabindex="-1" autocomplete="off"></div>
      <p class="pmeet__note">{{ $t('portfolio.meet.privacy') }} <NuxtLink :to="localePath('/legal/privacy')" target="_blank" class="link">{{ $t('footer.privacy') }}</NuxtLink></p>
      <FormAlert />
    </form>
    <template #footer>
      <AppButton v-if="sent" data-autofocus @click="emit('close')">{{ $t('common.close') }}</AppButton>
      <template v-else>
        <AppButton variant="ghost" @click="emit('close')">{{ $t('common.cancel') }}</AppButton>
        <AppButton type="submit" form="pmeet-form" :loading="form.submitting.value">{{ $t('portfolio.meet.submit') }}</AppButton>
      </template>
    </template>
  </Modal>
</template>

<style scoped>
.pmeet__p { font: 400 var(--fs-body)/1.85 var(--fb); color: var(--t2); text-wrap: pretty; }
.pmeet__note { font: 400 13.5px/1.8 var(--fb); color: var(--t3); }
.pmeet__done { padding-block: 6px 4px; }
.pmeet__h { margin-top: 14px; font: 700 19px/1.6 var(--fd); color: var(--fg); }
.pmeet__done .pmeet__p { margin-top: 6px; }
</style>
