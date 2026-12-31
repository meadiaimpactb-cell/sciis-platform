<script setup lang="ts">
/** /for-entrepreneurs: two paths — a startup, or an owner of an opportunity (association, waqf, company). */
definePageMeta({ layout: 'default', stage: true })
const { t } = useI18n()
const { text, items, photo } = await usePageContent('for-entrepreneurs')
const lead = computed(() => text('lead', 'forEntrepreneurs.lead'))
const siteUrl = useSiteUrl()
useSeo(() => ({ title: t('forEntrepreneurs.metaTitle'), description: lead.value, jsonLd: { '@type': 'WebPage', name: text('title', 'forEntrepreneurs.title'), description: lead.value, isPartOf: { '@id': `${siteUrl}/#website` } } }))
const stages = computed(() => items<{ title?: string; text?: string; sla?: string | null }>('stages', 'forEntrepreneurs.stages').map((x) => ({ title: x.title, text: x.text, sla: x.sla || null })))
const paths = [
  { key: 'startup', to: '/for-startups' },
  { key: 'owner', to: '/for-opportunity-owners' },
] as const
</script>

<template>
  <div>
    <PageHero :title="text('title', 'forEntrepreneurs.title')" :lead="lead" :image="PAGE_PHOTOS['for-entrepreneurs']" :photo="photo" />
    <section class="section-y">
      <div class="container-x">
        <h2 class="section-title">{{ $t('intro.chooser.title') }}</h2>
        <div class="paths mt-10">
          <article v-for="p in paths" :key="p.key" class="paths__one">
            <div class="paths__photo photo-drift pframe"><SitePhoto :name="p.key === 'startup' ? 'entrepreneur' : 'heritage-terrace'" alt="" sizes="(min-width: 768px) 580px, 100vw" /></div>
            <h3 class="mt-6 font-display text-2xl font-bold leading-10 text-ink">{{ $t(`intro.chooser.${p.key}.title`) }}</h3>
            <p class="mt-3 leading-8 text-t2">{{ $t(`intro.chooser.${p.key}.text`) }}</p>
            <p class="mt-2 leading-8 text-t3">{{ $t(`intro.chooser.${p.key}.examples`) }}</p>
            <AppButton v-if="$btn(p.key === 'startup' ? 'for-entrepreneurs.startup' : 'for-entrepreneurs.owner')" :to="p.to" size="lg" class="mt-7">{{ $t(`intro.chooser.${p.key}.cta`) }}</AppButton>
          </article>
        </div>
      </div>
    </section>
    <section class="surface-hero section-y">
      <div class="container-x">
        <h2 class="section-title">{{ $t('forEntrepreneurs.stagesTitle') }}</h2>
        <ol class="steps steps--row mt-12">
          <li v-for="(s, i) in stages" :key="i"><span class="steps__n" aria-hidden="true">{{ i + 1 }}</span><h3>{{ s.title }}</h3><p>{{ s.text }}</p><p v-if="s.sla" class="font-semibold !text-ink">{{ s.sla }}</p></li>
        </ol>
      </div>
    </section>
    <ToolsBand button="for-entrepreneurs.tool" focus="entrepreneur" class="section-y" />
    <SiteClosing button="for-entrepreneurs.join" :title="$t('closing.project.title')" :text="$t('closing.project.text')" />
  </div>
</template>

<style scoped>
.paths { display: grid; gap: 48px 28px; }
.paths__one { display: flex; flex-direction: column; align-items: flex-start; }
.paths__one > :last-child { margin-top: auto; }
.paths__one > p + p { margin-bottom: 24px; }
.paths__photo { width: 100%; aspect-ratio: 16 / 9; overflow: hidden; border-radius: 18px; }
@media (min-width: 768px) { .paths { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
