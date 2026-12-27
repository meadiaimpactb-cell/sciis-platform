<script setup lang="ts">
/**
 * The status of an opportunity, chosen while adding it and changed any time after: every choice says what visitors see
 * and whether requests are accepted. «قريبًا» may carry the day it opens by itself.
 */
import { DEAL_CHOICES, dealIcon } from '~/utils/deal'

defineProps<{ name?: string }>()
const status = defineModel<string>({ required: true })
const opensOn = defineModel<string>('opensOn', { required: true })
const uid = useId()
</script>

<template>
  <fieldset class="min-w-0">
    <legend class="label">{{ $t('ladm.one.deal') }}</legend>
    <div class="dl">
      <label v-for="k in DEAL_CHOICES" :key="k" class="dl__one" :class="status === k && 'dl__one--on'">
        <input v-model="status" type="radio" :name="name ?? `${uid}-deal`" :value="k" :aria-describedby="`${uid}-${k}`">
        <span class="min-w-0">
          <span class="dl__name"><UiIcon :name="dealIcon(k)" />{{ $t(`ladm.deal.${k}`) }}</span>
          <span :id="`${uid}-${k}`" class="dl__hint">{{ $t(`ladm.dealHint.${k}`) }}</span>
        </span>
      </label>
    </div>
    <FormField v-if="status === 'coming_soon'" v-model="opensOn" type="date" name="opens_on" class="mt-4" :label="$t('ladm.one.opensOn')" :help="$t('ladm.one.opensOnHelp')" />
  </fieldset>
</template>

<style scoped>
.dl { overflow: hidden; border: 1px solid rgb(var(--c-border)); border-radius: 14px; }
.dl__one { display: flex; align-items: flex-start; gap: 12px; padding: 10px 14px; cursor: pointer; }
.dl__one + .dl__one { border-top: 1px solid rgb(var(--c-border)); }
.dl__one:hover { background: rgb(var(--c-ink) / 0.03); }
.dl__one--on { background: rgb(var(--c-accent) / 0.1); }
.dl__one:focus-within { outline: 2px solid rgb(var(--c-accent)); outline-offset: -2px; }
.dl__one input { flex: none; width: 18px; height: 18px; margin-top: 4px; accent-color: rgb(var(--c-navy, 36 48 108)); }
.dl__name { display: flex; align-items: center; gap: 7px; font-size: 15px; font-weight: 600; color: rgb(var(--c-ink)); }
.dl__name :deep(svg) { width: 16px; height: 16px; }
.dl__hint { display: block; font-size: 13px; line-height: 1.7; color: rgb(var(--c-muted)); }
</style>
