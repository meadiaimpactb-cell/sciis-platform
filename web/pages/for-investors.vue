<script setup lang="ts">
/**
 * /for-investors (council specification): one main button (start registering as an investor → /membership), four
 * reasons, the six guarantees, the two seats in brief, the readiness test, the membership journey and the investors'
 * questions. Copy from the CMS (`for-investors` → meta.sections) with the i18n texts as fallback.
 */
import type { PublicFaq } from '~/types/api'

definePageMeta({ layout: 'default', stage: true })
const { t } = useI18n()
const { joinPath } = usePlatformContact()
const api = useApi()
const { text, list, items, photo } = await usePageContent('for-investors')
const lead = computed(() => text('lead', 'forInvestors.lead'))
const siteUrl = useSiteUrl()
useSeo(() => ({ title: t('forInvestors.metaTitle'), description: lead.value, jsonLd: { '@type': 'WebPage', name: text('title', 'forInvestors.title'), description: lead.value, isPartOf: { '@id': `${siteUrl}/#website` } } }))
const why = computed(() => items<{ title?: string; text?: string }>('why', 'forInvestors.why'))
const guarantees = computed(() => items<{ title?: string; text?: string }>('guarantees', 'forInvestors.guarantees').filter((g) => g.title))
const journey = computed(() => items<{ title?: string; text?: string }>('journey', 'forInvestors.journey'))
const requirements = computed(() => list('requirements', 'forInvestors.requirements'))
const { data: faqs } = await useAsyncData('investor-faqs', () => api.get<{ data: PublicFaq[] }>('/public/faqs').then((r) => r.data.filter((f) => f.category === 'investor')).catch(() => []))
const WHY_ICONS = ['check', 'target', 'lock', 'shield']
const GUARANTEE_ICONS = ['users', 'shield', 'star', 'chart', 'folder', 'check']
</script>

<template>
  <div>
    <PageHero :title="text('title', 'forInvestors.title')" :lead="lead" :image="PAGE_PHOTOS['for-investors']" :photo="photo">
      <AppButton v-if="$btn('for-investors.join')" :to="joinPath" variant="accent" size="lg">{{ $t('forInvestors.cta') }}</AppButton>
      <template #bottom><Disclaimer variant="dark" /></template>
    </PageHero>
    <section class="section-y">
      <div class="container-x">
        <h2 class="section-title">{{ $t('forInvestors.whyTitle') }}</h2>
        <div class="tcols mt-10"><article v-for="(w, i) in why" :key="i"><UiIcon :name="WHY_ICONS[i] ?? 'check'" /><h3>{{ w.title }}</h3><p>{{ w.text }}</p></article></div>
      </div>
    </section>
    <section v-if="guarantees.length" class="surface-hero section-y">
      <div class="container-x">
        <h2 class="section-title">{{ text('guarantees_title', 'forInvestors.guaranteesTitle') }}</h2>
        <ul class="drows mt-10" role="list"><li v-for="(g, i) in guarantees" :key="i"><h3><UiIcon :name="GUARANTEE_ICONS[i] ?? 'shield'" />{{ g.title }}</h3><p>{{ g.text }}</p></li></ul>
      </div>
    </section>
    <section class="section-y">
      <div class="container-x"><TierTeaser button="for-investors.compare_seats" /></div>
    </section>
    <section class="surface-hero section-y">
      <div class="container-x grid gap-14 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:gap-20">
        <div>
          <h2 class="section-title">{{ $t('forInvestors.journeyTitle') }}</h2>
          <ol class="steps mt-10"><li v-for="(j, i) in journey" :key="i"><span class="steps__n" aria-hidden="true">{{ i + 1 }}</span><h3>{{ j.title }}</h3><p>{{ j.text }}</p></li></ol>
        </div>
        <div>
          <h2 class="section-title">{{ $t('forInvestors.requirementsTitle') }}</h2>
          <ul class="q-list mt-8" role="list"><li v-for="(r, i) in requirements" :key="i">{{ r }}</li></ul>
          <div class="photo-drift pframe mt-10 aspect-[3/2]"><SitePhoto name="agreement" sizes="(min-width: 1024px) 460px, 100vw" /></div>
        </div>
      </div>
    </section>
    <ToolsBand button="for-investors.tool" focus="investor" class="section-y" />
    <section v-if="faqs?.length" class="section-y pt-0">
      <div class="container-x grid gap-8 lg:grid-cols-[minmax(0,4fr)_minmax(0,8fr)] lg:gap-10">
        <h2 class="section-title">{{ $t('forInvestors.faqTitle') }}</h2>
        <QaList :items="faqs" />
      </div>
    </section>
    <SiteClosing button="for-investors.join_bottom" :title="$t('closing.investor.title')" :text="$t('closing.investor.text')" :label="$t('forInvestors.cta')" :to="joinPath" />
  </div>
</template>
