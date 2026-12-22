<script setup lang="ts">
/**
 * One setting as the person filling it in reads it: a name, a line on what it does, and the control that fits its
 * value. A switch, a list or a staff choice saves the moment it changes; a typed value shows «حفظ» once it differs
 * from what is stored (Enter saves too). The technical key never shows, except under the technical-team fields.
 */
import type { SettingItem } from '~/types/api'
import type { SettingSaveResult, SettingSpec } from '~/utils/settingsCatalog'
import { confirmDialog } from '~/utils/notify'

type Parsed = { ok: true, value: unknown } | { ok: false, message: string }

const props = defineProps<{
  setting: SettingItem
  spec: SettingSpec
  staff: { id: number, name: string }[]
  roles: string[]
  save: (key: string, value: unknown, name: string, how?: 'saved' | 'on' | 'off') => Promise<SettingSaveResult>
}>()
const emit = defineEmits<{ (e: 'dirty', key: string, dirty: boolean): void }>()
const { t, te } = useI18n()

const uid = useId()
const nameId = `set-n-${uid}`
const helpId = `set-h-${uid}`
const errId = `set-e-${uid}`
const base = computed(() => settingTextKey(props.setting.key))
const name = computed(() => (te(`${base.value}.name`) ? t(`${base.value}.name`) : props.setting.description || props.setting.key))
const help = computed(() => (te(`${base.value}.help`) ? t(`${base.value}.help`) : ''))
const kind = computed(() => props.spec.kind)
const typed = computed(() => ['number', 'text', 'email', 'url', 'phone', 'days', 'json'].includes(kind.value))
const optional = computed(() => ['text', 'email', 'url', 'phone'].includes(kind.value) && !props.spec.required)
const unit = computed(() => (props.spec.unit ? t(`admin.settings.unit.${props.spec.unit}`) : ''))
const ltr = computed(() => props.spec.ltr || ['email', 'url', 'phone', 'number', 'days', 'json'].includes(kind.value))
const placeholder = computed(() => ({ url: 'https://', phone: '+966500000000', email: 'name@example.com', days: t('admin.settings.daysPlaceholder') } as Record<string, string>)[kind.value])
/** A field that can hold a large figure shows it grouped: 1,000,000. */
const grouped = computed(() => kind.value === 'number' && (props.spec.max ?? 0) >= 10000)
const figure = (n: number) => (grouped.value ? n.toLocaleString('en-US') : String(n))

const text = ref('')
const picked = ref<string[]>([])
const busy = ref(false)
const error = ref('')

/** The stored value the way its field shows it. */
const shown = (v: unknown): string => {
  if (kind.value === 'number') return typeof v === 'number' ? figure(v) : v == null ? '' : String(v)
  if (kind.value === 'days') return Array.isArray(v) ? v.join(', ') : ''
  if (kind.value === 'json') return v == null || (Array.isArray(v) && !v.length) ? '{}' : JSON.stringify(v, null, 2)
  return v == null ? '' : String(v)
}
const list = (v: unknown): string[] => (Array.isArray(v) ? v.map(String) : [])
const reset = () => { text.value = shown(props.setting.value); picked.value = list(props.setting.value); error.value = '' }
// by content, not identity: every save brings a fresh list, and an untouched draft must survive it
watch(() => JSON.stringify(props.setting.value ?? null), reset, { immediate: true })

/** What a typed value comes down to, so "1,000,000" and "1000000" count as the same. */
const canon = (s: string): string => {
  const v = toLatinDigits(s).trim()
  if (kind.value === 'number') return v.replace(/[,\s]/g, '')
  if (kind.value === 'days') return v.split(/[,،\s]+/).filter(Boolean).join(',')
  return v
}
const dirty = computed(() => {
  if (kind.value === 'files' || kind.value === 'roles') return [...picked.value].sort().join('|') !== list(props.setting.value).sort().join('|')
  return typed.value && canon(text.value) !== canon(shown(props.setting.value))
})
watch(dirty, (d) => emit('dirty', props.setting.key, d), { immediate: true })
onBeforeUnmount(() => emit('dirty', props.setting.key, false))

const fail = (key: string, params: Record<string, unknown> = {}): Parsed => ({ ok: false, message: t(`admin.settings.error.${key}`, params) })
const parse = (): Parsed => {
  const s = props.spec
  const raw = canon(text.value)
  switch (s.kind) {
    case 'number': {
      if (raw === '') return fail('required')
      if (!/^\d{1,15}$/.test(raw)) return fail('number')
      const n = Number(raw)
      if (s.min != null && s.max != null && (n < s.min || n > s.max)) return fail('range', { min: figure(s.min), max: figure(s.max) })
      if (s.min != null && n < s.min) return fail('min', { min: figure(s.min) })
      return { ok: true, value: n }
    }
    case 'days': {
      const parts = raw.split(',').filter(Boolean)
      if (!parts.length || parts.some((p) => !/^\d{1,4}$/.test(p))) return fail('days')
      const nums = [...new Set(parts.map(Number))]
      if (s.maxItems && nums.length > s.maxItems) return fail('daysMax', { max: s.maxItems })
      if (s.each && nums.some((n) => n < s.each!.min || n > s.each!.max)) return fail('daysRange', { min: s.each.min, max: s.each.max })
      return { ok: true, value: nums }
    }
    case 'email':
      if (!raw) return s.required ? fail('required') : { ok: true, value: null }
      return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(raw) && raw.length <= 190 ? { ok: true, value: raw } : fail('email')
    case 'url':
      if (!raw) return { ok: true, value: null }
      return /^https:\/\/[^\s/]+\.[^\s]+$/i.test(raw) && raw.length <= 255 ? { ok: true, value: raw } : fail('url')
    case 'phone':
      if (!raw) return s.required ? fail('required') : { ok: true, value: null }
      return /^\+?[0-9][0-9 ]{6,18}$/.test(raw) ? { ok: true, value: raw } : fail('phone')
    case 'json':
      try {
        const v: unknown = JSON.parse(raw || '{}')
        return v !== null && typeof v === 'object' ? { ok: true, value: v } : fail('json')
      } catch { return fail('json') }
    case 'files':
    case 'roles':
      return picked.value.length ? { ok: true, value: [...picked.value] } : fail('pickOne')
    default:
      if (!raw) return s.required ? fail('required') : { ok: true, value: null }
      if (s.maxLength && raw.length > s.maxLength) return fail('tooLong', { max: s.maxLength })
      return !s.pattern || s.pattern.test(raw) ? { ok: true, value: raw } : fail('format')
  }
}

const send = async (value: unknown, how: 'saved' | 'on' | 'off' = 'saved'): Promise<boolean> => {
  busy.value = true
  const r = await props.save(props.setting.key, value, name.value, how)
  busy.value = false
  error.value = r.ok ? '' : r.message ?? ''
  return r.ok
}
const commit = async () => {
  if (busy.value || !dirty.value) return
  const p = parse()
  if (!p.ok) { error.value = p.message; return }
  await send(p.value)
}
const onType = () => { if (error.value) error.value = '' }
/** A figure settles into its grouped form once the field is left. */
const settle = () => {
  if (kind.value !== 'number' || !grouped.value) return
  const raw = canon(text.value)
  if (/^\d{1,15}$/.test(raw)) text.value = figure(Number(raw))
}

// ---------------------------------------------------------------- a switch
const on = computed(() => props.setting.value === true || props.setting.value === 1 || props.setting.value === '1')
const flip = async () => {
  if (busy.value) return
  const next = !on.value
  if (props.spec.confirm && !(await confirmDialog(t(next ? 'admin.settings.confirm.onTitle' : 'admin.settings.confirm.offTitle', { name: name.value }), t('admin.settings.confirm.text'), t(next ? 'admin.settings.confirm.yesOn' : 'admin.settings.confirm.yesOff'), next ? 'primary' : 'warning'))) return
  await send(next, next ? 'on' : 'off')
}

// ---------------------------------------------------------------- one of a few
const optionLabel = (o: string) => (te(`${base.value}.options.${o}`) ? t(`${base.value}.options.${o}`) : o)
const current = computed(() => (props.setting.value == null ? '' : String(props.setting.value)))
const choices = computed(() => { const o = [...(props.spec.options ?? [])]; return !current.value || o.includes(current.value) ? o : [current.value, ...o] })
const choose = async (ev: Event) => {
  const el = ev.target as HTMLSelectElement
  const next = el.value
  if (props.spec.confirm && !(await confirmDialog(t('admin.settings.confirm.changeTitle', { name: name.value }), t('admin.settings.confirm.changeText', { value: optionLabel(next) }), t('admin.settings.confirm.yesChange'), 'warning'))) { el.value = current.value; return }
  if (!(await send(next))) el.value = current.value
}

// ---------------------------------------------------------------- a member of staff
const staffId = computed(() => { const n = Number(props.setting.value); return Number.isInteger(n) && n > 0 ? n : 0 })
const staffGone = computed(() => staffId.value > 0 && !props.staff.some((u) => u.id === staffId.value))
const assign = async (ev: Event) => {
  const el = ev.target as HTMLSelectElement
  if (!(await send(el.value ? Number(el.value) : null))) el.value = staffId.value ? String(staffId.value) : ''
}

// ---------------------------------------------------------------- several of a list
const fileOptions = computed(() => {
  const known = SETTING_FILE_TYPES.map((f) => ({ value: f.mime, label: t(`admin.settings.fileTypes.${f.id}`) }))
  const extra = list(props.setting.value).filter((m) => !SETTING_FILE_TYPES.some((f) => f.mime === m)).map((m) => ({ value: m, label: t('admin.settings.otherFileType', { type: m }) }))
  return [...known, ...extra]
})
const roleOptions = computed(() => {
  const all = [...new Set([...props.roles, ...list(props.setting.value)])]
  return all.map((r) => ({ value: r, label: te(`enums.role.${r}`) ? t(`enums.role.${r}`) : r }))
})
const boxes = computed(() => (kind.value === 'files' ? fileOptions.value : roleOptions.value))
const described = computed(() => [help.value ? helpId : '', error.value ? errId : ''].filter(Boolean).join(' ') || undefined)
</script>

<template>
  <div class="sr" :class="[`sr--${kind}`, dirty && 'sr--dirty']" :data-key="setting.key">
    <div class="sr__text">
      <p :id="nameId" class="sr__name">{{ name }}<span v-if="optional" class="sr__opt"> ({{ $t('admin.settings.optional') }})</span></p>
      <p v-if="help" :id="helpId" class="sr__help">{{ help }}</p>
      <p v-if="kind === 'json'" class="sr__key">{{ $t('admin.settings.technicalKey') }}: <span class="num" dir="ltr">{{ setting.key }}</span></p>
    </div>

    <div class="sr__ctl">
      <button v-if="kind === 'toggle'" type="button" role="switch" class="sw kbd-focus" :aria-checked="on" :aria-labelledby="nameId" :aria-describedby="described" :disabled="busy" @click="flip">
        <span class="sw__track" aria-hidden="true"><span class="sw__knob" /></span>
        <span class="sw__state">{{ on ? $t('admin.settings.on') : $t('admin.settings.off') }}</span>
      </button>

      <select v-else-if="kind === 'choice'" class="input" :value="current" :disabled="busy" :aria-labelledby="nameId" :aria-describedby="described" :aria-invalid="!!error || undefined" @change="choose">
        <option v-for="o in choices" :key="o" :value="o">{{ optionLabel(o) }}</option>
      </select>

      <select v-else-if="kind === 'staff'" class="input" :value="staffId ? String(staffId) : ''" :disabled="busy" :aria-labelledby="nameId" :aria-describedby="described" :aria-invalid="!!error || undefined" @change="assign">
        <option value="">{{ $t('admin.settings.staffNone') }}</option>
        <option v-if="staffGone" :value="String(staffId)">{{ $t('admin.settings.staffGone') }}</option>
        <option v-for="u in staff" :key="u.id" :value="String(u.id)">{{ u.name }}</option>
      </select>

      <ul v-else-if="kind === 'files' || kind === 'roles'" class="sr__boxes" role="group" :aria-labelledby="nameId" :aria-describedby="described">
        <li v-for="o in boxes" :key="o.value"><label class="sr__box"><input v-model="picked" type="checkbox" class="h-5 w-5 shrink-0 accent-navy" :value="o.value" :disabled="busy" @change="onType"><span>{{ o.label }}</span></label></li>
      </ul>

      <textarea v-else-if="kind === 'json'" v-model="text" class="input sr__code" dir="ltr" rows="6" spellcheck="false" :readonly="busy" :class="error && 'input-error'" :aria-labelledby="nameId" :aria-describedby="described" :aria-invalid="!!error || undefined" @input="onType" />

      <div v-else class="sr__field" :class="(kind === 'number' || kind === 'days') && 'sr__field--short'">
        <input v-model="text" type="text" class="input" :class="[error && 'input-error', ltr && 'sr__ltr']" :dir="ltr ? 'ltr' : undefined" :inputmode="kind === 'number' ? 'numeric' : kind === 'email' ? 'email' : kind === 'url' ? 'url' : kind === 'phone' ? 'tel' : undefined" :placeholder="placeholder" :maxlength="spec.maxLength" autocomplete="off" :readonly="busy" :aria-labelledby="nameId" :aria-describedby="described" :aria-invalid="!!error || undefined" @input="onType" @blur="settle" @keydown.enter.prevent="commit" @keydown.esc="reset">
        <span v-if="unit" class="sr__unit">{{ unit }}</span>
      </div>

      <p v-if="error" :id="errId" class="error-text" role="alert">{{ error }}</p>
      <div v-if="dirty" class="sr__acts">
        <AppButton size="sm" :loading="busy" @click="commit">{{ $t('common.save') }}</AppButton>
        <AppButton size="sm" variant="ghost" :disabled="busy" @click="reset">{{ $t('admin.settings.undo') }}</AppButton>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* each row draws the line above it and sits 1 px up: the list clips the line of whichever row comes first */
.sr { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 19rem); gap: 10px 36px; align-items: start; margin-top: -1px; padding-block: 18px; border-top: 1px solid rgb(var(--c-border)); }
.sr--toggle { grid-template-columns: minmax(0, 1fr) auto; align-items: center; }
.sr--json { grid-template-columns: minmax(0, 1fr); }
.sr__name { font-size: 0.9375rem; line-height: 1.6; font-weight: 600; color: rgb(var(--c-ink)); }
.sr__opt { font-weight: 400; color: rgb(var(--c-muted)); }
.sr__help { margin-top: 2px; max-width: 34rem; font-size: 0.84375rem; line-height: 1.7; color: rgb(var(--c-muted)); }
.sr__key { margin-top: 6px; font-size: 0.78125rem; color: rgb(var(--c-muted)); }
.sr__ctl { min-width: 0; }
.sr__field { display: flex; align-items: center; gap: 10px; }
.sr__field--short .input { width: 9.5rem; flex: none; }
.sr__ltr { text-align: left; }
.sr__unit { font-size: 0.875rem; color: rgb(var(--c-text)); white-space: nowrap; }
.sr__code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.8125rem; line-height: 1.6; text-align: left; }
.sr__boxes { display: grid; gap: 2px; }
.sr__box { display: flex; align-items: center; gap: 10px; min-height: 36px; font-size: 0.875rem; color: rgb(var(--c-ink)); cursor: pointer; }
.sr__acts { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }

/* the switch: the state is written beside it, never colour alone */
.sw { display: inline-flex; align-items: center; gap: 10px; min-height: 44px; border-radius: 999px; cursor: pointer; }
.sw:disabled { opacity: 0.6; cursor: progress; }
.sw__track { position: relative; flex: none; width: 46px; height: 26px; border-radius: 999px; background: rgb(var(--c-input-border)); transition: background-color 150ms ease-out; }
.sw__knob { position: absolute; top: 3px; inset-inline-start: 3px; width: 20px; height: 20px; border-radius: 50%; background: rgb(var(--c-surface)); box-shadow: 0 1px 2px rgb(var(--c-overlay) / 0.3); transition: transform 150ms ease-out; }
.sw[aria-checked='true'] .sw__track { background: rgb(var(--c-teal-700)); }
.sw[aria-checked='true'] .sw__knob { transform: translateX(20px); }
[dir='rtl'] .sw[aria-checked='true'] .sw__knob { transform: translateX(-20px); }
.sw__state { min-width: 3.25rem; font-size: 0.875rem; font-weight: 500; color: rgb(var(--c-muted)); text-align: start; }
.sw[aria-checked='true'] .sw__state { color: rgb(var(--c-ink)); }

@media (max-width: 767px) {
  .sr { grid-template-columns: minmax(0, 1fr); }
  .sr--toggle { grid-template-columns: minmax(0, 1fr) auto; }
}
@media (prefers-reduced-motion: reduce) { .sw__track, .sw__knob { transition: none; } }
</style>
