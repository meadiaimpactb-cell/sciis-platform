<script setup lang="ts">
/** First section of a profile; `single`: the page shows impact and news in full further down (opportunities). */
import type { ListingProfile } from '~/types/directory'

const props = withDefaults(defineProps<{ item: ListingProfile, single?: boolean }>(), { single: false })
const emit = defineEmits<{ tab: [string], request: [] }>()
const { t, locale } = useI18n()
const { number, date } = useFormat()
const o = computed(() => props.item.overview)
const h = computed(() => o.value.highlights)
const lastRound = computed(() => openValue(h.value?.last_round))
const revenue = computed(() => openValue(h.value?.last_revenue))
const customers = computed(() => openValue(h.value?.customers))
/** Figures the viewer may read stand as numbers; the others are named together in one locked line. */
const figures = computed(() => {
  const v = h.value
  if (!v) return { open: [], locked: [], lock: null }
  const c = customers.value
  const all = [
    { label: t('directory.totalRaised'), lock: lockOf(v.total_raised), money: true, value: openValue(v.total_raised), hint: null },
    { label: t('directory.lastRound'), lock: lockOf(v.last_round), money: true, value: lastRound.value?.amount ?? null, hint: lastRound.value ? [lastRound.value.type?.label, date(lastRound.value.date, { year: 'numeric', month: 'long' })].filter(Boolean).join('، ') : null },
    { label: t('directory.overview.lastRevenue'), lock: lockOf(v.last_revenue), money: true, value: revenue.value?.amount ?? null, hint: revenue.value ? String(revenue.value.year) : null },
    { label: t(c?.customers != null || !c ? 'directory.overview.customers' : 'directory.overview.beneficiaries'), lock: lockOf(v.customers), money: false, value: c?.customers ?? c?.beneficiaries ?? null, hint: c ? String(c.year) : null },
    { label: t('directory.overview.team'), lock: null, money: false, value: v.team_size, hint: null },
  ]
  return { open: all.filter((x) => !x.lock && x.value != null), locked: all.filter((x) => x.lock).map((x) => x.label), lock: all.find((x) => x.lock)?.lock ?? null }
})
const texts = computed(() => (['problem', 'solution', 'business_model'] as const).map((k) => ({ key: k, value: o.value[k] })).filter((x) => isLocked(x.value) || x.value))
/** When nothing of the text is open to this viewer, one locked block stands for all of it. */
const textLock = computed(() => (isLocked(o.value.about) && texts.value.every((x) => isLocked(x.value)) ? o.value.about.reason : null))
const milestones = computed(() => (openValue(o.value.milestones) ?? []).map((m) => ({ date: m.date, title: m.title ?? '' })))
</script>

<template>
  <div class="space-y-10">
    <ListingSection v-if="h" :title="$t('directory.overview.highlights')" :meta="o.meta.funding" note>
      <dl class="figs">
        <div v-for="f in figures.open" :key="f.label" class="figs__one"><dt>{{ f.label }}</dt><dd class="figs__n"><Money v-if="f.money" :value="f.value" /><span v-else class="num">{{ number(f.value) }}</span></dd><dd v-if="f.hint" class="figs__hint">{{ f.hint }}</dd></div>
      </dl>
      <p v-if="figures.lock" class="figs__locked"><span>{{ figures.locked.join(locale === 'ar' ? '، ' : ', ') }}</span><ListingLocked inline :reason="figures.lock" /></p>
    </ListingSection>

    <ListingSection v-if="textLock" :title="$t(item.type === 'startup' ? 'directory.overview.aboutStartup' : 'directory.overview.aboutOpportunity')"><ListingLocked :reason="textLock" :bare="false" @request="emit('request')" /></ListingSection>
    <ListingSection v-else-if="isLocked(o.about) || o.about" :title="$t(item.type === 'startup' ? 'directory.overview.aboutStartup' : 'directory.overview.aboutOpportunity')">
      <ListingGated :value="o.about"><template #default="{ value }"><p class="whitespace-pre-line text-text">{{ value }}</p></template></ListingGated>
    </ListingSection>

    <div v-if="texts.length && !textLock" class="tcols">
      <section v-for="x in texts" :key="x.key">
        <h3>{{ $t(`directory.overview.${x.key}`) }}</h3>
        <ListingGated :value="x.value"><template #default="{ value }"><p class="whitespace-pre-line">{{ value }}</p></template></ListingGated>
      </section>
    </div>

    <ListingSection v-if="o.featured_indicator && !single" :title="$t('directory.overview.impact')"><ListingIndicator :value="o.featured_indicator" :verified="o.featured_indicator.verified" /><button type="button" class="link mt-3 inline-block" @click="emit('tab', 'impact')">{{ $t('directory.overview.allImpact') }}</button></ListingSection>
    <ListingSection v-if="milestones.length || isLocked(o.milestones)" :title="$t('directory.overview.milestones')"><ListingGated :value="o.milestones"><template #default><ListingDatedTimeline :items="milestones" /></template></ListingGated></ListingSection>
    <ListingSection v-if="o.latest_news.length && !single" :title="$t('directory.overview.news')"><ListingNewsList :items="o.latest_news" /><button type="button" class="link mt-3 inline-block" @click="emit('tab', 'news')">{{ $t('directory.overview.allNews') }}</button></ListingSection>
  </div>
</template>

<style scoped>
.figs { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 24px 0; padding: 24px 0; border-radius: 22px; border: 1px solid rgb(var(--c-border)); background: rgb(var(--c-surface)); }
.figs__one { display: flex; flex-direction: column; padding-inline: 24px; border-inline-start: 1px solid rgb(var(--c-border)); margin-inline-start: -1px; }
.figs__n { order: -1; font-size: 1.75rem; line-height: 1.35; font-weight: 600; color: rgb(var(--c-ink)); }
.figs__one dt { margin-top: 2px; color: rgb(var(--c-text)); }
.figs__one .figs__hint { font-size: 0.875rem; line-height: 1.4rem; color: rgb(var(--c-muted)); }
.figs { overflow: hidden; }
.figs__locked { margin-top: 12px; display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 4px 20px; padding: 14px 24px; border-radius: 14px; background: rgb(var(--c-navy-50) / 0.8); color: rgb(var(--c-text)); }
</style>
