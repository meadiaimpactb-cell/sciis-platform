<script setup lang="ts">
/** Head of a company or opportunity: always visible above the tabs — who it is, its key facts, evaluation and links. */
import type { ListingProfile } from '~/types/directory'
import { toastSuccess } from '~/utils/notify'

const props = defineProps<{ item: ListingProfile, crumbs: { to?: string, label: string }[] }>()
const { t, locale } = useI18n()
const startup = computed(() => props.item.type === 'startup')
const name = computed(() => openValue(props.item.name))
const other = computed(() => (locale.value === 'ar' ? props.item.name_en : props.item.name_ar))
const facts = computed(() => {
  const i = props.item
  return [i.sector?.label, i.stage?.label, i.entity_type?.label, placeOf(i), i.founded_year ? t('directory.foundedShort', { n: i.founded_year }) : null, i.team_size ? t('directory.teamSize', { n: i.team_size }, i.team_size) : null].filter((x): x is string => !!x)
})
const links = computed(() => Object.entries(props.item.links ?? {}).filter(([, v]) => v) as [string, string][])
const ICONS: Record<string, string> = {
  website: 'M12 21a9 9 0 110-18 9 9 0 010 18zM3 12h18M12 3c2.500 2.600 3.700 5.600 3.700 9s-1.200 6.400-3.700 9c-2.500-2.600-3.700-5.600-3.700-9S9.500 5.600 12 3z',
  linkedin: 'M5 9v10M5 5v.01M10 19v-6a3.500 3.500 0 017 0v6M10 9v10',
  x: 'M4 4l16 16M20 4L4 20',
  instagram: 'M7 3h10a4 4 0 014 4v10a4 4 0 01-4 4H7a4 4 0 01-4-4V7a4 4 0 014-4zM12 16a4 4 0 100-8 4 4 0 000 8zM17.500 6.500v.01',
  youtube: 'M4 6h16a1 1 0 011 1v10a1 1 0 01-1 1H4a1 1 0 01-1-1V7a1 1 0 011-1zM10 9.500v5l4.500-2.500z',
}
const share = async () => {
  const url = window.location.href.split(/[?#]/)[0]!
  if (navigator.share) { await navigator.share({ title: name.value ?? '', url }).catch(() => {}); return }
  await navigator.clipboard?.writeText(url).catch(() => {})
  void toastSuccess(t('common.copied'))
}
</script>

<template>
  <header class="border-b border-border bg-surface">
    <div class="container-x py-7 md:py-10">
      <nav class="crumbs mb-5 flex flex-wrap items-center gap-2 text-sm text-muted" :aria-label="$t('news.breadcrumb')"><template v-for="(c, i) in crumbs" :key="i"><span v-if="i" aria-hidden="true">/</span><NuxtLink v-if="c.to" :to="$localePath(c.to)" class="hover:text-ink">{{ c.label }}</NuxtLink><span v-else aria-current="page">{{ c.label }}</span></template></nav>
      <div class="flex flex-col gap-5 md:flex-row md:items-start">
        <ListingLogo v-if="startup || item.logo_url" :src="item.logo_url" :name="name" :size="88" />
        <ListingCategoryIcon v-else :category="item.category?.key" size="lg" />
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <h1 class="font-display text-3xl font-bold leading-[1.45] text-ink md:text-4xl">{{ name ?? $t('directory.hiddenName') }}</h1>
            <ListingDealChip v-if="item.status" :status="item.status" />
            <StateChip v-else-if="item.is_raising" tone="ok" icon="trend">{{ $t('directory.raisingNow') }}</StateChip>
          </div>
          <p v-if="other && other !== name" class="text-muted" :lang="locale === 'ar' ? 'en' : 'ar'" :dir="locale === 'ar' ? 'ltr' : 'rtl'" :class="locale === 'ar' ? 'text-right' : 'text-left'">{{ other }}</p>
          <p v-if="item.tagline" class="mt-2 max-w-3xl text-lg text-text">{{ item.tagline }}</p>
          <ul class="facts">
            <li v-if="item.category"><NuxtLink :to="$localePath(`/opportunities/${item.category.slug}`)" class="tap hover:text-accent-text hover:underline underline-offset-4">{{ item.category.label }}</NuxtLink></li>
            <li v-for="f in facts" :key="f">{{ f }}</li>
          </ul>
          <p v-if="item.early_access || item.partners_only" class="mt-3 flex flex-wrap gap-2"><StateChip v-if="item.early_access" tone="wait" icon="star">{{ $t('directory.earlyAccess') }}</StateChip><StateChip v-if="item.partners_only" tone="off" icon="shield">{{ $t('directory.partnersOnly') }}</StateChip></p>
        </div>
        <div class="flex shrink-0 flex-col gap-3 md:items-end">
          <ListingEvaluationBadge :value="item.evaluation" align="end" />
          <div class="flex flex-wrap items-center gap-2">
            <ListingSaveButton :item="item" kind="save" :text="!startup" />
            <ListingSaveButton v-if="startup" :item="item" kind="follow" text />
            <button v-if="$btn('listing.share')" type="button" class="round kbd-focus" :aria-label="$t('directory.share')" :data-tip="$t('directory.share')" @click="share"><UiIcon name="M18 8a3 3 0 100-6 3 3 0 000 6zM6 15a3 3 0 100-6 3 3 0 000 6zM18 22a3 3 0 100-6 3 3 0 000 6zM8.600 13.500l6.800 4M15.400 6.500l-6.800 4" /></button>
          </div>
          <ul v-if="links.length" class="flex gap-1">
            <li v-for="[k, url] in links" :key="k"><a :href="url" target="_blank" rel="noopener nofollow" class="round round--flat kbd-focus" :aria-label="$t(`directory.links.${k}`)" :data-tip="$t(`directory.links.${k}`)"><UiIcon :name="ICONS[k] ?? ICONS.website!" /></a></li>
          </ul>
        </div>
      </div>
      <InlineAlert v-if="item.stale" tone="warning" class="mt-6">{{ $t('directory.stale') }}</InlineAlert>
    </div>
  </header>
</template>

<style scoped>
.facts { margin-top: 16px; display: flex; flex-wrap: wrap; row-gap: 6px; color: rgb(var(--c-text)); }
.facts li:not(:last-child)::after { content: ''; display: inline-block; width: 1px; height: 0.85em; margin-inline: 0.75em; vertical-align: -0.08em; background: currentColor; opacity: 0.35; }
.round { display: inline-flex; align-items: center; justify-content: center; width: 44px; height: 44px; border-radius: 999px; border: 1px solid rgb(var(--c-border)); color: rgb(var(--c-muted)); background: rgb(var(--c-surface)); }
.round:hover { color: rgb(var(--c-teal-700)); border-color: rgba(var(--accent-rgb), 0.8); }
.round--flat { border-color: transparent; }
</style>
