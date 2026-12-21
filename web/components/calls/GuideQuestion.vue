<script setup lang="ts">
/** CALL — editing one question of the guide: its words, how it is answered, what each option is worth, and when it is asked. */
import type { CallGuide, CallOption, CallQuestion, CallQuestionType } from '~/utils/calls'

const props = defineProps<{ question: CallQuestion | null, guide: CallGuide, system: Record<string, string[]>, isNew: boolean }>()
const emit = defineEmits<{ (e: 'close' | 'remove'): void, (e: 'save', q: CallQuestion): void }>()
const q = ref<CallQuestion | null>(null)
watch(() => props.question, (v) => { q.value = v ? JSON.parse(JSON.stringify(v)) as CallQuestion : null }, { immediate: true })

const TYPES: CallQuestionType[] = ['one', 'many', 'select', 'text', 'area', 'number', 'date']
const locked = computed(() => !!q.value && !props.isNew && q.value.id in props.system)
const kept = (o: CallOption) => locked.value && props.system[q.value!.id]!.includes(o.id)
const choice = computed(() => !!q.value && ['one', 'many', 'select'].includes(q.value.type))
const scorings = computed(() => (!choice.value ? ['answered'] : q.value?.type === 'many' ? ['options', 'best', 'required', 'answered'] : ['options', 'answered']))
watch(() => q.value?.type, () => { if (q.value?.scoring && !scorings.value.includes(q.value.scoring)) q.value.scoring = 'answered' })
const byPoints = computed(() => q.value?.scoring === 'options' || q.value?.scoring === 'best')
const uid = () => `o_${Date.now().toString(36)}${Math.floor(Math.random() * 1296).toString(36)}`
const addOption = () => q.value?.options.push({ id: uid(), label: '', points: byPoints.value ? 0 : null, stop: false, solo: false, required: false })
const others = computed(() => props.guide.sections.flatMap((s) => s.questions).filter((x) => x.options.length && x.id !== q.value?.id))
const watched = computed(() => others.value.find((x) => x.id === q.value?.show?.question))
const watchQuestion = (id: string) => { if (q.value) q.value.show = id ? { question: id, options: [], when_empty: false } : null }
const ready = computed(() => !!q.value?.text.trim() && (!choice.value || (q.value.options.length > 0 && q.value.options.every((o) => o.label.trim()))) && (!q.value.show || q.value.show.options.length > 0))
const save = () => {
  if (!q.value || !ready.value) return
  const v = JSON.parse(JSON.stringify(q.value)) as CallQuestion
  if (!choice.value) v.options = []
  else v.options = v.options.map((o) => ({ ...o, points: byPoints.value ? o.points ?? 0 : o.points }))
  emit('save', v)
}
</script>

<template>
  <Modal :open="!!question" :title="$t(isNew ? 'calls.guide.newQuestion' : 'calls.guide.editQuestion')" drawer @close="$emit('close')">
    <form v-if="q" id="guide-question" class="space-y-5" @submit.prevent="save">
      <InlineAlert v-if="locked">{{ $t('calls.guide.locked') }}</InlineAlert>
      <FormField v-model="q.text" name="text" type="textarea" :rows="2" :maxlength="400" required :label="$t('calls.guide.text')" />
      <div><label class="label" for="gq-note">{{ $t('calls.guide.note') }}</label><input id="gq-note" v-model="q.note" class="input" maxlength="300" dir="auto" autocomplete="off" aria-describedby="gq-note-h"><p id="gq-note-h" class="help">{{ $t('calls.guide.noteHelp') }}</p></div>
      <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="label" for="gq-type">{{ $t('calls.guide.type') }}</label><select id="gq-type" v-model="q.type" class="input" :disabled="locked"><option v-for="k in TYPES" :key="k" :value="k">{{ $t(`calls.guide.types.${k}`) }}</option></select></div>
        <div><label class="label" for="gq-scoring">{{ $t('calls.guide.scoring') }}</label><select id="gq-scoring" :value="q.scoring ?? ''" class="input" @change="q.scoring = (($event.target as HTMLSelectElement).value || null) as CallQuestion['scoring']"><option value="">{{ $t('calls.guide.scorings.none') }}</option><option v-for="k in scorings" :key="k" :value="k">{{ $t(`calls.guide.scorings.${k}`) }}</option></select></div>
      </div>
      <div class="space-y-1">
        <label v-for="k in (['required', 'judge', 'active'] as const)" :key="k" class="flex min-h-10 cursor-pointer items-center gap-3 text-sm text-ink"><input v-model="q[k]" type="checkbox" class="h-4 w-4 accent-navy">{{ $t(`calls.guide.flags.${k}`) }}</label>
      </div>

      <fieldset v-if="choice" class="rounded-2xl border border-border p-4">
        <legend class="px-1 text-sm font-semibold text-ink">{{ $t('calls.guide.options') }}</legend>
        <ul class="space-y-3">
          <li v-for="(o, i) in q.options" :key="o.id" class="border-b border-border pb-3 last:border-0">
            <div class="flex items-center gap-2"><input v-model="o.label" class="input" maxlength="160" dir="auto" :aria-label="$t('calls.guide.option', { n: i + 1 })"><button type="button" class="icon-btn shrink-0 kbd-focus" :disabled="kept(o)" :aria-label="$t('calls.guide.removeOption', { n: i + 1 })" @click="q.options.splice(i, 1)"><UiIcon name="trash" /></button></div>
            <div class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-1 text-sm text-ink">
              <label v-if="byPoints" class="inline-flex items-center gap-2">{{ $t('calls.guide.points') }}<select v-model="o.points" class="input !min-h-9 !w-auto !py-1"><option v-for="p in [0, 1, 2]" :key="p" :value="p">{{ p }}</option></select></label>
              <label class="inline-flex min-h-9 cursor-pointer items-center gap-2"><input v-model="o.stop" type="checkbox" class="h-4 w-4 accent-navy">{{ $t('calls.guide.stop') }}</label>
              <template v-if="q.type === 'many'"><label class="inline-flex min-h-9 cursor-pointer items-center gap-2"><input v-model="o.solo" type="checkbox" class="h-4 w-4 accent-navy">{{ $t('calls.guide.solo') }}</label><label class="inline-flex min-h-9 cursor-pointer items-center gap-2"><input v-model="o.required" type="checkbox" class="h-4 w-4 accent-navy">{{ $t('calls.guide.requiredOption') }}</label></template>
            </div>
          </li>
        </ul>
        <AppButton class="mt-3" size="sm" variant="secondary" @click="addOption"><UiIcon name="plus" />{{ $t('calls.guide.addOption') }}</AppButton>
      </fieldset>

      <fieldset class="rounded-2xl border border-border p-4">
        <legend class="px-1 text-sm font-semibold text-ink">{{ $t('calls.guide.condition') }}</legend>
        <select class="input" :value="q.show?.question ?? ''" :aria-label="$t('calls.guide.condition')" @change="watchQuestion(($event.target as HTMLSelectElement).value)"><option value="">{{ $t('calls.guide.always') }}</option><option v-for="x in others" :key="x.id" :value="x.id">{{ $t('calls.guide.whenAnswer', { q: x.text }) }}</option></select>
        <div v-if="q.show && watched" class="mt-3 space-y-1">
          <label v-for="o in watched.options" :key="o.id" class="flex min-h-10 cursor-pointer items-center gap-3 text-sm text-ink"><input v-model="q.show.options" type="checkbox" :value="o.id" class="h-4 w-4 accent-navy">{{ o.label }}</label>
          <label class="flex min-h-10 cursor-pointer items-center gap-3 border-t border-border pt-2 text-sm text-t2"><input v-model="q.show.when_empty" type="checkbox" class="h-4 w-4 accent-navy">{{ $t('calls.guide.whenEmpty') }}</label>
        </div>
      </fieldset>
    </form>
    <template #footer>
      <AppButton v-if="!isNew && !locked" class="me-auto" variant="ghost" @click="$emit('remove')"><UiIcon name="trash" />{{ $t('calls.guide.removeQuestion') }}</AppButton>
      <AppButton variant="secondary" @click="$emit('close')">{{ $t('common.cancel') }}</AppButton><AppButton type="submit" form="guide-question" :disabled="!ready">{{ $t('calls.guide.keep') }}</AppButton>
    </template>
  </Modal>
</template>
