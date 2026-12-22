<script setup lang="ts">
/** CALL — bringing organisations in: choose a file, see what it holds, then add it. Nothing is written before the second step. */
import { toastApiError, toastSuccess } from '~/utils/notify'
import { parseApiError } from '~/utils/apiError'

interface Preview { kind: 'leads' | 'answers', total: number, new: number, existing: number, skipped: number, answers: number, sample: Record<string, string | null>[] }
const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ (e: 'close' | 'done'): void }>()
const { t } = useI18n()
const { number } = useFormat()
const api = useApi()
const { download } = useReportDownload()
const file = ref<File | null>(null)
const preview = ref<Preview | null>(null)
const update = ref(false)
const busy = ref(false)
const error = ref('')
watch(() => props.open, () => { file.value = null; preview.value = null; update.value = false; error.value = '' })

const send = (save: boolean) => {
  const body = new FormData()
  body.append('file', file.value!)
  if (save) body.append('save', '1')
  if (save && update.value) body.append('update', '1')
  return api.post<{ data: Preview }>('/admin/calls/import', body)
}
const choose = async (e: Event) => {
  const el = e.target as HTMLInputElement
  file.value = el.files?.[0] ?? null
  el.value = ''
  preview.value = null
  error.value = ''
  if (!file.value) return
  busy.value = true
  try { preview.value = (await send(false)).data } catch (err) { const p = parseApiError(err); error.value = p.errors.file ?? p.message } finally { busy.value = false }
}
const useless = computed(() => !!preview.value && (preview.value.kind === 'leads' ? !preview.value.new && !update.value : false))
const save = async () => {
  busy.value = true
  try {
    const r = (await send(true)).data
    toastSuccess(r.kind === 'leads' ? t('calls.import.doneLeads', { n: number(r.new) }) : t('calls.import.doneAnswers', { n: number(r.answers) }))
    emit('done')
  } catch (e) { void toastApiError(e) } finally { busy.value = false }
}
const FACTS: Record<Preview['kind'], (keyof Preview)[]> = { leads: ['new', 'existing', 'skipped'], answers: ['total', 'answers', 'new', 'skipped'] }
// a backup says how many opportunities the team had added by hand only when it holds some
const facts = computed(() => (preview.value ? FACTS[preview.value.kind].filter((k) => preview.value!.kind === 'leads' || k !== 'new' || preview.value!.new > 0) : []))
</script>

<template>
  <Modal :open="open" :title="$t('calls.import.title')" size="lg" @close="$emit('close')">
    <p class="text-[0.9375rem] leading-7 text-t2">{{ $t('calls.import.intro') }}</p>
    <ul class="mt-3 space-y-1.5 text-sm leading-6 text-ink"><li v-for="k in ['sheet', 'page', 'backup']" :key="k" class="flex gap-2"><UiIcon name="file" class="mt-0.5 text-accent-text" />{{ $t(`calls.import.kinds.${k}`) }}</li></ul>
    <div class="mt-5 flex flex-wrap items-center gap-3">
      <label class="btn-file focus-within:ring-2 focus-within:ring-accent-text focus-within:ring-offset-2"><UiIcon name="upload" />{{ $t(file ? 'calls.import.another' : 'calls.import.choose') }}<input type="file" class="sr-only" accept=".xlsx,.csv,.html,.htm,.json" :disabled="busy" @change="choose"></label>
      <button type="button" class="link min-h-11 text-sm kbd-focus" @click="download('/admin/calls/template.xlsx')">{{ $t('calls.import.template') }}</button>
      <span v-if="file" class="break-all text-sm text-muted" dir="auto">{{ file.name }}</span>
    </div>
    <p v-if="error" class="error-text !text-sm" role="alert">{{ error }}</p>
    <span v-if="busy && !preview" class="skeleton mt-5 block h-32 rounded-2xl" aria-busy="true" />
    <div v-if="preview" class="mt-5 border-t border-border pt-5" role="status">
      <dl class="flex flex-wrap gap-x-10 gap-y-3"><div v-for="k in facts" :key="k" class="flex flex-col-reverse"><dt class="text-sm text-muted">{{ $t(`calls.import.facts.${preview.kind}.${k}`) }}</dt><dd class="num text-2xl font-semibold text-ink">{{ number(preview[k] as number) }}</dd></div></dl>
      <div class="mt-4 overflow-x-auto rounded-xl border border-border"><table class="table-base"><thead><tr><th>{{ $t('calls.fields.organisation') }}</th><th>{{ $t('calls.fields.city') }}</th><th>{{ $t('calls.fields.sector') }}</th><th>{{ $t('calls.fields.contact') }}</th></tr></thead><tbody><tr v-for="(r, i) in preview.sample" :key="i"><td class="min-w-[180px]">{{ r.name }}</td><td>{{ r.city }}</td><td>{{ r.sector }}</td><td>{{ r.contact_name }}</td></tr></tbody></table></div>
      <p v-if="preview.total > preview.sample.length" class="help">{{ $t('calls.import.sample', { n: preview.sample.length, total: number(preview.total) }) }}</p>
      <label v-if="preview.kind === 'leads' && preview.existing" class="mt-4 flex cursor-pointer items-start gap-3 text-sm leading-6 text-ink"><input v-model="update" type="checkbox" class="mt-1 h-4 w-4 shrink-0 accent-navy"><span>{{ $t('calls.import.update') }}<span class="block text-xs text-muted">{{ $t('calls.import.updateHelp') }}</span></span></label>
      <p v-if="useless" class="mt-3 text-sm text-t2">{{ $t('calls.import.nothing') }}</p>
    </div>
    <template #footer><AppButton variant="secondary" @click="$emit('close')">{{ $t('common.cancel') }}</AppButton><AppButton :disabled="!preview || useless" :loading="busy && !!preview" @click="save">{{ $t('calls.import.save') }}</AppButton></template>
  </Modal>
</template>
