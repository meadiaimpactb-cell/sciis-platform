<script setup lang="ts">
/**
 * Admin → «طلبات اللقاءات التعريفية»: the visitors who pressed «اطلب لقاءً تعريفيًا» on a project of «مشاريعنا», with the
 * mobile number and the e-mail each left. The team calls or writes, then records what happened: the state of the request
 * and a note of its own. Requests nobody answered come first. Open to those who run the site's content and to the call desk.
 */
import type { ProjectMeetingRequest, ProjectMeetingStatus } from '~/types/api'
import { confirmDanger, toastApiError, toastSuccess } from '~/utils/notify'

definePageMeta({ layout: 'portal', middleware: ['role'], roles: [] })
const { t } = useI18n()
useHead({ title: () => t('projectMeetings.title') })
const api = useApi()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const { dateTime, number } = useFormat()
const badge = useProjectMeetingsNew()
const allowed = computed(() => auth.canAny('settings.manage', 'calls.manage'))

interface Meta { current_page: number, last_page: number, total: number, counts: Record<ProjectMeetingStatus, number>, projects: { id: number, name: string }[] }
const STATES: ProjectMeetingStatus[] = ['new', 'contacted', 'met', 'closed']
const CHIP: Record<ProjectMeetingStatus, { tone: 'ok' | 'wait' | 'off', icon: string }> = {
  new: { tone: 'wait', icon: 'bell' }, contacted: { tone: 'off', icon: 'phone' }, met: { tone: 'ok', icon: 'checkCircle' }, closed: { tone: 'off', icon: 'minus' },
}

const q = (k: string) => (typeof route.query[k] === 'string' ? route.query[k] : '')
const setQuery = (v: Record<string, string | number | undefined>) => router.replace({ query: { ...route.query, page: undefined, ...v } })
const status = computed(() => (STATES.includes(q('status') as ProjectMeetingStatus) ? (q('status') as ProjectMeetingStatus) : ''))
const project = computed(() => Number(q('project')) || 0)
const page = computed(() => Number(q('page')) || 1)

const list = useAsyncResource(() => (allowed.value
  ? api.get<{ data: ProjectMeetingRequest[], meta: Meta }>('/admin/project-meetings', { status: status.value || undefined, project: project.value || undefined, page: page.value })
  : Promise.resolve(null)))
const rows = computed(() => list.data.value?.data ?? [])
const meta = computed(() => list.data.value?.meta)
const total = computed(() => (meta.value ? STATES.reduce((n, s) => n + (meta.value!.counts[s] ?? 0), 0) : 0))
// what the team is typing in each note, kept apart from what is saved
const drafts = reactive<Record<number, string>>({})
watch(rows, (now) => { for (const r of now) if (!(r.id in drafts) || drafts[r.id] === undefined) drafts[r.id] = r.note ?? '' }, { immediate: true })
const reload = async () => {
  await list.refresh()
  // the last request of a page moved elsewhere: go back to the first page
  if (!rows.value.length && page.value > 1) await setQuery({})
}
watch(() => [status.value, project.value, page.value], () => void list.refresh())

const busy = ref<string | null>(null)
const move = async (r: ProjectMeetingRequest, next: string) => {
  if (next === r.status || !STATES.includes(next as ProjectMeetingStatus)) return
  busy.value = `s-${r.id}`
  try {
    await api.patch(`/admin/project-meetings/${r.id}`, { status: next })
    toastSuccess(t('projectMeetings.moved', { status: t(`projectMeetings.states.${next}`) }))
  } catch (e) { void toastApiError(e) }
  await Promise.all([reload(), badge.refresh()])
  busy.value = null
}
const saveNote = async (r: ProjectMeetingRequest) => {
  busy.value = `n-${r.id}`
  try {
    const res = await api.patch<{ data: ProjectMeetingRequest }>(`/admin/project-meetings/${r.id}`, { note: (drafts[r.id] ?? '').trim() || null })
    r.note = res.data.note
    drafts[r.id] = res.data.note ?? ''
    toastSuccess(t('projectMeetings.noteSaved'))
  } catch (e) { void toastApiError(e) } finally { busy.value = null }
}
const remove = async (r: ProjectMeetingRequest) => {
  if (!(await confirmDanger(t('projectMeetings.deleteTitle', { name: r.project_name }), t('projectMeetings.deleteText'), t('projectMeetings.delete')))) return
  busy.value = `d-${r.id}`
  try {
    await api.del(`/admin/project-meetings/${r.id}`)
    toastSuccess(t('projectMeetings.deleted'))
  } catch (e) { void toastApiError(e) }
  await Promise.all([reload(), badge.refresh()])
  busy.value = null
}
onMounted(() => void badge.refresh())
</script>

<template>
  <div>
    <PageHeader :title="$t('projectMeetings.title')" :sub="$t('projectMeetings.sub')" />
    <InlineAlert v-if="!allowed" tone="warning" :title="$t('portal.roleGate.title')">{{ $t('portal.roleGate.text') }}</InlineAlert>
    <div v-else class="space-y-5">
      <div class="flex flex-wrap items-center gap-3">
        <div class="flex flex-wrap gap-2" role="group" :aria-label="$t('projectMeetings.status')">
          <button v-for="s in ['', ...STATES]" :key="s" type="button" class="chip" :class="status === s && 'chip-active'" :aria-pressed="status === s" @click="setQuery({ status: s || undefined })">
            {{ $t(`projectMeetings.states.${s || 'all'}`) }}<span v-if="meta" class="ms-1.5 tabular-nums opacity-75">{{ number(s ? meta.counts[s as ProjectMeetingStatus] : total) }}</span>
          </button>
        </div>
        <select v-if="meta && meta.projects.length > 1" class="input !w-auto sm:ms-auto" :value="project || ''" :aria-label="$t('projectMeetings.project')" @change="setQuery({ project: ($event.target as HTMLSelectElement).value || undefined })">
          <option value="">{{ $t('projectMeetings.allProjects') }}</option>
          <option v-for="p in meta.projects" :key="p.id" :value="p.id">{{ p.name }}</option>
        </select>
      </div>

      <div v-if="list.loading.value && !list.data.value" class="space-y-3" aria-busy="true"><span v-for="i in 3" :key="i" class="skeleton block h-40 rounded-2xl" /></div>
      <EmptyState v-else-if="list.error.value && !list.data.value" icon="alert" :title="$t('directory.error.title')"><AppButton @click="list.refresh()">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
      <EmptyState v-else-if="!rows.length && !total" icon="calendar" :title="$t('projectMeetings.empty')" :text="$t('projectMeetings.emptyText')" />
      <EmptyState v-else-if="!rows.length" icon="calendar" :title="$t('projectMeetings.emptyFilter')"><AppButton variant="secondary" @click="setQuery({ status: undefined, project: undefined })">{{ $t('projectMeetings.showAll') }}</AppButton></EmptyState>
      <ul v-else class="space-y-3">
        <li v-for="r in rows" :key="r.id" class="card pm">
          <div class="pm__who">
            <div class="pm__head">
              <PortfolioLogo :name="r.project_name" :logo="r.project?.logo ?? null" class="pm__logo" />
              <div class="min-w-0 flex-1">
                <h2 class="pm__name">{{ r.project_name }}</h2>
                <p class="pm__when">{{ $t('projectMeetings.asked') }} <bdi class="tabular-nums">{{ dateTime(r.requested_at) }}</bdi></p>
              </div>
              <span class="pm__state"><StateChip :tone="CHIP[r.status].tone" :icon="CHIP[r.status].icon">{{ $t(`projectMeetings.states.${r.status}`) }}</StateChip></span>
            </div>
            <div class="pm__contact">
              <a :href="`tel:${r.phone}`" class="pm__link kbd-focus" :aria-label="$t('projectMeetings.call', { phone: r.phone })"><UiIcon name="phone" /><bdi class="ltr tabular-nums">{{ r.phone }}</bdi></a>
              <a :href="`mailto:${r.email}`" class="pm__link kbd-focus" :aria-label="$t('projectMeetings.mail', { email: r.email })"><UiIcon name="mail" /><bdi class="ltr">{{ r.email }}</bdi></a>
            </div>
            <ul v-if="r.times > 1 || r.locale === 'en' || !r.project || !r.project.is_visible" class="pm__facts">
              <li v-if="r.times > 1">{{ $t('projectMeetings.times', r.times) }}</li>
              <li v-if="r.locale === 'en'">{{ $t('projectMeetings.english') }}</li>
              <li v-if="!r.project">{{ $t('projectMeetings.removed') }}</li>
              <li v-else-if="!r.project.is_visible">{{ $t('projectMeetings.hidden') }}</li>
            </ul>
            <p v-if="r.handled_by" class="pm__when">{{ $t('projectMeetings.handled', { name: r.handled_by }) }} <bdi class="tabular-nums">{{ dateTime(r.handled_at) }}</bdi></p>
          </div>
          <div class="pm__work">
            <div>
              <label :for="`pm-status-${r.id}`" class="label">{{ $t('projectMeetings.status') }}</label>
              <select :id="`pm-status-${r.id}`" class="input" :value="r.status" :disabled="busy === `s-${r.id}`" @change="move(r, ($event.target as HTMLSelectElement).value)">
                <option v-for="s in STATES" :key="s" :value="s">{{ $t(`projectMeetings.states.${s}`) }}</option>
              </select>
            </div>
            <div>
              <label :for="`pm-note-${r.id}`" class="label">{{ $t('projectMeetings.note') }}</label>
              <textarea :id="`pm-note-${r.id}`" v-model="drafts[r.id]" class="input" rows="2" maxlength="2000" :placeholder="$t('projectMeetings.notePlaceholder')" />
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2">
              <AppButton size="sm" variant="secondary" :disabled="(drafts[r.id] ?? '').trim() === (r.note ?? '')" :loading="busy === `n-${r.id}`" @click="saveNote(r)">{{ $t('projectMeetings.saveNote') }}</AppButton>
              <AppButton size="sm" variant="ghost" :loading="busy === `d-${r.id}`" @click="remove(r)"><UiIcon name="trash" />{{ $t('projectMeetings.delete') }}</AppButton>
            </div>
          </div>
        </li>
      </ul>
      <Pagination v-if="meta" :page="page" :last-page="meta.last_page" :total="meta.total" @update:page="(p: number) => setQuery({ page: p > 1 ? p : undefined })" />
      <p v-if="auth.canAny('settings.manage')" class="text-sm leading-7 text-muted">{{ $t('projectMeetings.stopHint') }} <NuxtLink :to="{ path: $localePath('/app/admin/content'), query: { tab: 'buttons', page: 'portfolio' } }" class="link">{{ $t('projectMeetings.stopLink') }}</NuxtLink></p>
    </div>
  </div>
</template>

<style scoped>
.pm { display: grid; gap: 18px 32px; padding: 18px 20px; }
.pm__head { display: flex; align-items: center; gap: 14px; }
.pm__logo { --k: 40px; flex: none; width: 76px; height: 52px; border: 1px solid rgb(var(--c-border)); border-radius: 10px; }
.pm__logo :deep(.plogo__name) { padding: 2px 6px; font-size: 11px; line-height: 1.4; }
.pm__name { font: 700 1.0625rem/1.6 var(--fd); color: rgb(var(--c-ink)); }
.pm__when { font-size: 0.8125rem; line-height: 1.6; color: rgb(var(--c-muted)); }
.pm__when bdi { white-space: nowrap; }
.pm__state { flex: none; }
/* on a narrow phone the state stands on a line of its own above the project, so the name and the date keep their room */
@media (max-width: 479px) { .pm__head { flex-wrap: wrap; row-gap: 10px; } .pm__state { order: -1; flex-basis: 100%; } }
.pm__contact { display: flex; flex-wrap: wrap; gap: 6px 22px; margin-top: 14px; }
.pm__link { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; max-width: 100%; font-weight: 600; color: rgb(var(--c-ink)); }
.pm__link :deep(svg) { width: 18px; height: 18px; flex: none; color: var(--accent-text); }
.pm__link bdi { overflow-wrap: anywhere; }
.pm__link:hover bdi { text-decoration: underline; text-underline-offset: 5px; }
.pm__facts { display: flex; flex-wrap: wrap; gap: 6px; margin: 8px 0 10px; }
.pm__facts li { padding: 2px 10px; border-radius: 999px; background: rgb(var(--c-ink) / 0.06); font-size: 0.8125rem; line-height: 1.6; color: rgb(var(--c-text)); }
.pm__work { display: grid; gap: 12px; align-content: start; }
@media (min-width: 960px) {
  .pm { grid-template-columns: minmax(0, 1fr) minmax(280px, 380px); padding: 22px 24px; }
  .pm__work { padding-inline-start: 32px; border-inline-start: 1px solid rgb(var(--c-border)); }
}
</style>
