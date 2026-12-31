/**
 * BRD-03 / UX v4 — the platform's default photographs (public/images/photos, WebP at 480, 800 and 1600 px, sources in
 * docs/PHOTO-CREDITS.md). Pages show these until the CMS supplies its own (admin → content → page photo).
 * `pos` is the focal point for object-position when a frame crops the photo.
 */
export const SITE_PHOTOS = {
  'najdi-evening': { w: 1536, h: 1024, pos: '50% 38%' },
  // the same photograph with its cobalt sky calmed to a deep night (only the blues deepened; the lit walls untouched): the home stage
  'najdi-night': { w: 1536, h: 1024, pos: '50% 38%' },
  'riyadh-kingdom': { w: 1920, h: 1317, pos: '50% 74%' },
  'riyadh-golden': { w: 1600, h: 1066, pos: '42% 50%' },
  'riyadh-dusk': { w: 1600, h: 1262, pos: '50% 55%' },
  'riyadh-aerial': { w: 1600, h: 1066, pos: '50% 50%' },
  'riyadh-faisaliah': { w: 1600, h: 1066, pos: '62% 50%' },
  'riyadh-night': { w: 1600, h: 1200, pos: '50% 50%' },
  agreement: { w: 1600, h: 1067, pos: '50% 50%' },
  entrepreneur: { w: 1600, h: 900, pos: '62% 40%' },
  'entrepreneur-woman': { w: 1600, h: 1066, pos: '68% 50%' },
  planning: { w: 1600, h: 1066, pos: '40% 50%' },
  'impact-solar': { w: 1600, h: 1066, pos: '50% 60%' },
  'impact-education': { w: 1600, h: 1066, pos: '45% 50%' },
  'impact-livelihood': { w: 1000, h: 1503, pos: '50% 45%' },
  'impact-health': { w: 1600, h: 900, pos: '35% 40%' },
  'events-venue': { w: 1600, h: 1200, pos: '50% 60%' },
  'heritage-fort': { w: 1600, h: 1068, pos: '30% 50%' },
  'heritage-terrace': { w: 1600, h: 1067, pos: '45% 60%' },
  'riyadh-housing': { w: 1600, h: 900, pos: '45% 50%' },
  'riyadh-street': { w: 1600, h: 1067, pos: '50% 62%' },
  'waqf-mosque': { w: 1600, h: 900, pos: '45% 70%' },
  'palm-walk': { w: 1600, h: 1067, pos: '50% 50%' },
  'palm-farm': { w: 1600, h: 1061, pos: '50% 50%' },
  'oasis-farm': { w: 1600, h: 1067, pos: '50% 45%' },
  'solar-technician': { w: 1600, h: 1067, pos: '50% 40%' },
  'hotel-lobby': { w: 1600, h: 900, pos: '40% 50%' },
  pharmacy: { w: 1600, h: 1067, pos: '30% 50%' },
  recycling: { w: 1600, h: 1200, pos: '50% 50%' },
  loom: { w: 1600, h: 1067, pos: '50% 50%' },
} as const

export type SitePhotoName = keyof typeof SITE_PHOTOS

/** Default photo of each public page's hero (replaced by the page photo uploaded in admin → content → page photos). */
export const PAGE_PHOTOS = {
  home: 'najdi-night',
  about: 'riyadh-faisaliah',
  'impact-investing': 'impact-solar',
  'for-investors': 'riyadh-aerial',
  'for-entrepreneurs': 'entrepreneur-woman',
  news: 'riyadh-aerial',
  stories: 'impact-livelihood',
  resources: 'impact-education',
  tools: 'planning',
  faq: 'riyadh-dusk',
  contact: 'riyadh-night',
  glossary: 'agreement',
  membership: 'riyadh-dusk',
  'for-startups': 'entrepreneur',
  'for-opportunity-owners': 'heritage-fort',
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

/** Photo of an opportunity category (its door on the directory and its page), by category key. */
export const CATEGORY_PHOTOS: Record<string, SitePhotoName> = { real_estate: 'riyadh-housing', waqf: 'waqf-mosque', heritage_tourism: 'heritage-fort', professional: 'hotel-lobby' }

/**
 * Photo of a listing that has not uploaded its own cover. The words of its address say what it is about; then its
 * sector (startups) or category (opportunities), where a listing always keeps the same one of the available photos.
 */
const LISTING_WORDS: [RegExp, SitePhotoName][] = [
  [/housing|residen/, 'riyadh-housing'],
  [/energy|solar/, 'solar-technician'], [/hospitality|hotel/, 'hotel-lobby'], [/farm|harvest|palm|dates/, 'palm-farm'],
  [/pharm|medic|dawa/, 'pharmacy'], [/recycl|tadw/, 'recycling'], [/village|heritage|fort/, 'heritage-fort'], [/school|learn|academy/, 'impact-education'], [/water/, 'oasis-farm'], [/digital|skill|job/, 'entrepreneur'],
]
const LISTING_PHOTOS: Record<string, SitePhotoName[]> = {
  real_estate: ['riyadh-housing', 'riyadh-street'], waqf: ['waqf-mosque', 'palm-walk'],
  heritage_tourism: ['heritage-terrace', 'heritage-fort'], professional: ['entrepreneur', 'planning'],
  health: ['pharmacy', 'impact-health'], food_security: ['palm-farm', 'oasis-farm'], circular_economy: ['recycling'],
  culture_heritage: ['loom'], environment: ['impact-solar'], water_energy: ['solar-technician', 'impact-solar'], housing: ['riyadh-street', 'riyadh-housing'],
}
export const listingPhoto = (l: { slug?: string | null, category?: { key: string } | null, sector?: { key: string } | null }): SitePhotoName => {
  const slug = l.slug ?? ''
  const word = LISTING_WORDS.find(([re]) => re.test(slug))
  if (word) return word[1]
  const key = l.category?.key ?? l.sector?.key ?? ''
  const set = LISTING_PHOTOS[key]
  return set ? set[[...slug].reduce((n, c) => n + c.charCodeAt(0), 0) % set.length]! : sectorPhoto(key)
}

export const sitePhotoSrc = (name: SitePhotoName, size: 480 | 800 | 1600 = 1600) => `/images/photos/${name}-${size}.webp`
export const sitePhotoSrcset = (name: SitePhotoName) => `${sitePhotoSrc(name, 480)} 480w, ${sitePhotoSrc(name, 800)} 800w, ${sitePhotoSrc(name, 1600)} ${SITE_PHOTOS[name].w}w`
