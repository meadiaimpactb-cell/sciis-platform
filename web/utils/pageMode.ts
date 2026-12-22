/**
 * Page modes (tokens.css). Every page opens in the light mode: the council asked (2026-12-22) for light as the default
 * everywhere, so the night palette «مساء الرياض» appears only when a visitor chooses it with the theme switch, and on the
 * pieces that are night by design in both themes (home banner, closing band, footer, the sign-in side panel: they
 * carry data-theme="dark" themselves). Until then the introduction pages, membership and sign-in opened at night.
 * The mechanism stays: a page listed in NIGHT opens at night for visitors who have not chosen a theme.
 */
const NIGHT = null as RegExp | null
export const isNightPage = (path: string) => !!NIGHT && NIGHT.test(path)
