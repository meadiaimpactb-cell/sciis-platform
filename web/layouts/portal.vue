<script setup lang="ts">
import { contentLink, type ContentTab } from '~/utils/adminContent'
import { adminMenu, adminMenuLabel, adminMenuTitle, type AdminMenuSaved } from '~/utils/adminMenu'
/** Portal layout (design v5) — a navy sidebar per role (investor / entrepreneur / admin) in titled groups, collapsible on mobile. */
const auth = useAuthStore()
const localePath = useLocalePath()
const route = useRoute()
const { t, locale } = useI18n()
// the council's short name as set in admin → settings
const { shortName } = usePlatformContact()
const open = ref(false)
watch(() => route.path, () => (open.value = false))
// Phones and tablets: the menu opens as a panel under the top bar. The page behind it stays still, Escape closes it,
// and a window widened to the laptop layout drops the open state.
watch(open, (v) => { if (import.meta.client) document.documentElement.classList.toggle('menu-open', v) })
onKeyStroke('Escape', () => { open.value = false })
let wide: MediaQueryList | null = null
const closeWhenWide = () => { if (wide?.matches) open.value = false }
onMounted(() => { wide = window.matchMedia('(min-width: 1024px)'); wide.addEventListener('change', closeWhenWide) })
onBeforeUnmount(() => { wide?.removeEventListener('change', closeWhenWide); document.documentElement.classList.remove('menu-open') })
// ACC-07 — sign out after the configured idle time (settings come with the taxonomy cache).
if (import.meta.client) void useTaxonomyStore().load().catch(() => {})
useIdleLogout()
// One theme for the site and the portals (useSiteTheme); a light / dark choice saved on the account wins over this
// browser's ('system' is also the account default, so it leaves the browser's choice alone).
const siteTheme = useSiteTheme()
onMounted(() => {
  siteTheme.sync()
  watch(() => auth.me?.preferences?.theme, (p) => { if ((p === 'light' || p === 'dark') && p !== siteTheme.pref.value) siteTheme.apply(p) }, { immediate: true })
})

// Staff items are shown by permission (ACC-03), so custom roles see exactly what their permissions allow.
interface Item { to: string; label: string; icon: string; perms?: string[]; tab?: ContentTab | 'all' }
interface Group { key: string; label?: string; items: Item[] }
const icons = PORTAL_ICONS
// MTG-03 — unread record messages (sidebar badge), refreshed on load and at most once a minute while navigating.
const unreadMessages = useMessageUnread()
let unreadAt = 0
// requests for a meeting about a project nobody answered yet (the badge beside «طلبات اللقاءات التعريفية»)
const newMeetings = useProjectMeetingsNew()
const refreshUnread = () => { if (Date.now() - unreadAt > 60_000) { unreadAt = Date.now(); void unreadMessages.refresh(); void newMeetings.refresh() } }
onMounted(refreshUnread)
watch(() => route.path, refreshUnread)
// ACC-08 — organisation accounts (representative + colleagues) get the team page.
const teamItem = computed<Item[]>(() => (auth.me?.organization_access ? [{ to: '/app/team', label: t('portal.nav.team'), icon: 'team' }] : []))

// Staff: the dashboard, then the sections of utils/adminMenu.ts in the order the council gave them (admin → «ترتيب
// القائمة»). While that screen is open, the menu shows what is being arranged there, before it is saved.
const menuDraft = useState<AdminMenuSaved | null | undefined>('admin-menu-draft', () => undefined)
const staffMenu = computed(() => adminMenu(menuDraft.value === undefined ? auth.me?.admin_menu : menuDraft.value))
const groups = computed<Group[]>(() => {
  const allowed = (list: Item[]) => list.filter((i) => !i.perms || auth.canAny(...i.perms))
  if (auth.isStaff) {
    return [
      { key: 'main', items: [{ to: '/app/admin/dashboard', label: t('portal.nav.dashboard'), icon: 'dashboard' }] },
      ...staffMenu.value.map((g) => ({
        key: g.key, label: adminMenuTitle(g, locale.value, t),
        items: allowed(g.items.filter((i) => !i.hidden).map((i) => ({ to: i.to, tab: i.tab, label: adminMenuLabel(i, locale.value, t), icon: i.icon, perms: i.perms }))),
      })),
    ].filter((g) => g.items.length)
  }
  // v5 — the member portals are grouped too, so each part of the journey has its own heading.
  // A startup or an opportunity owner works in its company workspace; the application steps stay one group below.
  const w = auth.me?.workspace
  if (auth.isEntrepreneur && (w === 'startup' || w === 'owner')) {
    const b = `/app/${w}`
    return [
      { key: 'main', items: [{ to: `${b}/dashboard`, label: t('portal.nav.dashboard'), icon: 'dashboard' }] },
      { key: 'profile', label: t('ws.nav.profileGroup'), items: [
        { to: `${b}/profile`, label: t(`ws.nav.profile.${w}`), icon: 'profile' },
        { to: `${b}/documents`, label: t('ws.nav.documents'), icon: 'projects' },
        { to: `${b}/updates`, label: t('ws.nav.updates'), icon: 'events' },
      ] },
      { key: 'engagement', label: t('portal.navGroups.engagement'), items: [
        { to: `${b}/requests`, label: t('ws.nav.requests'), icon: 'interests' },
        { to: `${b}/meetings`, label: t('portal.nav.meetings'), icon: 'meetings' },
        { to: `${b}/insights`, label: t('ws.nav.insights'), icon: 'reports' },
        { to: '/app/messages', label: t('portal.nav.messages'), icon: 'messages' },
        ...teamItem.value,
      ] },
      { key: 'application', label: t('ws.nav.applicationGroup'), items: [
        { to: '/app/entrepreneur/dashboard', label: t('ws.nav.application'), icon: 'criteria' },
        { to: '/app/entrepreneur/info-requests', label: t('portal.nav.infoRequests'), icon: 'info' },
        { to: '/app/entrepreneur/follow-up', label: t('portal.nav.myFollowUp'), icon: 'impact' },
        { to: '/app/entrepreneur/agreements', label: t('agreements.nav'), icon: 'agreements' },
      ] },
    ]
  }
  if (auth.isEntrepreneur) {
    return [
      { key: 'main', items: [{ to: '/app/entrepreneur/dashboard', label: t('portal.nav.dashboard'), icon: 'dashboard' }] },
      { key: 'projects', label: t('portal.navGroups.projects'), items: [
        { to: '/app/entrepreneur/opportunities/new', label: t('portal.nav.newOpportunity'), icon: 'projects' },
        { to: '/app/entrepreneur/follow-up', label: t('portal.nav.myFollowUp'), icon: 'impact' },
        { to: '/app/entrepreneur/agreements', label: t('agreements.nav'), icon: 'agreements' },
      ] },
      // an older account has not chosen its area yet: creating a profile in either one settles it
      { key: 'directory', label: t('ws.nav.profileGroup'), items: [
        { to: '/app/startup/profile', label: t('ws.nav.profile.startup'), icon: 'profile' },
        { to: '/app/owner/profile', label: t('ws.nav.profile.owner'), icon: 'profile' },
      ] },
      { key: 'engagement', label: t('portal.navGroups.engagement'), items: [
        { to: '/app/entrepreneur/access-requests', label: t('portal.nav.accessRequests'), icon: 'access' },
        { to: '/app/entrepreneur/info-requests', label: t('portal.nav.infoRequests'), icon: 'info' },
        { to: '/app/entrepreneur/meetings', label: t('portal.nav.meetings'), icon: 'meetings' },
        { to: '/app/messages', label: t('portal.nav.messages'), icon: 'messages' },
        ...teamItem.value,
      ] },
    ]
  }
  return [
    { key: 'main', items: [{ to: '/app/investor/dashboard', label: t('portal.nav.dashboard'), icon: 'dashboard' }] },
    { key: 'discover', label: t('portal.navGroups.discover'), items: [
      { to: '/app/investor/matches', label: t('iw.nav.matches'), icon: 'nominations' },
      { to: '/app/investor/saved', label: t('portal.nav.saved'), icon: 'saved' },
      { to: '/app/investor/nominations', label: t('portal.nav.nominations'), icon: 'criteria' },
    ] },
    { key: 'engagement', label: t('portal.navGroups.engagement'), items: [
      { to: '/app/investor/requests', label: t('iw.nav.requests'), icon: 'interests' },
      { to: '/app/investor/meetings', label: t('portal.nav.meetings'), icon: 'meetings' },
      { to: '/app/investor/network', label: t('iw.nav.network'), icon: 'users' },
      { to: '/app/investor/events', label: t('iw.nav.events'), icon: 'events' },
      { to: '/app/messages', label: t('portal.nav.messages'), icon: 'messages' },
      { to: '/app/investor/interests', label: t('portal.nav.interests'), icon: 'access' },
      { to: '/app/investor/info-requests', label: t('portal.nav.infoRequests'), icon: 'info' },
    ] },
    { key: 'investments', label: t('portal.navGroups.investments'), items: [
      { to: '/app/investor/impact', label: t('iw.nav.impact'), icon: 'impact' },
      { to: '/app/investor/portfolio', label: t('portal.nav.portfolio'), icon: 'reports' },
      { to: '/app/investor/agreements', label: t('agreements.nav'), icon: 'agreements' },
    ] },
    { key: 'account', label: t('iw.nav.accountGroup'), items: [
      { to: '/app/investor/profile', label: t('portal.nav.profile'), icon: 'profile' },
      { to: '/app/investor/settings', label: t('iw.nav.settings'), icon: 'settings' },
      ...teamItem.value,
    ] },
  ]
})
/** Link of an item: the content editors are tabs of /app/admin/content (`?tab=menus` …). */
const itemLink = (it: Item) => localePath(it.tab && it.tab !== 'all' ? contentLink(it.tab) : it.to)
const portalTitle = computed(() => (auth.isStaff ? t('portal.admin') : auth.me?.workspace === 'startup' || auth.me?.workspace === 'owner' ? t(`ws.portal.${auth.me.workspace}`) : auth.isEntrepreneur ? t('portal.entrepreneur') : t('portal.investor')))
const isActive = (to: string) => route.path === localePath(to) || route.path.startsWith(localePath(to) + '/')
const itemActive = (it: Item) => {
  if (!it.tab) return isActive(it.to)
  if (route.path !== localePath(it.to)) return false
  const tab = String(route.query.tab ?? '')
  // «كل المحتوى» stays lit on the hub and on the sections that have no item of their own (stories, partners …)
  return it.tab === 'all' ? !groups.value.some((g) => g.items.some((i) => i.tab === tab)) : tab === it.tab
}
// a long menu scrolls: keep the open page's item in view
const navEl = ref<HTMLElement | null>(null)
const revealActive = () => nextTick(() => navEl.value?.querySelector<HTMLElement>('[aria-current="page"]')?.scrollIntoView({ block: 'nearest' }))
onMounted(revealActive)
watch(() => route.fullPath, revealActive)
// v5 — the page banner (PageHeader) shows the icon of the open page's menu item
const shield = 'M12 3l8 3v6c0 5-3.5 8.5-8 9-4.5-.5-8-4-8-9V6l8-3zM9 12l2 2 4-4'
const sectionIcon = computed(() => {
  if (isActive('/app/account')) return icons.profile
  if (isActive('/app/security')) return shield
  if (isActive('/app/admin/menu')) return icons.arrange
  const items = groups.value.flatMap((g) => g.items)
  const hit = items.find((it) => it.tab && itemActive(it)) ?? [...items].filter((it) => !it.tab && isActive(it.to)).sort((a, b) => b.to.length - a.to.length)[0]
  return hit ? icons[hit.icon] : icons.dashboard
})
provide('portal-section-icon', sectionIcon)
const { label: enumLabel } = useEnumLabel()
const roleLabel = computed(() => (auth.isStaff ? auth.roles.map((r) => enumLabel('role', r)).join('، ') : enumLabel('userType', auth.me?.type)))

</script>

<template>
  <div class="min-h-screen bg-bg lg:grid print:!block print:bg-white lg:grid-cols-[272px_minmax(0,1fr)]">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:start-2 focus:z-50 bg-surface text-ink px-3 py-2 rounded-lg shadow">{{ $t('app.skipToContent') }}</a>

    <!-- sidebar — v5: a navy brand panel in both themes (a dark island: the tokens inside read the dark set) -->
    <aside id="portal-sidebar" data-theme="dark" class="portal-side print:hidden text-ink flex-col overflow-hidden lg:sticky lg:top-0 lg:flex" :class="open ? 'flex max-lg:fixed max-lg:inset-x-0 max-lg:top-16 max-lg:bottom-0 max-lg:z-40' : 'hidden'" :aria-label="$t('nav.portalNavigation')">
      <div class="hidden lg:block relative">
        <DemoBanner />
        <NuxtLink :to="localePath('/')" class="flex items-center gap-3 px-5 h-[4.5rem] border-b border-white/10 kbd-focus">
          <BrandLogo variant="mark" size="sm" />
          <span class="flex flex-col leading-tight"><span class="font-display text-[1.0625rem] font-bold text-white">{{ shortName }}</span><span class="text-xs font-medium text-accent-text">{{ portalTitle }}</span></span>
        </NuxtLink>
      </div>
      <div class="relative mx-3 mt-3 mb-1 px-2.5 py-3 flex items-center gap-3">
        <NuxtLink :to="localePath('/app/account')" class="shrink-0 rounded-full kbd-focus" :data-tip="$t('topbar.profile')"><span class="sr-only">{{ $t('topbar.profile') }}</span><UserAvatar :name="auth.me?.name" :src="auth.me?.avatar_url" size="md" /></NuxtLink>
        <div class="min-w-0">
          <p class="font-semibold text-white truncate">{{ auth.me?.name }}</p>
          <p class="text-xs text-t3 truncate">{{ roleLabel }}</p>
          <AppBadge v-if="auth.isInvestor && auth.me?.membership" kind="membership" :value="auth.me.membership.status" :soft="false" class="mt-1.5" />
        </div>
      </div>
      <nav ref="navEl" class="relative flex-1 min-h-0 overflow-y-auto portal-side__scroll px-3 py-3 space-y-4">
        <div v-for="g in groups" :key="g.key" class="space-y-1" role="group" :aria-labelledby="g.label ? `nav-group-${g.key}` : undefined">
          <p v-if="g.label" :id="`nav-group-${g.key}`" class="px-3 pb-1 text-sm font-medium text-t3">{{ g.label }}</p>
          <NuxtLink v-for="it in g.items" :key="`${it.to}|${it.tab ?? ''}`" :to="itemLink(it)" class="group relative flex items-center gap-3 rounded-xl px-2.5 py-2 text-sm transition kbd-focus" :class="itemActive(it) ? 'bg-white/[0.11] text-white font-semibold' : 'text-white/80 hover:bg-white/[0.07] hover:text-white'" :aria-current="itemActive(it) ? 'page' : undefined">
            <span class="flex h-8 w-7 shrink-0 items-center justify-center" :class="itemActive(it) ? 'text-accent-text' : 'text-white/70'" aria-hidden="true">
              <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path :d="icons[it.icon]" /></svg>
            </span>
            <span class="min-w-0 truncate">{{ it.label }}</span>
            <span v-if="it.icon === 'messages' && unreadMessages.count.value" class="ms-auto min-w-5 h-5 px-1.5 rounded-full bg-sand text-[#2a1c05] text-xs font-bold flex items-center justify-center num" :aria-label="$t('collab.messages.unreadCount', { n: unreadMessages.count.value })">{{ unreadMessages.count.value > 99 ? '99+' : unreadMessages.count.value }}</span>
            <span v-else-if="it.icon === 'project-meetings' && newMeetings.count.value" class="ms-auto min-w-5 h-5 px-1.5 rounded-full bg-sand text-[#2a1c05] text-xs font-bold flex items-center justify-center num" :aria-label="$t('projectMeetings.newCount', newMeetings.count.value)">{{ newMeetings.count.value > 99 ? '99+' : newMeetings.count.value }}</span>
          </NuxtLink>
        </div>
      </nav>
      <div class="relative px-3 py-3 border-t border-white/10 space-y-1">
        <NuxtLink v-if="auth.isStaff && auth.canAny('settings.manage')" :to="localePath('/app/admin/menu')" class="group flex items-center gap-3 rounded-xl px-2.5 py-1.5 text-sm transition kbd-focus" :class="isActive('/app/admin/menu') ? 'bg-white/[0.11] text-white font-semibold' : 'text-white/80 hover:bg-white/[0.07] hover:text-white'" :aria-current="isActive('/app/admin/menu') ? 'page' : undefined">
          <span class="flex h-8 w-7 shrink-0 items-center justify-center" :class="isActive('/app/admin/menu') ? 'text-accent-text' : 'text-white/70'" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path :d="icons.arrange" /></svg></span>{{ $t('portal.nav.menuOrder') }}
        </NuxtLink>
        <NuxtLink :to="localePath('/app/account')" class="group flex items-center gap-3 rounded-xl px-2.5 py-1.5 text-sm transition kbd-focus" :class="isActive('/app/account') ? 'bg-white/[0.11] text-white font-semibold' : 'text-white/80 hover:bg-white/[0.07] hover:text-white'" :aria-current="isActive('/app/account') ? 'page' : undefined">
          <span class="flex h-8 w-7 shrink-0 items-center justify-center" :class="isActive('/app/account') ? 'text-accent-text' : 'text-white/70'" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path :d="icons.profile" /></svg></span>{{ $t('topbar.profile') }}
        </NuxtLink>
        <NuxtLink :to="localePath('/app/security')" class="group flex items-center gap-3 rounded-xl px-2.5 py-1.5 text-sm transition kbd-focus" :class="isActive('/app/security') ? 'bg-white/[0.11] text-white font-semibold' : 'text-white/80 hover:bg-white/[0.07] hover:text-white'" :aria-current="isActive('/app/security') ? 'page' : undefined">
          <span class="flex h-8 w-7 shrink-0 items-center justify-center" :class="isActive('/app/security') ? 'text-accent-text' : 'text-white/70'" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path :d="shield" /></svg></span>{{ $t('portal.nav.security') }}
          <span v-if="auth.me && !auth.me.two_factor_enabled" class="ms-auto h-2 w-2 rounded-full bg-sand" :title="$t('security.off')" aria-hidden="true" />
        </NuxtLink>
      </div>
    </aside>

    <!-- UX-04 — the header sits outside <main>, so the skip link lands on the page content -->
    <div class="min-w-0">
      <DemoBanner class="lg:hidden" />
      <PortalTopbar class="print:hidden" :portal-title="portalTitle" :role-label="roleLabel" :menu-open="open" @toggle-menu="open = !open" />
      <main id="main" tabindex="-1" class="container-x py-6 lg:py-8 max-w-8xl focus:outline-none">
        <slot />
      </main>
    </div>
    <AppTabBar class="print:hidden" />
  </div>
</template>
