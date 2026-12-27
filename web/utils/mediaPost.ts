/**
 * Media centre (news and events): the parts of an article or an event the council shows or hides one by one in admin →
 * content (API: IsMediaPost::DISPLAY). The API already leaves a hidden part out of its public answer; the pages ask
 * here when «hidden» and «not filled in» must look different (a hidden cover leaves no photo at all).
 */
import type { ContentImage, ContentItem } from '~/types/api'

export const POST_PARTS = {
  cover: true, date: true, time: true, updated: false, author: true, author_box: true,
  category: true, summary: true, gallery: true, location: true, registration: true,
} as const
export type PostPart = keyof typeof POST_PARTS
export type PostDisplay = Record<PostPart, boolean>

/** The switches that mean something for each kind, in the order of the form. */
export const PARTS_OF: Record<'news' | 'events', PostPart[]> = {
  news: ['cover', 'gallery', 'date', 'updated', 'author', 'author_box', 'category', 'summary'],
  events: ['cover', 'gallery', 'date', 'time', 'location', 'registration', 'author', 'author_box', 'category', 'summary'],
}

export const displayOf = (chosen?: Partial<PostDisplay> | null): PostDisplay => ({ ...POST_PARTS, ...(chosen ?? {}) })
export const postShows = (item: Pick<ContentItem, 'display'>, part: PostPart): boolean => item.display?.[part] ?? POST_PARTS[part]

/** Its public address. Dated items keep their own, so links already shared still open. */
export const postPath = (item: Pick<ContentItem, 'kind' | 'slug'>): string => `/${item.kind === 'events' ? 'events' : 'news'}/${item.slug}`

/** The line under a title: the council's own summary, else the opening of the text. */
export const postLead = (item: ContentItem, max = 180): string => item.summary || cmsExcerpt(item.body ?? item.body_ar, max)

/** An Arabic text on the English page (not translated yet) still reads from right to left. */
export const arabicOn = (locale: string, text?: string | null): { dir?: 'rtl'; lang?: 'ar' } =>
  locale === 'en' && /[؀-ۿ]/.test((text ?? '').slice(0, 400)) ? { dir: 'rtl', lang: 'ar' } : {}

/** A poster taller than wide is shown whole: cut to a wide strip it would lose its words. Its width on the article's page, or null for a photo that fills the frame. */
export const tallCover = (img?: Pick<ContentImage, 'width' | 'height'> | null): string | null => {
  const ratio = img?.width && img.height ? img.width / img.height : 2
  return ratio < 1.25 ? `${Math.min(35, 47.5 * ratio).toFixed(1)}rem` : null
}

/**
 * How wide each card of a list is, so every row is full whatever the number of articles: on a grid of two columns
 * (`two`: 1 or 2) and on one of six (`six`: 2 is a third, 3 a half, 6 the whole row). The wider ones come first. `lead`
 * opens a longer list that already fills its rows with one wide article and two halves.
 */
export const postSpans = (count: number, lead = false): { two: 1 | 2; six: 2 | 3 | 6 }[] => {
  const rest = count % 3
  const open: (2 | 3 | 6)[] = rest === 1 ? [6] : rest === 2 ? [3, 3] : lead && count >= 6 ? [6, 3, 3] : []
  return Array.from({ length: count }, (_, i) => ({ two: i === 0 && count % 2 ? 2 : 1, six: open[i] ?? 2 }))
}

export const isPastEvent = (e: ContentItem): boolean => {
  const end = e.ends_at ?? e.starts_at
  return end ? new Date(end).getTime() < Date.now() : !!e.is_past
}

/** Published, waiting for its publishing date, or a draft. */
export const postState = (item: Pick<ContentItem, 'is_published' | 'published_at'>): 'published' | 'scheduled' | 'draft' =>
  !item.is_published ? 'draft' : item.published_at && new Date(item.published_at).getTime() > Date.now() ? 'scheduled' : 'published'
