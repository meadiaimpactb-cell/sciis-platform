/**
 * Media centre (news and events): the parts of an article or an event the council shows or hides one by one in admin →
 * content (API: IsMediaPost::DISPLAY). The API already leaves a hidden part out of its public answer; the pages ask
 * here when «hidden» and «not filled in» must look different (a hidden cover leaves no photo at all).
 */
import type { ContentItem } from '~/types/api'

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

export const isPastEvent = (e: ContentItem): boolean => {
  const end = e.ends_at ?? e.starts_at
  return end ? new Date(end).getTime() < Date.now() : !!e.is_past
}

/** Published, waiting for its publishing date, or a draft. */
export const postState = (item: Pick<ContentItem, 'is_published' | 'published_at'>): 'published' | 'scheduled' | 'draft' =>
  !item.is_published ? 'draft' : item.published_at && new Date(item.published_at).getTime() > Date.now() ? 'scheduled' : 'published'
