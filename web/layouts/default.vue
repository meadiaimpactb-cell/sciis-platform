<script setup lang="ts">
/**
 * Public layout (design v3): sticky header (SiteHeader), page content, footer with the numbered link groups
 * (SiteFooter); both menus are editable in admin → content → «القوائم» (useSiteNavigation). Header and footer
 * follow the site theme (dark by default, light on request — theme-site.css).
 */
const localePath = useLocalePath()
const route = useRoute()
const join = useJoinChooser()
/** The join chooser is mounted on its first opening (keeps its code out of the initial load). */
const joinMounted = ref(false)
watch(join.isOpen, (v) => { if (v) joinMounted.value = true }, { immediate: true })
const joinWindow = useJoinWindow()
const { data: resources } = usePublicResources()
const { data: stories } = usePublicStories()
const { callRequest } = usePlatformContact()
// CMS — header and footer menus (admin → content → «القوائم»), with the built-in menus as the default
const nav = await useSiteNavigation()
// «قصص الأثر» and «الأدلة والمراجع» are listed only once published content exists
const footerGroups = computed(() => nav.footer.value
  .map((g) => ({ ...g, links: g.links.filter((l) => (l.key === 'stories' ? stories.value.length > 0 : l.key === 'resources' ? resources.value.length > 0 : l.key === 'requestCall' ? callRequest.value : true)) }))
  .filter((g) => g.links.length))
const isHome = computed(() => route.path === localePath('/'))
// admins browsing the site get «تعديل هذه الصفحة» (client-only: the static pages carry no session)
const auth = useAuthStore()
const canEdit = computed(() => auth.isStaff && auth.canAny('settings.manage'))
// The footer comes alive only when the visitor reaches it; until then its markup is the server's, written for the
// page they landed on (the current-page mark on a link, the address behind the language button). A visitor who moves
// on first gets the footer drawn afresh for the new page: adopting the old markup later would leave those two
// pointing at the page they left.
const footerReady = ref(false)
const footerKey = ref(0)
// for the same reason a menu that changed meanwhile waits: the footer takes it when it comes alive or is drawn afresh
const footerShown = shallowRef(footerGroups.value)
watch([footerGroups, footerReady, footerKey], ([, ready, key], [, , drawn]) => { if (ready || key !== drawn) footerShown.value = footerGroups.value })
onMounted(() => watch(() => route.fullPath, () => { if (!footerReady.value) footerKey.value++ }))
</script>

<template>
  <div class="min-h-screen flex flex-col bg-bg" data-copy>
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:start-2 focus:z-50 bg-surface text-ink px-3 py-2 rounded-lg shadow">{{ $t('app.skipToContent') }}</a>
    <SiteHeader :links="nav.header.value" />
    <main id="main" tabindex="-1" class="flex-1 focus:outline-none">
      <slot />
    </main>
    <!-- Not needed for the first paint: the cookie notice activates when the browser is idle, the join chooser loads
         on its first opening, and the footer hydrates when it scrolls into view (its HTML is server-rendered). -->
    <LazyCookieConsent hydrate-on-idle />
    <ClientOnly><LazyAdminEditButton v-if="auth.isStaff" :edit="canEdit" /></ClientOnly>
    <LazyJoinChooserModal v-if="joinMounted" :saved="joinWindow" />
    <LazySiteFooter :key="footerKey" hydrate-on-visible :groups="footerShown" :class="isHome ? '' : 'mt-16'" @ready="footerReady = true" />
    <AppTabBar />
  </div>
</template>
