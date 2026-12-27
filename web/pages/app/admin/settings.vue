<script setup lang="ts">
/**
 * ADM-03 settings. «الإعدادات العامة» is AdminSettingsPanel (every stored setting under a plain name, by section);
 * the other tabs are the choice lists (taxonomies), notification texts, extra form questions and the launch checklist.
 */
import { z } from 'zod'
import type { TaxonomyTerm } from '~/types/api'
import { TAXONOMY_GROUPS, type TaxonomyGroup } from '~/types/enums'
import { optionalText, requiredString, RULES, termKeyField } from '~/utils/validation'
import { confirmDialog, toastApiError, toastError, toastSuccess } from '~/utils/notify'
definePageMeta({ layout: 'portal', middleware: ['role'], roles: [] })
const { t, te } = useI18n()
useHead({ title: t('admin.settings.metaTitle') })
const api = useApi()
const tax = useTaxonomyStore()
await tax.load().catch(() => {})
// a link from elsewhere may open one of the tabs (`?tab=taxonomies`, utils/adminContent.ts)
const asked = useRoute().query.tab
const tabs = [{ key: 'keys', label: t('admin.settings.tabs.keys') }, { key: 'taxonomies', label: t('admin.settings.tabs.taxonomies') }, { key: 'templates', label: t('admin.settings.tabs.templates') }, { key: 'forms', label: t('platform.builder.tab') }, { key: 'system', label: t('admin.settings.tabs.system') }]
const tab = ref(tabs.find((x) => x.key === asked)?.key ?? 'keys')
/** A choice list by the name people know it by; one added later falls back to its code. */
const taxLabel = (g: string) => (te(`admin.settings.taxGroups.${g}`) ? t(`admin.settings.taxGroups.${g}`) : g)

// ---------------------------------------------------------------- taxonomies (TaxonomyTermRequest)
const group = ref<TaxonomyGroup>('sectors')
const termForm = useZodForm(
  z.object({ term_key: termKeyField, label_ar: requiredString('admin.settings.labelAr', 1, RULES.titleMax), label_en: optionalText(RULES.titleMax) }),
  { term_key: '', label_ar: '', label_en: '' },
  { aliases: { key: 'term_key' } },
)
watch(group, () => termForm.reset())
const addTerm = () => termForm.submit(async (v) => {
  await api.post(`/admin/taxonomies/${group.value}`, { key: v.term_key.trim(), label_ar: v.label_ar.trim(), label_en: v.label_en?.trim() || null })
  termForm.reset()
  toastSuccess(t('notify.created', { item: t('notify.entities.taxonomy') }))
  await tax.load(true)
})
const termName = (x: TaxonomyTerm) => x.label_ar || x.key
/** Deactivating hides the term from every list (DELETE /admin/taxonomies/… is the same soft deactivation server-side). */
const toggleTerm = async (x: TaxonomyTerm, ev: Event) => {
  const box = ev.target as HTMLInputElement
  const deactivate = x.is_active
  if (deactivate && !(await confirmDialog(t('notify.deactivateTitle'), t('notify.deactivateText', { name: termName(x) }), t('notify.deactivateConfirm'), 'danger'))) {
    box.checked = x.is_active
    return
  }
  try {
    await api.patch(`/admin/taxonomies/${group.value}/${x.id}`, { is_active: !deactivate })
    await tax.load(true)
    toastSuccess(t(deactivate ? 'admin.settings.termDeactivated' : 'admin.settings.termActivated', { name: termName(x) }))
  } catch (e) {
    box.checked = x.is_active
    toastApiError(e)
  }
}
const labelArField = requiredString('admin.settings.labelAr', 1, RULES.titleMax)
const renameTerm = async (x: TaxonomyTerm, ev: Event) => {
  const input = ev.target as HTMLInputElement
  const labelAr = input.value.trim()
  if (labelAr === x.label_ar) return
  const check = labelArField.safeParse(labelAr)
  if (!check.success) {
    toastError(check.error.issues[0]?.message ?? '')
    input.value = x.label_ar
    return
  }
  try {
    await api.patch(`/admin/taxonomies/${group.value}/${x.id}`, { label_ar: labelAr })
    await tax.load(true)
    toastSuccess(t('notify.updated', { item: `${t('notify.entities.taxonomy')} «${labelAr}»` }))
  } catch (e) {
    input.value = x.label_ar
    toastApiError(e)
  }
}
</script>
<template>
  <div>
    <PageHeader :title="$t('admin.settings.title')" :sub="$t('admin.settings.sub')" />
    <Tabs v-model="tab" :tabs="tabs" variant="pills" class="w-fit" />
    <AdminSettingsPanel v-show="tab === 'keys'" class="mt-5" />
    <div v-show="tab === 'taxonomies'" class="mt-5 grid lg:grid-cols-[260px_1fr] gap-5 items-start">
      <nav class="card p-2 space-y-0.5" :aria-label="$t('admin.settings.taxNav')"><button v-for="g in TAXONOMY_GROUPS" :key="g" type="button" class="flex w-full min-h-10 items-center justify-between gap-3 text-start rounded-full px-3.5 py-2 text-sm transition kbd-focus" :class="group === g ? 'bg-teal-100 text-ink font-semibold' : 'text-text hover:bg-ink/5 hover:text-ink'" :aria-current="group === g ? 'true' : undefined" :data-group="g" @click="group = g"><span>{{ taxLabel(g) }}</span><span class="num text-xs text-muted">{{ (tax.groups[g] ?? []).length }}</span></button></nav>
      <div class="space-y-4">
        <SectionCard :title="`${$t('admin.settings.addTerm')}: ${taxLabel(group)}`">
          <form class="grid sm:grid-cols-4 gap-2 items-start" novalidate @submit.prevent="addTerm">
            <FormField v-model="termForm.values.label_ar" name="label_ar" :label="$t('admin.settings.labelAr')" :error="termForm.errors.value.label_ar" required />
            <FormField v-model="termForm.values.label_en" name="label_en" :label="$t('admin.settings.labelEn')" :error="termForm.errors.value.label_en" ltr />
            <FormField v-model="termForm.values.term_key" name="term_key" :label="$t('admin.settings.termKey')" :tip="$t('admin.settings.termKeyHelp')" :error="termForm.errors.value.term_key" required ltr autocomplete="off" />
            <AppButton type="submit" class="sm:mt-[1.625rem]" :loading="termForm.submitting.value">{{ $t('common.add') }}</AppButton>
            <FormAlert :message="termForm.formError.value" class="sm:col-span-4" />
          </form>
        </SectionCard>
        <div class="card overflow-x-auto"><table class="table-base"><thead><tr><th>{{ $t('admin.settings.sort') }}</th><th>{{ $t('admin.settings.labelAr') }}</th><th>{{ $t('admin.settings.labelEn') }}</th><th>{{ $t('admin.settings.termKey') }}</th><th>{{ $t('admin.settings.active') }}</th></tr></thead>
          <tbody><tr v-for="x in tax.groups[group] ?? []" :key="x.id" :class="!x.is_active && 'opacity-50'"><td class="num">{{ x.sort }}</td><td><input :value="x.label_ar" class="input text-sm" :aria-label="$t('admin.settings.labelAr')" @change="renameTerm(x, $event)" /></td><td class="text-muted ltr text-start">{{ x.label_en }}</td><td class="num text-xs ltr text-start text-muted">{{ x.key }}</td><td><input type="checkbox" :checked="x.is_active" class="h-4 w-4 rounded accent-accent" :aria-label="`${$t('admin.settings.active')}: ${termName(x)}`" @change="toggleTerm(x, $event)" /></td></tr></tbody></table></div>
      </div>
    </div>
    <!-- NTF-01 notification texts and the launch checklist load only when their tab opens -->
    <LazyAdminNotificationTemplates v-if="tab === 'templates'" class="mt-5" />
    <!-- FRM-01 — additional questions builder (versioned form schemas) -->
    <LazyAdminFormBuilder v-if="tab === 'forms'" class="mt-5" />
    <LazyAdminSystemStatus v-if="tab === 'system'" class="mt-5" />
  </div>
</template>
