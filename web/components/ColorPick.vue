<script setup lang="ts">
/**
 * Choosing a colour without knowing colours: the site's own, the council's colours by name, or any other from the
 * browser's palette or by its number (#24306C). `null` is the site's own, which follows the light and the dark mode.
 */
import { isHexColor } from '~/utils/surfaceTone'

const color = defineModel<string | null>({ required: true })
defineProps<{ label: string; help?: string; /** what the empty choice is called here */ own?: string }>()
const name = `cp-${useId()}`

const COLORS = [
  { key: 'navy', hex: '#24306C' }, { key: 'navyDeep', hex: '#182455' }, { key: 'navySoft', hex: '#EEF1F8' },
  { key: 'teal', hex: '#58B4A8' }, { key: 'tealDeep', hex: '#277770' }, { key: 'tealSoft', hex: '#E3F1F0' },
  { key: 'sand', hex: '#E2A84B' }, { key: 'sandSoft', hex: '#FBF3E2' }, { key: 'white', hex: '#FFFFFF' },
] as const
const other = computed(() => !!color.value && !COLORS.some((c) => c.hex === color.value))

const typed = ref(color.value ?? '')
const wrong = ref(false)
watch(color, (v) => { typed.value = v ?? ''; wrong.value = false })
const write = () => {
  const v = typed.value.trim().replace(/^#?/, '#')
  const hex = /^#[0-9a-f]{3}$/i.test(v) ? `#${[...v.slice(1)].map((x) => x + x).join('')}` : v
  if (hex === '#') { color.value = null; wrong.value = false } else if (isHexColor(hex)) { color.value = hex.toUpperCase(); typed.value = color.value; wrong.value = false } else wrong.value = true
}
</script>

<template>
  <fieldset class="cp">
    <legend class="label">{{ label }}</legend>
    <div class="cp__row">
      <label class="cp__dot cp__dot--own" :title="own ?? $t('admin.content.join.colors.own')"><input type="radio" :name="name" :checked="!color" :aria-label="own ?? $t('admin.content.join.colors.own')" @change="color = null"><span /></label>
      <label v-for="c in COLORS" :key="c.key" class="cp__dot" :title="$t(`admin.content.join.colors.${c.key}`)"><input type="radio" :name="name" :checked="color === c.hex" :aria-label="$t(`admin.content.join.colors.${c.key}`)" @change="color = c.hex"><span :style="{ background: c.hex }" /></label>
      <span class="cp__other" :class="other && 'cp__other--on'">
        <label class="cp__any"><input type="color" :value="color ?? '#24306c'" @input="color = ($event.target as HTMLInputElement).value.toUpperCase()"><span>{{ $t('admin.content.join.colors.other') }}</span></label>
        <input v-model="typed" type="text" dir="ltr" class="cp__hex" maxlength="7" placeholder="#24306C" spellcheck="false" autocomplete="off" :aria-label="$t('admin.content.join.colors.hex')" :aria-invalid="wrong" @change="write" @keydown.enter.prevent="write">
      </span>
    </div>
    <p v-if="wrong" class="error-text" role="alert">{{ $t('admin.content.join.colors.wrong') }}</p>
    <p v-else class="help"><b class="cp__now">{{ !color ? own ?? $t('admin.content.join.colors.own') : other ? $t('admin.content.join.colors.other') : $t(`admin.content.join.colors.${COLORS.find((c) => c.hex === color)!.key}`) }}</b><span v-if="help" class="block">{{ help }}</span></p>
  </fieldset>
</template>

<style scoped>
.cp { min-width: 0; }
.cp__row { display: flex; flex-wrap: wrap; align-items: center; gap: 2px; margin-inline-start: -5px; }
.cp__dot { position: relative; display: grid; place-items: center; width: 44px; height: 44px; cursor: pointer; }
.cp__dot input { position: absolute; inset: 0; margin: 0; opacity: 0; cursor: pointer; }
.cp__dot span { width: 32px; height: 32px; border-radius: 50%; border: 1px solid rgb(var(--c-ink) / 0.28); }
.cp__dot--own span { background: linear-gradient(135deg, #fff 50%, #202d66 50%); }
.cp__dot input:checked + span { box-shadow: 0 0 0 2px rgb(var(--c-surface)), 0 0 0 4px rgb(var(--c-teal-700)); }
.cp__dot input:focus-visible + span { outline: 2px solid rgb(var(--c-ink)); outline-offset: 6px; }
.cp__other { display: inline-flex; align-items: center; gap: 4px; margin-inline-start: 8px; padding-inline: 6px 10px; border: 1px solid rgb(var(--c-border)); border-radius: 12px; }
.cp__other--on { border-color: rgb(var(--c-teal-700)); box-shadow: 0 0 0 1px rgb(var(--c-teal-700)); }
.cp__any { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; font-size: 0.875rem; color: rgb(var(--c-ink)); cursor: pointer; }
.cp__any input { width: 34px; height: 34px; padding: 2px; border: 0; background: transparent; cursor: pointer; }
.cp__hex { width: 88px; min-height: 36px; border: 0; border-inline-start: 1px solid rgb(var(--c-border)); padding-inline: 10px 0; background: transparent; font-size: 0.875rem; color: rgb(var(--c-ink)); text-align: center; }
.cp__now { font-weight: 600; color: rgb(var(--c-text)); }
</style>
