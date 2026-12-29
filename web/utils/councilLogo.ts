/**
 * The council's logo is drawn once for each language (the two drawings the council sent on 2026-12-29): the Arabic
 * wordmark stands on Arabic pages and the English one on English pages, never the two together.
 * `navy` is the logo as drawn, for light backgrounds; `white` is the same drawing for the navy bands (words and frame
 * in white, the mark running from teal to white). The images are 144 px tall, made from the full drawings kept beside
 * them in public/brand (logo-ar.png, logo-en.png) with their white edges turned into transparency.
 */
export const COUNCIL_LOGOS = {
  ar: { navy: '/brand/logo-ar.webp', white: '/brand/logo-ar-white.webp', width: 753, height: 144 },
  en: { navy: '/brand/logo-en.webp', white: '/brand/logo-en-white.webp', width: 744, height: 144 },
} as const

/** The logo of a language, measured to stand `height` px tall (the width keeps the drawing's proportions). */
export const councilLogo = (locale: string, height: number) => {
  const logo = COUNCIL_LOGOS[locale === 'en' ? 'en' : 'ar']
  return { navy: logo.navy, white: logo.white, height, width: Math.round((height * logo.width) / logo.height) }
}
