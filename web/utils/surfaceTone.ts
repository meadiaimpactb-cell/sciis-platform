/**
 * Colours of what stands on a background somebody picked: the words, the small print, the lines and the links are worked
 * out from it, so that they stay readable (WCAG AA, 4.5:1) whatever the colour is. Used by «نافذة الانضمام».
 */
type Rgb = [number, number, number]

const WHITE: Rgb = [255, 255, 255]
const NAVY: Rgb = [24, 36, 85]
const BLACK: Rgb = [0, 0, 0]
const READABLE = 4.5

export const isHexColor = (v: unknown): v is string => typeof v === 'string' && /^#[0-9a-f]{6}$/i.test(v)

const rgb = (hex: string): Rgb => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16)) as Rgb
const light = (c: Rgb) => {
  const [r, g, b] = c.map((v) => (v / 255 <= 0.04045 ? v / 255 / 12.92 : ((v / 255 + 0.055) / 1.055) ** 2.4)) as Rgb
  return 0.2126 * r + 0.7152 * g + 0.0722 * b
}
const ratio = (a: Rgb, b: Rgb) => { const [x, y] = [light(a), light(b)]; return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05) }
const mix = (a: Rgb, b: Rgb, t: number) => a.map((v, i) => Math.round(v + (b[i]! - v) * t)) as Rgb
/** `from`, moved toward `ink` only as far as it takes to be read on `bg`. */
const readable = (from: Rgb, ink: Rgb, bg: Rgb): Rgb => {
  for (let t = 0; t < 1; t += 0.05) { const c = mix(from, ink, t); if (ratio(c, bg) >= READABLE) return c }
  return ink
}

/** How well two colours are told apart (1 to 21). */
export const contrastOf = (a: string, b: string) => ratio(rgb(a), rgb(b))

export interface SurfaceTone { dark: boolean; vars: Record<string, string> }

/** The theme's channel variables (assets/css/tokens.css) for everything that stands on `background`. */
export function surfaceTone(background: string, accent?: string | null): SurfaceTone {
  const bg = rgb(background)
  let dark = ratio(WHITE, bg) >= ratio(NAVY, bg)
  let ink = dark ? WHITE : NAVY
  // the middle tones, where neither white nor navy is clear enough
  if (ratio(ink, bg) < READABLE) { dark = ratio(WHITE, bg) >= ratio(BLACK, bg); ink = dark ? WHITE : BLACK }
  const link = rgb(isHexColor(accent) ? accent : dark ? '#7FD3C9' : '#277770')
  const vars: Record<string, Rgb> = {
    '--c-surface': bg,
    '--c-ink': ink,
    '--c-text': readable(mix(ink, bg, 0.12), ink, bg),
    '--c-muted': readable(mix(ink, bg, 0.32), ink, bg),
    '--c-border': mix(bg, ink, dark ? 0.2 : 0.14),
    '--c-teal-700': readable(link, ink, bg),
  }
  return { dark, vars: Object.fromEntries(Object.entries(vars).map(([k, v]) => [k, v.join(' ')])) }
}
