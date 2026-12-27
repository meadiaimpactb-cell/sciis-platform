<script setup lang="ts">
/**
 * Admin → content → «الأزرار»: every button of the public site by page, each with a shown / hidden switch
 * (utils/siteButtons.ts). «يفتح صفحة» gathers all the buttons that open one page, so they can be hidden together.
 * `?page=for-startups` and `?to=/startups` open the screen already narrowed (page editor, menus editor).
 */
import type { ContentItem } from '~/types/api'
import { ALL_SITE_BUTTONS, SITE_BUTTON_PAGES, SITE_BUTTON_TARGETS, buttonTarget, type SiteButtonDef } from '~/utils/siteButtons'
import { toastApiError, toastSuccess } from '~/utils/notify'

const { t, locale } = useI18n()
const api = useApi()
const route = useRoute()
const localePath = useLocalePath()
const { saved, load: loadSaved, save: store } = useSiteButtonsAdmin()
const loading = ref(true)
const failed = ref(false)
const saving = ref(false)
const hidden = ref(new Set<string>())
/** The texts the council wrote for the buttons of the home page (admin → «محتوى الصفحات»). */
const home = ref<ContentItem | null>(null)

const load = async () => {
  loading.value = true
  failed.value = false
  try {
    const [, h] = await Promise.all([loadSaved(), api.get<{ data: ContentItem[] }>('/admin/content/pages', { slug: 'home' }).then((r) => r.data.find((p) => p.slug === 'home') ?? null).catch(() => null)])
    home.value = h
    hidden.value = new Set(saved.value)
  } catch (e) { failed.value = true; void toastApiError(e) } finally { loading.value = false }
}
onMounted(load)

const asked = (v: unknown, ok: (s: string) => boolean) => (typeof v === 'string' && ok(v) ? v : '')
const isPage = (s: string) => SITE_BUTTON_PAGES.some((p) => p.key === s)
const page = ref(asked(route.query.page, isPage))
const target = ref(asked(route.query.to, (s) => s in SITE_BUTTON_TARGETS))
const state = ref<'' | 'shown' | 'hidden'>('')
const q = ref('')
watch(() => route.query, (n) => { if (n.tab === 'buttons') { page.value = asked(n.page, isPage) || page.value; target.value = asked(n.to, (s) => s in SITE_BUTTON_TARGETS) || target.value } })

const name = (b: SiteButtonDef) => {
  const own = b.cms ? (home.value?.meta?.sections?.[b.cms[1]]?.[locale.value === 'en' ? 'en' : 'ar'] as string | undefined) : undefined
  return (typeof own === 'string' && own.trim()) || t(b.label)
}
const targetName = (b: SiteButtonDef) => { const k = SITE_BUTTON_TARGETS[buttonTarget(b.to)]; return k ? t(k) : '' }
const plain = (s: string) => s.toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
const groups = computed(() => {
  const term = plain(q.value.trim())
  return SITE_BUTTON_PAGES.filter((p) => !page.value || p.key === page.value).map((p) => ({
    ...p,
    off: p.buttons.filter((b) => hidden.value.has(b.key)).length,
    shown: p.buttons.filter((b) => (!target.value || buttonTarget(b.to) === target.value)
      && (!state.value || (state.value === 'hidden') === hidden.value.has(b.key))
      && (!term || plain(`${name(b)} ${t(p.title)} ${targetName(b)}`).includes(term))),
  })).filter((p) => p.shown.length)
})
const visible = computed(() => groups.value.flatMap((g) => g.shown))
const narrowed = computed(() => !!(page.value || target.value || q.value.trim()))
const set = (keys: string[], show: boolean) => {
  const next = new Set(hidden.value)
  keys.forEach((k) => (show ? next.delete(k) : next.add(k)))
  hidden.value = next
}
const changes = computed(() => ALL_SITE_BUTTONS.filter((b) => hidden.value.has(b.key) !== saved.value.includes(b.key)).length)
const clear = () => { page.value = ''; target.value = ''; state.value = ''; q.value = '' }
const save = async () => {
  saving.value = true
  try {
    await store(hidden.value)
    hidden.value = new Set(saved.value)
    toastSuccess(t('notify.updated', { item: t('admin.content.tabs.buttons') }))
  } catch (e) { void toastApiError(e) } finally { saving.value = false }
}
</script>

<template>
  <div class="space-y-5">
    <div v-if="loading" class="space-y-3" aria-busy="true"><span v-for="i in 4" :key="i" class="skeleton block h-20 rounded-2xl" /></div>
    <EmptyState v-else-if="failed" icon="alert" :title="$t('directory.error.title')"><AppButton @click="load">{{ $t('common.tryAgain') }}</AppButton></EmptyState>
    <template v-else>
      <InlineAlert tone="info">{{ $t('admin.content.buttons.tip') }}</InlineAlert>
      <div class="card grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-4">
        <label class="min-w-0"><span class="label">{{ $t('common.search') }}</span><input v-model="q" type="search" class="input" :placeholder="$t('admin.content.buttons.search')"></label>
        <label class="min-w-0"><span class="label">{{ $t('admin.content.buttons.page') }}</span>
          <select v-model="page" class="input"><option value="">{{ $t('admin.content.buttons.allPages') }}</option><option v-for="p in SITE_BUTTON_PAGES" :key="p.key" :value="p.key">{{ $t(p.title) }}</option></select></label>
        <label class="min-w-0"><span class="label">{{ $t('admin.content.buttons.opens') }}</span>
          <select v-model="target" class="input"><option value="">{{ $t('admin.content.buttons.anyTarget') }}</option><option v-for="(k, to) in SITE_BUTTON_TARGETS" :key="to" :value="to">{{ $t(k) }}</option></select></label>
        <label class="min-w-0"><span class="label">{{ $t('common.status') }}</span>
          <select v-model="state" class="input"><option value="">{{ $t('common.all') }}</option><option value="shown">{{ $t('admin.content.buttons.shown') }}</option><option value="hidden">{{ $t('admin.content.buttons.hidden') }}</option></select></label>
        <div v-if="narrowed && visible.length" class="flex flex-wrap items-center gap-2 sm:col-span-2 xl:col-span-4">
          <span class="me-2 text-sm text-muted">{{ $t('admin.content.buttons.found', { n: visible.length }, visible.length) }}</span>
          <AppButton size="sm" variant="secondary" @click="set(visible.map((b) => b.key), false)">{{ $t('admin.content.buttons.hideAll') }}</AppButton>
          <AppButton size="sm" variant="secondary" @click="set(visible.map((b) => b.key), true)">{{ $t('admin.content.buttons.showAll') }}</AppButton>
          <AppButton size="sm" variant="ghost" @click="clear">{{ $t('admin.content.buttons.clear') }}</AppButton>
        </div>
      </div>

      <EmptyState v-if="!groups.length" icon="search" :title="$t('common.noResults')"><AppButton variant="secondary" @click="clear">{{ $t('admin.content.buttons.clear') }}</AppButton></EmptyState>
      <section v-for="g in groups" :key="g.key" class="card overflow-hidden" :aria-labelledby="`sb-${g.key}`">
        <header class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-border px-5 py-4">
          <h2 :id="`sb-${g.key}`" class="card-title">{{ $t(g.title) }}</h2>
          <span class="flex items-center gap-4 text-sm"><span v-if="g.off" class="text-muted">{{ $t('admin.content.buttons.offCount', { n: g.off }, g.off) }}</span><NuxtLink v-if="g.path" :to="localePath(g.path)" target="_blank" class="link tap">{{ $t('admin.content.buttons.openPage') }}</NuxtLink></span>
        </header>
        <ul class="divide-y divide-border">
          <li v-for="b in g.shown" :key="b.key">
            <label class="flex min-h-[60px] cursor-pointer items-center gap-4 px-5 py-3 hover:bg-ink/[0.03]">
              <span class="min-w-0 flex-1">
                <span class="block font-semibold" :class="hidden.has(b.key) ? 'text-muted line-through decoration-1' : 'text-ink'">{{ name(b) }}</span>
                <span class="block text-sm leading-6 text-muted">{{ $t(`admin.content.buttons.place.${b.place}`) }}<template v-if="targetName(b)"><i class="sep" aria-hidden="true" />{{ $t('admin.content.buttons.opensPage', { v: targetName(b) }) }}</template></span>
                <span v-if="b.warn && hidden.has(b.key)" class="block text-sm leading-6 text-danger">{{ $t(b.warn) }}</span>
              </span>
              <span class="flex shrink-0 items-center gap-2 text-sm" :class="hidden.has(b.key) ? 'text-muted' : 'text-ink'">{{ $t(hidden.has(b.key) ? 'admin.content.buttons.hidden' : 'admin.content.buttons.shown') }}<input type="checkbox" class="h-5 w-5 rounded accent-accent" :name="b.key" :checked="!hidden.has(b.key)" :aria-label="`${name(b)}: ${$t('admin.content.menus.visible')}`" @change="set([b.key], ($event.target as HTMLInputElement).checked)"></span>
            </label>
          </li>
        </ul>
      </section>

      <div class="sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-surface p-3 ps-5 shadow-card">
        <p class="text-sm" :class="changes ? 'font-semibold text-ink' : 'text-muted'" role="status">{{ changes ? $t('admin.content.buttons.unsaved', { n: changes }, changes) : $t('admin.content.buttons.allSaved') }}</p>
        <span class="flex gap-2"><AppButton v-if="changes" variant="ghost" @click="hidden = new Set(saved)">{{ $t('common.cancel') }}</AppButton><AppButton :disabled="!changes" :loading="saving" @click="save">{{ $t('common.save') }}</AppButton></span>
      </div>
    </template>
  </div>
</template>
