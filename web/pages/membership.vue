<script setup lang="ts">
/**
 * /membership — the two seats side by side (partner, affiliate), the eight privileges full or limited, the «bring a
 * partner» waiver, the founding-partner seats, how to join in three steps and the rule that fees buy services, not
 * shares. Amounts and the founding seats come from the API settings; the benefits stay marked «proposed» until the
 * council approves them (setting membership.benefits_approved).
 */
definePageMeta({ layout: 'default', stage: true })
const { t } = useI18n()
const { data: options } = await useDirectoryOptions()
const { moneyText } = useMoney()
const { photo } = await usePageContent('membership')
useSeo(() => ({ title: t('membership.metaTitle'), description: t('membership.lead'), jsonLd: { '@type': 'WebPage', name: t('membership.title'), description: t('membership.lead') } }))

const terms = computed(() => options.value?.membership ?? { affiliate_fee: 10000, partner_minimum: 1000000, founding_free: true, benefits_approved: false })
const founding = computed(() => options.value?.founding ?? { seats: 7, min: 5, taken: 0 })
const LIMITED = ['endorsement', 'marketing', 'ready', 'government', 'pr'] as const
const FULL = ['network', 'protection', 'reward'] as const
const privileges = [...LIMITED.map((k) => ({ key: k, affiliate: 'limited' as const })), ...FULL.map((k) => ({ key: k, affiliate: 'full' as const }))]
const tiers = computed(() => [
  { key: 'partner', type: 'investor_partner', commitment: t('membership.partner.commitment', { v: moneyText(terms.value.partner_minimum) }), featured: true },
  { key: 'affiliate', type: 'investor_affiliate', commitment: t('membership.affiliate.commitment', { v: moneyText(terms.value.affiliate_fee, false) }), featured: false },
])
const left = computed(() => Math.max(0, founding.value.seats - founding.value.taken))
</script>

<template>
  <div>
    <PageHero :title="$t('membership.title')" :lead="$t('membership.lead')" :image="PAGE_PHOTOS.membership" :photo="photo" />
    <section class="mem-hero">
      <div class="container-x py-12 md:py-16">
        <div id="tiers" class="grid gap-6 lg:grid-cols-2">
          <article v-for="tr in tiers" :key="tr.key" class="tier" :class="tr.featured && 'tier--featured'">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <h2 class="font-display text-2xl font-bold text-ink">{{ $t(`membership.${tr.key}.name`) }}</h2>
              <span class="font-semibold text-accent-text">{{ $t(`membership.${tr.key}.ownership`) }}</span>
            </div>
            <p class="mt-2 text-t2">{{ $t(`membership.${tr.key}.for`) }}</p>
            <p class="tier__price">{{ tr.commitment }}</p>
            <p v-if="tr.key === 'affiliate' && terms.founding_free" class="tier__note">{{ $t('membership.affiliate.foundingFree') }}</p>
            <p v-if="tr.key === 'partner'" class="tier__note">{{ $t('membership.partner.agreement') }}</p>
            <ul class="tier__list">
              <li v-for="p in privileges" :key="p.key"><svg class="tier__mark" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path v-if="tr.key === 'affiliate' && p.affiliate === 'limited'" d="M5 10h10" /><path v-else d="M4 10.5l4 4 8-9" /></svg>{{ $t(`membership.privileges.${p.key}.name`) }}<span class="sr-only">: {{ $t(tr.key === 'affiliate' && p.affiliate === 'limited' ? 'membership.limited' : 'membership.full') }}</span></li>
            </ul>
            <AppButton v-if="$btn(tr.key === 'partner' ? 'membership.partner' : 'membership.affiliate')" :to="`/auth/register?type=${tr.type}`" :variant="tr.featured ? 'accent' : 'secondary'" size="lg" block class="mt-6">{{ $t(`membership.${tr.key}.cta`) }}</AppButton>
          </article>
        </div>
        <p class="mt-6 max-w-3xl text-sm leading-7 text-t3">{{ $t('membership.rule') }}</p>
      </div>
    </section>

    <section class="section-y">
      <div class="container-x">
        <h2 class="section-title">{{ $t('membership.compareTitle') }}</h2>
        <p class="mt-3 max-w-2xl text-t2">{{ $t('membership.compareLead') }}</p>
        <div class="mt-8 overflow-x-auto rounded-3xl border border-border bg-surface">
          <table class="mem-table">
            <caption class="sr-only">{{ $t('membership.compareTitle') }}</caption>
            <thead><tr><th scope="col">{{ $t('membership.privilege') }}</th><th scope="col">{{ $t('membership.partner.name') }}</th><th scope="col">{{ $t('membership.affiliate.name') }}</th></tr></thead>
            <tbody>
              <tr v-for="p in privileges" :key="p.key">
                <th scope="row"><span class="block font-semibold text-ink">{{ $t(`membership.privileges.${p.key}.name`) }}</span><span class="block text-sm font-normal text-muted">{{ $t(`membership.privileges.${p.key}.text`) }}</span></th>
                <td><StateChip tone="ok" icon="check">{{ $t('membership.full') }}</StateChip></td>
                <td><StateChip v-if="p.affiliate === 'full'" tone="ok" icon="check">{{ $t('membership.full') }}</StateChip><StateChip v-else tone="wait" icon="clock">{{ $t('membership.limited') }}</StateChip></td>
              </tr>
            </tbody>
          </table>
        </div>
        <InlineAlert v-if="!terms.benefits_approved" tone="info" class="mt-5">{{ $t('membership.proposed') }}</InlineAlert>
      </div>
    </section>

    <section v-if="$btn('membership.refer')" class="container-x">
      <div class="mem-band" data-theme="dark">
        <div class="mem-band__text"><h2 class="font-display text-xl font-bold text-ink">{{ $t('membership.referTitle') }}</h2><p class="mt-1 text-t2">{{ $t('membership.referText') }}</p></div>
        <AppButton to="/contact" variant="secondary">{{ $t('membership.referCta') }}</AppButton>
      </div>
    </section>

    <section class="section-y">
      <div class="container-x grid gap-10 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:items-start">
        <div class="rounded-3xl border border-border bg-surface p-7">
          <h2 class="font-display text-xl font-bold text-ink">{{ $t('membership.foundingTitle') }}</h2>
          <p class="mt-2 text-t2">{{ $t('membership.foundingText', { min: founding.min, max: founding.seats }) }}</p>
          <div class="mt-6 flex gap-1.5 sm:gap-2" role="img" :aria-label="$t('membership.foundingAria', { taken: founding.taken, seats: founding.seats })">
            <span v-for="i in founding.seats" :key="i" class="seat" :class="[i <= founding.taken && 'seat--taken', i === founding.min && 'seat--min']" />
          </div>
          <p class="mt-4 text-lg font-semibold text-ink num">{{ $t('membership.foundingLeft', { n: left }, left) }}</p>
          <p class="mt-1 text-sm text-muted">{{ $t('membership.foundingMin', { n: founding.min }) }}</p>
        </div>
        <div>
          <h2 class="section-title">{{ $t('membership.howTitle') }}</h2>
          <ol class="steps mt-8"><li v-for="(s, i) in ['choose', 'register', 'profile']" :key="s"><span class="steps__n" aria-hidden="true">{{ i + 1 }}</span><h3>{{ $t(`membership.how.${s}.title`) }}</h3><p>{{ $t(`membership.how.${s}.text`) }}</p></li></ol>
          <div class="mt-8 flex flex-wrap gap-3"><AppButton v-if="$btn('membership.start')" to="/auth/register?type=investor_affiliate" size="lg">{{ $t('membership.start') }}</AppButton><AppButton v-if="$btn('membership.test')" to="/tools/investor-readiness" variant="secondary" size="lg">{{ $t('membership.test') }}</AppButton></div>
        </div>
      </div>
    </section>
    <div class="container-x"><Disclaimer /></div>
  </div>
</template>

<style scoped>
.mem-hero { background: var(--bg0); border-bottom: 1px solid rgba(var(--fg-rgb), 0.08); }
.tier { display: flex; flex-direction: column; padding: 28px; border-radius: 26px; background: var(--bg1); border: 1px solid rgba(var(--fg-rgb), 0.12); }
.tier--featured { border-color: rgba(var(--accent-rgb), 0.7); }
.tier__price { margin-top: 18px; font: 700 1.375rem/1.6 var(--fd); color: var(--fg); }
.tier__note { margin-top: 8px; display: flex; align-items: center; gap: 8px; font-size: 0.9375rem; color: var(--t2); }
.tier__list { margin-top: 20px; padding-top: 20px; border-top: 1px solid rgba(var(--fg-rgb), 0.1); display: grid; gap: 10px; grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr)); }
.tier__list li { display: flex; align-items: center; gap: 10px; color: var(--t2); }
.tier__mark { width: 20px; height: 20px; flex: none; color: var(--accent-text); }
.mem-table { width: 100%; min-width: 36rem; border-collapse: collapse; }
.mem-table th, .mem-table td { padding: 16px 20px; text-align: start; border-bottom: 1px solid rgb(var(--c-border)); vertical-align: middle; }
.mem-table thead th { font-size: 0.875rem; color: rgb(var(--c-muted)); font-weight: 600; background: rgb(var(--c-navy-50) / 0.6); }
.mem-table tbody tr:last-child > * { border-bottom: 0; }
.mem-table td { width: 22%; }
@media (max-width: 640px) { .mem-table { min-width: 0; } .mem-table th, .mem-table td { padding: 14px 10px; } .mem-table td { width: 1%; white-space: nowrap; } }
.mem-band { display: flex; flex-wrap: wrap; align-items: center; gap: 18px 24px; padding: 26px 28px; border-radius: 26px; background: #1b2555; }
.mem-band__text { flex: 1 1 260px; min-width: 0; }
.seat { flex: 0 1 38px; aspect-ratio: 1; border-radius: 12px; border: 2px dashed rgb(var(--c-input-border)); }
.seat--taken { border: 0; background: rgb(var(--c-teal-700)); }
.seat--min { box-shadow: 0 0 0 3px rgb(var(--c-surface)), 0 0 0 5px rgba(183, 121, 31, 0.7); }
</style>
