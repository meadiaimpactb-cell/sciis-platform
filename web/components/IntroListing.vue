<script setup lang="ts">
/**
 * /for-startups and /for-opportunity-owners: who can list, what you control and whom you reach; what the application
 * needs (required and optional documents); the review times as the council set them in admin → settings (screening,
 * completion, evaluation, then the owner approves the summary); the readiness tools; the status chain; the questions — and
 * one button to register. Copy from the CMS (`for-startups` / `for-opportunity-owners` → meta.sections) with the
 * i18n texts as fallback.
 */
import type { PublicFaq } from '~/types/api'

const props = defineProps<{ kind: 'startup' | 'opportunity_owner' }>()
const api = useApi()
const { callRequest, figure, moduleOpen } = usePlatformContact()
const k = props.kind === 'startup' ? 'startup' : 'owner'
// the page's buttons in admin → content → «الأزرار»
const page = props.kind === 'startup' ? 'for-startups' as const : 'for-opportunity-owners' as const
const { text, items, photo } = await usePageContent(props.kind === 'startup' ? 'for-startups' : 'for-opportunity-owners')
const points = computed(() => items<{ title?: string, text?: string }>('points', `intro.${k}.points`).filter((p) => p.title))
const documents = computed(() => items<{ name?: string, required?: boolean | string | null }>('documents', `intro.${k}.documents`).filter((d) => d.name).map((d) => ({ name: d.name!, required: d.required === true || d.required === 'true' || d.required === '1' })))
const { data: faqs } = await useAsyncData(`intro-faqs-${props.kind}`, () => api.get<{ data: PublicFaq[] }>('/public/faqs').then((r) => r.data.filter((f) => f.category === 'entrepreneur')).catch(() => []))
const times = computed(() => [
  { key: 'screening', span: figure('workdays', 'sla_review') },
  { key: 'completion', span: figure('days', 'sla_completion') },
  { key: 'evaluation', span: figure('workdays', 'sla_evaluation') },
])
const directory = props.kind === 'startup' ? '/startups' : '/opportunities'
const title = computed(() => text('title', `intro.${k}.title`))
const lead = computed(() => text('lead', `intro.${k}.lead`))
const siteUrl = useSiteUrl()
useSeo(() => ({ title: title.value, description: lead.value, jsonLd: { '@type': 'WebPage', name: title.value, description: lead.value, isPartOf: { '@id': `${siteUrl}/#website` } } }))
</script>

<template>
  <div>
    <PageHero :title="title" :lead="lead" :image="PAGE_PHOTOS[kind === 'startup' ? 'for-startups' : 'for-opportunity-owners']" :photo="photo">
      <AppButton v-if="$btn(`${page}.register`)" :to="`/auth/register?type=${kind}`" variant="accent" size="lg">{{ $t(`intro.${k}.cta`) }}</AppButton>
      <AppButton v-if="$btn(`${page}.browse`) && moduleOpen(directory)" :to="directory" variant="secondary" size="lg">{{ $t(`intro.${k}.browse`) }}</AppButton>
    </PageHero>
    <section v-if="points.length" class="section-y">
      <div class="container-x tcols"><article v-for="(p, i) in points" :key="i"><UiIcon :name="['user', 'lock', 'target'][i] ?? 'check'" /><h2>{{ p.title }}</h2><p>{{ p.text }}</p></article></div>
    </section>

    <section class="surface-hero section-y">
      <div class="container-x grid gap-14 lg:grid-cols-2 lg:gap-20">
        <div v-if="documents.length">
          <h2 class="section-title">{{ $t('intro.docsTitle') }}</h2>
          <ul class="mt-8 divide-y divide-ink/15 border-y border-ink/15" role="list">
            <li v-for="d in documents" :key="d.name" class="flex items-baseline justify-between gap-4 py-3.5"><span class="text-ink">{{ d.name }}</span><span class="shrink-0 text-sm" :class="d.required ? 'font-semibold text-accent-text' : 'text-t3'">{{ $t(d.required ? 'intro.required' : 'intro.optional') }}</span></li>
          </ul>
        </div>
        <div>
          <h2 class="section-title">{{ $t('intro.timesTitle') }}</h2>
          <ol class="steps mt-8">
            <li v-for="(s, i) in times" :key="s.key"><span class="steps__n" aria-hidden="true">{{ i + 1 }}</span><h3>{{ $t(`intro.times.${s.key}`) }}<span class="ms-3 font-sans text-base font-semibold text-accent-text">{{ s.span }}</span></h3><p>{{ $t(`intro.times.${s.key}Text`) }}</p></li>
            <li><span class="steps__n" aria-hidden="true">4</span><h3>{{ $t('intro.times.approve') }}</h3><p>{{ $t('intro.times.approveText') }}</p></li>
          </ol>
        </div>
      </div>
    </section>

    <section v-if="k === 'owner' && callRequest && $btn('for-opportunity-owners.call')" class="section-y pb-0">
      <div class="container-x"><div class="cta-band">
        <div><h2>{{ $t('requestCall.band.title') }}</h2><p class="mt-2 max-w-xl leading-8 text-t2">{{ $t('requestCall.band.text') }}</p></div>
        <AppButton to="/request-call" size="lg" variant="secondary"><UiIcon name="phone" />{{ $t('nav.requestCall') }}</AppButton>
      </div></div>
    </section>

    <ToolsBand :button="`${page}.tool`" focus="entrepreneur" class="section-y" />

    <section class="section-y pt-0">
      <div class="container-x">
        <div class="card card-pad"><StatusStrip status="under_review" /></div>
        <div v-if="faqs?.length" class="mt-16 grid gap-8 lg:grid-cols-[minmax(0,4fr)_minmax(0,8fr)] lg:gap-10">
          <h2 class="section-title">{{ $t('forEntrepreneurs.faqTitle') }}</h2>
          <QaList :items="faqs" />
        </div>
        <Disclaimer class="mt-14" />
      </div>
    </section>
    <SiteClosing :button="`${page}.register_bottom`" :title="$t('closing.project.title')" :text="$t('closing.project.text')" :label="$t(`intro.${k}.cta`)" :to="`/auth/register?type=${kind}`" />
  </div>
</template>
