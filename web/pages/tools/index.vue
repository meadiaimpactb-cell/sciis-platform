<script setup lang="ts">
/** Tools hub — the two self-assessment tools (+ knowledge resources when published). */
import { investorReadiness, projectReadiness } from '~/utils/assessments'

definePageMeta({ layout: 'default', stage: true })
const { t } = useI18n()
// CMS — the page header (label, title, lead) is editable in admin → content (utils/pageSections.ts).
const header = await usePageContent('tools')
const localePath = useLocalePath()
const siteUrl = useSiteUrl()
const { data: resources } = await usePublicResources()

const tools = [
  { key: 'investor', to: '/tools/investor-readiness', n: investorReadiness.questions.length, min: 3 },
  { key: 'project', to: '/tools/project-readiness', n: projectReadiness.questions.length, min: 4 },
] as const

useSeo(() => ({
  title: t('tools.metaTitle'),
  description: header.text('lead', 'tools.lead'),
  jsonLd: {
    '@type': 'CollectionPage',
    name: t('tools.title'),
    description: header.text('lead', 'tools.lead'),
    isPartOf: { '@id': `${siteUrl}/#website` },
    mainEntity: {
      '@type': 'ItemList',
      itemListElement: tools.map((x, i) => ({ '@type': 'ListItem', position: i + 1, name: t(`tools.${x.key}.title`), url: `${siteUrl}${localePath(x.to)}` })),
    },
  },
}))
</script>

<template>
  <div>
    <PageHero :title="header.text('title', 'tools.title')" :lead="header.text('lead', 'tools.lead')" :image="PAGE_PHOTOS['tools']" :photo="header.photo.value" />

    <section class="container-x section-y">
      <div class="grid gap-14 md:grid-cols-2 md:gap-16">
        <article v-for="x in tools" :key="x.key" class="flex flex-col items-start border-t border-ink/20 pt-8">
          <h2 class="section-title">{{ $t(`tools.${x.key}.title`) }}</h2>
          <p class="mt-3 leading-8 text-t2">{{ $t(`tools.${x.key}.lead`) }}</p>
          <p class="mt-4 font-semibold text-ink">{{ $t(x.n <= 10 ? 'tools.questionsFew' : 'tools.questionsCount', { n: x.n }) }}<i class="sep" aria-hidden="true" />{{ $t('tools.minutes', { n: x.min }) }}</p>
          <p class="mt-1 text-t3">{{ $t('tools.noSignup') }}<i class="sep" aria-hidden="true" />{{ $t('tools.private') }}</p>
          <AppButton v-if="$btn(x.to === '/tools/investor-readiness' ? 'tools.investor' : 'tools.project')" :to="x.to" size="lg" class="mt-7">{{ $t('tools.start') }}</AppButton>
        </article>
      </div>

      <div v-if="resources.length && $btn('tools.resources')" class="mt-16 border-t border-ink/20 pt-8 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 class="card-title">{{ $t('resources.title') }}</h2>
          <p class="mt-1 text-sm text-muted">{{ $t('resources.lead') }}</p>
        </div>
        <AppButton to="/resources" variant="outline">{{ $t('common.viewAll') }}</AppButton>
      </div>
      <p class="mt-12 text-sm text-muted leading-7 max-w-3xl">{{ $t('tools.result.disclaimer') }}</p>
    </section>
    <SiteClosing button="tools.join" />
  </div>
</template>
