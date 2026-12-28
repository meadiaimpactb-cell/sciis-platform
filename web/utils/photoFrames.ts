/**
 * «براويز الصور»: the frame the council puts round the site's photographs, taken from its own mark (a fine straight
 * line, a gap, the photograph inside, and two corners in the mark's colours; assets/css/theme-site.css `.pframe`).
 * Chosen in admin → content → «براويز الصور» (PhotoFramesEditor.vue), kept on the CMS page `photo-frames` (meta.frame;
 * API App\Support\PhotoFrames) and written on <html> by plugins/photo-frames.ts.
 */
export const FRAME_STYLES = ['logo', 'corners', 'line', 'none'] as const
export type FrameStyle = (typeof FRAME_STYLES)[number]

export interface PhotoFrame {
  /** logo = line and two corners, corners = the two corners alone, line = one whole line, none = no frames */
  style: FrameStyle
  /** also round the photographs of cards (fields, companies, stories) */
  cards: boolean
  /** the corners are drawn when a photograph comes onto the screen */
  motion: boolean
}

/** What the site shows until the council chooses otherwise (the same as the API's). */
export const FRAME_DEFAULT: PhotoFrame = { style: 'logo', cards: true, motion: true }

/** The stored choice with only what the site knows. */
export function frameOf(raw: unknown): PhotoFrame {
  const f = (raw && typeof raw === 'object' ? raw : {}) as Record<string, unknown>
  return {
    style: (FRAME_STYLES as readonly unknown[]).includes(f.style) ? (f.style as FrameStyle) : FRAME_DEFAULT.style,
    cards: typeof f.cards === 'boolean' ? f.cards : FRAME_DEFAULT.cards,
    motion: typeof f.motion === 'boolean' ? f.motion : FRAME_DEFAULT.motion,
  }
}

/** What goes on an element so that the photographs inside it are framed this way (the page: <html>). */
export function frameAttrs(frame: PhotoFrame | null): { 'data-frame'?: FrameStyle; 'data-frame-cards'?: ''; 'data-frame-still'?: '' } {
  if (!frame || frame.style === 'none') return {}
  return { 'data-frame': frame.style, ...(frame.cards ? { 'data-frame-cards': '' as const } : {}), ...(frame.motion ? {} : { 'data-frame-still': '' as const }) }
}
