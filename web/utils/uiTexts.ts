/**
 * CMS — text overrides: any text of the platform (a locale key such as `nav.about`) can be replaced in Arabic and/or
 * English from admin → content → «النصوص» (UiTextsEditor.vue). They are stored on the `ui-texts` page as meta.texts
 * (a list of { key, ar, en, plural }) and merged over the locale files by plugins/ui-texts.ts, so headings, buttons,
 * messages, quiz questions, glossary terms … change without a deploy. An empty value keeps the original text; a text
 * the council emptied on purpose is named in `off`, the languages in which it shows nothing.
 */
export interface UiTextEntry {
  key: string
  ar?: string | null
  en?: string | null
  /** the languages in which the council emptied the text: the site prints nothing there */
  off?: ('ar' | 'en')[]
  /** the original is a plural list ("… | … | …"): the pipes stay meaningful */
  plural?: boolean
}

export const UI_TEXT_KEY_RE = /^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)*$/
export const UI_TEXT_LIMITS = { entries: 4000, value: 5000 } as const

/**
 * Admin text → vue-i18n message. `{name}` placeholders keep working; every other brace, `@` (linked messages) and,
 * unless the text is a plural list, `|` are made literal, so an e-mail address or a stray brace can't break a page.
 */
export function toMessage(text: string, plural = false): string {
  return text.replace(/\{(\w+)\}|[{}@|]/g, (m: string, name?: string) => (name || (m === '|' && plural) ? m : `{'${m}'}`))
}

/** The locale file's own spelling of a literal sign, `{'@'}`, as a person writes it: the opposite of `toMessage`. */
export const fromMessage = (message: string): string => message.replace(/\{'([^']*)'\}/g, '$1')

/** Figures from the settings inside a text: `[[days:sla_review]]` (utils/settingTokens.ts). */
export const figuresOf = (text: string) => [...new Set(text.match(/\[\[[a-z_]+:[a-z_]+\]\]/g) ?? [])]

/** What the original fills in by itself (a name, a figure from the settings) and the new text no longer has. */
export const lostIn = (original: string, text: string) => (text.trim()
  ? [...placeholdersOf(original).map((p) => `{${p}}`), ...figuresOf(original)].filter((x) => !text.includes(x))
  : [])

/** Arabic text for searching: without diacritics, and one spelling for the letters people write in several ways. */
export const foldText = (s: string) => s.toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')

/** Placeholders a text uses ({n}, {name} …) — the editor warns when an override drops one of the original's. */
export const placeholdersOf = (text: string) => [...new Set([...text.matchAll(/\{(\w+)\}/g)].map((m) => m[1]))]

/** Nested message object of one language for vue-i18n's mergeLocaleMessage. */
export function uiTextMessages(entries: UiTextEntry[], lang: 'ar' | 'en', exists: (key: string) => boolean = () => true) {
  const out: Record<string, unknown> = {}
  for (const e of entries) {
    const gone = uiTextOff(e, lang)
    const value = gone ? '' : (lang === 'en' ? e.en : e.ar)?.trim()
    if ((!value && !gone) || !UI_TEXT_KEY_RE.test(e.key) || !exists(e.key)) continue
    const parts = e.key.split('.')
    let node: Record<string, unknown> = out
    let ok = true
    for (const p of parts.slice(0, -1)) {
      const next = node[p] ?? (node[p] = {})
      if (typeof next !== 'object') { ok = false; break }
      node = next as Record<string, unknown>
    }
    if (ok) node[parts[parts.length - 1]] = toMessage(value ?? '', !!e.plural)
  }
  return out
}

/** The council emptied this text in this language. Names of statuses and questions of a test are never emptied. */
export const uiTextOff = (e: UiTextEntry | undefined, lang: 'ar' | 'en'): boolean => !!e && Array.isArray(e.off) && e.off.includes(lang) && uiTextRemovable(e.key)

/** A text that may be taken off the site: not a name the API gives nor a part of a readiness test. */
export const uiTextRemovable = (key: string): boolean => !/^(names|enums|quiz)\./.test(key)

/** Areas of the editor's filter, by the first part of the key. */
export const UI_TEXT_AREAS = {
  site: ['landing', 'home', 'nav', 'footer', 'about', 'impactInvesting', 'forInvestors', 'forEntrepreneurs', 'contact', 'news', 'events', 'legal', 'faq', 'join', 'tools', 'stories', 'partners', 'resources', 'glossary', 'help', 'photos', 'app', 'names', 'intro', 'membership', 'directory', 'homeDir', 'portfolio', 'requestCall', 'closing'],
  // the readiness-test question banks (utils/assessments.ts — not in the locale files)
  quiz: ['quiz'],
  auth: ['auth', 'account', 'security'],
  investor: ['investor'],
  entrepreneur: ['entrepreneur', 'followUp', 'agreements'],
  admin: ['admin', 'portal', 'topbar', 'collab'],
} as const
export type UiTextArea = keyof typeof UI_TEXT_AREAS | 'general'
export const uiTextArea = (key: string): UiTextArea => {
  const top = key.split('.')[0]
  for (const [area, tops] of Object.entries(UI_TEXT_AREAS)) if ((tops as readonly string[]).includes(top)) return area as UiTextArea
  return 'general'
}
