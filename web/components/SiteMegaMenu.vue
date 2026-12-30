<script setup lang="ts">
/**
 * «فرص الأثر»: a panel as wide as the page. Each category is a photograph that says what it holds, with its open count
 * once there are any; above them the way to all opportunities, below them the way to submit one.
 */
import type { ResolvedNavLink } from '~/composables/useSiteNavigation'
import type { OpportunitySummary } from '~/types/directory'

const props = defineProps<{ link: ResolvedNavLink, open: boolean }>()
const api = useApi()
const { t, te } = useI18n()
const { callRequest } = usePlatformContact()
const summary = ref<OpportunitySummary | null>(null)
const loaded = ref(false)
watch(() => props.open, (v) => {
  if (!v || loaded.value) return
  loaded.value = true
  api.get<{ data: OpportunitySummary }>('/directory/opportunities/summary').then((r) => { summary.value = r.data }).catch(() => { loaded.value = false })
}, { immediate: true })
const hub = computed(() => props.link.children[0] ?? { to: props.link.to, label: props.link.label, key: null, external: false, children: [] })
const cards = computed(() => props.link.children.slice(1).map((c) => {
  const row = summary.value?.categories.find((s) => c.to.endsWith(`/${s.slug}`))
  const key = c.key?.startsWith('cat_') ? c.key.slice(4) : row?.key ?? null
  const text = key ? `directory.category.${key}.text` : ''
  return { ...c, category: key, photo: (key && CATEGORY_PHOTOS[key]) || 'planning' as const, text: text && te(text) ? t(text) : '', count: row?.open_count ?? 0 }
}))
</script>

<template>
  <div class="mega" :class="open && 'mega--open'">
    <div class="mega__head">
      <p class="mega__lead">{{ $t('directory.opportunities.lead') }}</p>
      <NuxtLink :to="$localePath(hub.to)" class="site-btn site-btn--outline kbd-focus">{{ hub.label }}<span v-if="summary?.open_count" class="num mega__n">{{ summary.open_count }}</span></NuxtLink>
    </div>
    <ul class="mega__cards">
      <li v-for="(c, i) in cards" :key="c.to" :style="{ '--i': i }">
        <NuxtLink :to="c.external ? c.to : $localePath(c.to)" :target="c.external ? '_blank' : undefined" class="mega__card kbd-focus">
          <span class="mega__photo"><SitePhoto :name="c.photo" alt="" sizes="300px" /></span>
          <span class="mega__name">{{ c.label }}</span>
          <span v-if="c.text" class="mega__text">{{ c.text }}</span>
          <span v-if="c.count" class="mega__count num">{{ $t('directory.openCount', { n: c.count }, c.count) }}</span>
        </NuxtLink>
      </li>
    </ul>
    <p v-if="$btn('header.menu_owner') || (callRequest && $btn('header.menu_call'))" class="mega__foot"><span>{{ $t('directory.opportunities.ctaTitle') }}</span><NuxtLink v-if="$btn('header.menu_owner')" :to="$localePath('/auth/register?type=opportunity_owner')" class="kbd-focus">{{ $t('directory.opportunities.cta') }}</NuxtLink><NuxtLink v-if="callRequest && $btn('header.menu_call')" :to="$localePath('/request-call')" class="kbd-focus">{{ $t('nav.requestCall') }}</NuxtLink></p>
  </div>
</template>

<style scoped>
.mega { padding: 24px 24px 0; }
.mega__head { display: flex; align-items: center; justify-content: space-between; gap: 24px; margin-bottom: 20px; }
.mega__lead { max-width: 44em; font: 500 var(--fs-body)/1.75 var(--fb); color: var(--t2); }
.mega__head .site-btn { flex: none; gap: 8px; }
.mega__n { color: var(--accent-text); }
.mega__cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 20px; }
.mega__card { display: block; height: 100%; border-radius: 16px; }
.mega__photo { display: block; aspect-ratio: 16 / 10; overflow: hidden; border-radius: 16px; background: var(--bg-footer); }
.mega__photo :deep(img) { transition: transform 900ms cubic-bezier(0.22, 1, 0.36, 1); }
.mega__name { display: block; margin-top: 14px; font: 700 17px/1.6 var(--fd); color: var(--fg); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; transition: color 200ms; }
.mega__text { display: -webkit-box; margin-top: 2px; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; font: 400 14px/1.75 var(--fb); color: var(--t2); }
.mega__count { display: block; margin-top: 6px; font: 600 14px/1.6 var(--fb); color: var(--accent-text); }
.mega__card:hover .mega__photo :deep(img) { transform: scale(1.06); }
.mega__card:hover .mega__name { color: var(--accent-text); }
.mega__foot { display: flex; flex-wrap: wrap; align-items: center; gap: 0 22px; margin: 20px -24px 0; padding: 6px 24px; border-top: 1px solid rgba(var(--fg-rgb), 0.1); font: 400 14.5px/1.7 var(--fb); color: var(--t2); }
.mega__foot a { display: inline-flex; align-items: center; min-height: 44px; font-weight: 600; color: var(--accent-text); }
.mega__foot a:hover { text-decoration: underline; text-underline-offset: 5px; }
.mega--open .mega__cards > li { animation: rise-in 520ms cubic-bezier(0.22, 1, 0.36, 1) both; animation-delay: calc(var(--i) * 55ms); }
@media (max-width: 1279px) { .mega__name { font-size: 15.5px; } }
@media (prefers-reduced-motion: reduce) { .mega--open .mega__cards > li { animation: none; } .mega__photo :deep(img) { transition: none; } }
</style>
