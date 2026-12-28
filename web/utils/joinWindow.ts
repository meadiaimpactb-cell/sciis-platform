/**
 * «نافذة الانضمام»: how the window that opens from «انضم إلى المجلس» looks. The council sets it in admin → content →
 * «نافذة الانضمام» (JoinWindowEditor.vue): the colour of each part, the order, icon and colour of the three cards. It is
 * kept on the CMS page `join-window` (meta.window); an empty colour follows the site's own, light or dark. The words of
 * the window are platform texts (`join.*`) and what shows in it are site buttons (`join.*`, utils/siteButtons.ts).
 */
import type { SiteButtonKey } from '~/utils/siteButtons'
import { isHexColor, surfaceTone } from '~/utils/surfaceTone'

export const JOIN_PARTS = ['header', 'body', 'card', 'footer'] as const
export type JoinPart = (typeof JOIN_PARTS)[number]
export type JoinColors = Record<JoinPart | 'accent', string | null>
export type JoinCardKey = 'investor' | 'startup' | 'owner'
/** `icon`: a name of utils/uiIcons.ts, or `none`. `color`: this card's own background, instead of the cards' common one. */
export interface JoinCardLook { key: JoinCardKey; icon: string; color: string | null }
export interface JoinWindowLook { colors: JoinColors; cards: JoinCardLook[]; /** the line under the title */ intro: boolean }

/** The three paths: their icon when nothing was chosen, the switch of the card and of its second link. */
export const JOIN_CARDS: Record<JoinCardKey, { icon: string; button: SiteButtonKey; more: SiteButtonKey }> = {
  investor: { icon: 'users', button: 'join.investor', more: 'join.investor_more' },
  startup: { icon: 'rocket', button: 'join.startup', more: 'join.startup_more' },
  owner: { icon: 'layers', button: 'join.owner', more: 'join.owner_more' },
}
export const JOIN_CARD_KEYS = Object.keys(JOIN_CARDS) as JoinCardKey[]
export const NO_ICON = 'none'

/** What the window shows for a saved look, whatever is missing or no longer known in it. */
export function joinLook(saved: unknown): JoinWindowLook {
  const from = (saved && typeof saved === 'object' ? saved : {}) as { colors?: Record<string, unknown> | null; cards?: Partial<JoinCardLook>[] | null; intro?: unknown }
  const color = (v: unknown) => (isHexColor(v) ? v.toUpperCase() : null)
  const kept = (Array.isArray(from.cards) ? from.cards : []).filter((c, i, all) => !!c && !!c.key && c.key in JOIN_CARDS && all.findIndex((x) => x?.key === c.key) === i)
  const cards = [...kept, ...JOIN_CARD_KEYS.filter((k) => !kept.some((c) => c.key === k)).map((key): Partial<JoinCardLook> => ({ key }))]
  return {
    colors: Object.fromEntries([...JOIN_PARTS, 'accent' as const].map((p) => [p, color(from.colors?.[p])])) as JoinColors,
    cards: cards.map((c) => ({ key: c.key!, icon: typeof c.icon === 'string' && (c.icon === NO_ICON || c.icon in UI_ICONS) ? c.icon : JOIN_CARDS[c.key!].icon, color: color(c.color) })),
    intro: from.intro !== false,
  }
}

/** Attributes of a part: the palette it follows and, with a colour of its own, everything that has to go with it. */
export interface JoinSurface { 'data-theme': 'light' | 'dark'; style?: Record<string, string> }
/** The site's own window background, light and dark (tokens.css, --c-surface). */
const OWN = { light: '#FFFFFF', dark: '#202D66' } as const

export function joinSurface(color: string | null, accent: string | null, night: boolean): JoinSurface {
  const theme = night ? 'dark' : 'light'
  if (color) {
    const tone = surfaceTone(color, accent)
    return { 'data-theme': tone.dark ? 'dark' : 'light', style: { ...tone.vars, background: color, color: 'rgb(var(--c-text))' } }
  }
  return accent ? { 'data-theme': theme, style: { '--c-teal-700': surfaceTone(OWN[theme], accent).vars['--c-teal-700']! } } : { 'data-theme': theme }
}
