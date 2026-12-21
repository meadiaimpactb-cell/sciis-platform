<script setup lang="ts">
/**
 * Uniform opportunity card (OPP-03) — public fields only (SPEC §5).
 * Tolerates both API shapes: `funding_display` as object or legacy mode string, `investment_types` as enum keys
 * or taxonomy terms, `teaser_summary` or nested `teaser.summary` / `short_description`.
 */
import type { OpportunityCard, FundingDisplay } from '~/types/api'

const props = withDefaults(defineProps<{ opportunity: OpportunityCard; to?: string | null; saveable?: boolean; compact?: boolean; showStatus?: boolean }>(), { saveable: false, compact: false, showStatus: true, to: undefined })
const emit = defineEmits<{ (e: 'toggle-save', o: OpportunityCard): void }>()
const { term, label } = useEnumLabel()
const { sar, number } = useFormat()
const { t } = useI18n()

const fundingDisplay = computed<FundingDisplay>(() => {
  const o = props.opportunity
  const f = o.funding_display
  if (f && typeof f === 'object') return f
  const mode = (typeof f === 'string' ? f : o.funding_display_mode) ?? 'band'
  return { mode, band: o.funding_band ? term(o.funding_band) : null, amount: o.funding_amount ?? null }
})
const funding = computed(() => {
  const f = fundingDisplay.value
  if (f.mode === 'hidden') return t('investor.opportunities.hidden')
  if (f.mode === 'exact') return f.amount != null ? sar(f.amount) : (f.band ?? '—')
  return f.band ?? '—'
})
const summary = computed(() => props.opportunity.teaser_summary || props.opportunity.teaser?.summary || props.opportunity.short_description || '')
const types = computed(() => (props.opportunity.investment_type_keys?.length ? props.opportunity.investment_type_keys : props.opportunity.investment_types) ?? [])
const typesText = computed(() => types.value.map((k) => label('investmentType', k)).join('، '))
const link = computed(() => (props.to === null ? null : (props.to ?? `/app/opportunities/${props.opportunity.uuid}`)))
</script>

<template>
  <article class="lcard" :aria-label="opportunity.name">
    <div class="flex min-h-[44px] items-center justify-between gap-2">
      <span class="text-sm font-semibold text-ink">{{ opportunity.sector ? term(opportunity.sector) : '' }}</span>
      <button
        v-if="saveable"
        type="button"
        class="relative z-10 -me-2.5 grid h-11 w-11 shrink-0 place-items-center rounded-full transition hover:bg-ink/10 kbd-focus"
        :class="opportunity.is_saved ? 'text-accent-text' : 'text-ink'"
        :aria-pressed="opportunity.is_saved"
        :aria-label="opportunity.is_saved ? $t('investor.opportunities.unsaveBtn') : $t('investor.opportunities.saveBtn')"
        @click.prevent="emit('toggle-save', opportunity)"
      >
        <svg class="h-5 w-5" viewBox="0 0 24 24" :fill="opportunity.is_saved ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 4h12v17l-6-4-6 4V4z" /></svg>
      </button>
    </div>
    <h3 class="lcard__name mt-1">
      <NuxtLink v-if="link" :to="$localePath(link)" class="lcard__link">{{ opportunity.name }}</NuxtLink>
      <template v-else>{{ opportunity.name }}</template>
    </h3>
    <p class="lcard__sub"><FactLine :items="[opportunity.organization_name, (opportunity.regions ?? []).slice(0, 2).map((r) => term(r)).join($t('common.listSep')), opportunity.reference_no]" /></p>
    <p v-if="summary" class="lcard__added line-clamp-2">{{ summary }}</p>
    <dl class="lcard__facts">
      <div class="lcard__lead"><dt>{{ $t('investor.detail.need') }}</dt><dd class="num">{{ funding }}</dd></div>
      <div class="lcard__fact"><dt>{{ $t('investor.detail.stage') }}</dt><dd>{{ label('stage', opportunity.stage) }}</dd></div>
      <div v-if="typesText" class="lcard__fact"><dt>{{ $t('investor.detail.type') }}</dt><dd>{{ typesText }}</dd></div>
      <div v-if="opportunity.beneficiaries_target" class="lcard__fact"><dt>{{ $t('investor.detail.beneficiaries') }}</dt><dd><span class="num">{{ number(opportunity.beneficiaries_target) }}</span></dd></div>
    </dl>
    <div v-if="opportunity.is_nominated || (showStatus && opportunity.status !== 'eligible')" class="lcard__foot">
      <span v-if="opportunity.is_nominated" class="text-sm font-medium text-accent-text">{{ $t('investor.detail.nominatedFor') }}</span>
      <AppBadge v-if="showStatus && opportunity.status !== 'eligible'" kind="opportunity" :value="opportunity.status" />
    </div>
    <!-- page-specific actions (e.g. OPP-12 "compare" in the catalogue), above the card's own link -->
    <div v-if="$slots.footer" class="relative z-10 mt-3"><slot name="footer" /></div>
  </article>
</template>
