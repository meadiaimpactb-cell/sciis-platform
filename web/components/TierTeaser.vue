<script setup lang="ts">
import type { SiteButtonKey } from '~/utils/siteButtons'

/** The two membership seats in brief, with one way on to /membership (home, /for-investors). Amounts from settings. */
defineProps<{ button: SiteButtonKey }>()
const { data: options } = await useDirectoryOptions()
const { moneyText } = useMoney()
const { t } = useI18n()
const { moduleOpen } = usePlatformContact()
const terms = computed(() => options.value?.membership ?? { affiliate_fee: 10000, partner_minimum: 1000000, founding_free: true, benefits_approved: false })
const tiers = computed(() => [
  { key: 'partner', line: t('membership.partner.commitment', { v: moneyText(terms.value.partner_minimum) }) },
  { key: 'affiliate', line: terms.value.founding_free ? t('membership.affiliate.foundingFree') : t('membership.affiliate.commitment', { v: moneyText(terms.value.affiliate_fee, false) }) },
])
</script>

<template>
  <div class="tt">
    <div class="tt__intro">
      <h2 class="section-title">{{ $t('tiers.title') }}</h2>
      <p class="mt-3 leading-8 text-t2">{{ $t('tiers.lead') }}</p>
      <AppButton v-if="$btn(button) && moduleOpen('/membership')" to="/membership" variant="secondary" class="mt-6">{{ $t('tiers.compare') }}</AppButton>
    </div>
    <dl class="tt__seats">
      <div v-for="tr in tiers" :key="tr.key" class="tt__seat">
        <dt>{{ $t(`membership.${tr.key}.name`) }}</dt>
        <dd class="tt__line">{{ tr.line }}</dd>
        <dd class="mt-1 text-t2">{{ $t(`membership.${tr.key}.ownership`) }}</dd>
      </div>
    </dl>
  </div>
</template>

<style scoped>
.tt { display: grid; gap: 40px; }
.tt__intro { max-width: 30rem; }
.tt__seats { border-top: 1px solid rgba(var(--fg-rgb), 0.2); }
.tt__seat { padding-block: 24px; border-bottom: 1px solid rgba(var(--fg-rgb), 0.2); }
.tt__seat dt { font-weight: 500; color: var(--t2); }
.tt__line { margin-top: 4px; font: 700 clamp(1.125rem, 1.8vw, 1.375rem)/1.6 var(--fd); color: var(--fg); }
@media (min-width: 1024px) { .tt { grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); gap: 80px; } }
</style>
