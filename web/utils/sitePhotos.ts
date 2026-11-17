/**
 * BRD-03 / UX v4 — the platform's default photographs (public/images/photos, WebP at 800 and 1600 px, sources in
 * docs/PHOTO-CREDITS.md). Pages show these until the CMS supplies its own (admin → content → page photo).
 * `pos` is the focal point for object-position when a frame crops the photo.
 */
export const SITE_PHOTOS = {
  'riyadh-golden': { w: 1600, h: 1066, pos: '42% 50%' },
  'riyadh-dusk': { w: 1600, h: 1262, pos: '50% 55%' },
  'riyadh-aerial': { w: 1600, h: 1066, pos: '50% 50%' },
  'riyadh-faisaliah': { w: 1600, h: 1066, pos: '62% 50%' },
  'riyadh-night': { w: 1600, h: 1200, pos: '50% 50%' },
  partnership: { w: 1600, h: 1066, pos: '55% 50%' },
  agreement: { w: 1600, h: 1067, pos: '50% 50%' },
  entrepreneur: { w: 1600, h: 900, pos: '62% 40%' },
  'entrepreneur-woman': { w: 1600, h: 1066, pos: '68% 50%' },
  planning: { w: 1600, h: 1066, pos: '40% 50%' },
  'impact-solar': { w: 1600, h: 1066, pos: '50% 60%' },
  'impact-education': { w: 1600, h: 1066, pos: '45% 50%' },
  'impact-livelihood': { w: 1000, h: 1503, pos: '50% 45%' },
  'impact-health': { w: 1600, h: 900, pos: '35% 40%' },
  'events-venue': { w: 1600, h: 1200, pos: '50% 60%' },
} as const

export type SitePhotoName = keyof typeof SITE_PHOTOS

/** Default photo of each public page's hero (replaced by the page photo uploaded in admin → content → page photos). */
export const PAGE_PHOTOS = {
  home: 'riyadh-golden',
  about: 'riyadh-faisaliah',
  'impact-investing': 'impact-solar',
  'for-investors': 'partnership',
  'for-entrepreneurs': 'entrepreneur-woman',
  news: 'riyadh-aerial',
  events: 'events-venue',
  stories: 'impact-livelihood',
  resources: 'impact-education',
  tools: 'planning',
  faq: 'riyadh-dusk',
  contact: 'riyadh-night',
  glossary: 'agreement',
} as const satisfies Record<string, SitePhotoName>

/**
 * Sector imagery for cards that have no photo of their own (opportunity cards): a photo of the sector, by the sector
 * taxonomy key; anything unmapped falls back to the planning photo. The card's sector chip names the sector.
 */
const SECTOR_PHOTOS: Record<string, SitePhotoName> = {
  education: 'impact-education', youth: 'impact-education',
  health: 'impact-health', elderly: 'impact-health', disability: 'impact-health', sports: 'impact-health',
  employment: 'entrepreneur', digital_inclusion: 'entrepreneur',
  women_empowerment: 'entrepreneur-woman', family_wellbeing: 'entrepreneur-woman',
  financial_inclusion: 'agreement', nonprofit_capacity: 'planning',
  food_security: 'impact-livelihood', culture_heritage: 'impact-livelihood',
  environment: 'impact-solar', water_energy: 'impact-solar', circular_economy: 'impact-solar',
  housing: 'riyadh-aerial', transport_mobility: 'riyadh-aerial',
}
export const sectorPhoto = (key?: string | null): SitePhotoName => (key && SECTOR_PHOTOS[key]) || 'planning'

export const sitePhotoSrc = (name: SitePhotoName, size: 800 | 1600 = 1600) => `/images/photos/${name}-${size}.webp`
export const sitePhotoSrcset = (name: SitePhotoName) => `${sitePhotoSrc(name, 800)} 800w, ${sitePhotoSrc(name, 1600)} ${SITE_PHOTOS[name].w}w`
