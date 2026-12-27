/** One editable text of a public page (PageContentEditor.vue, PageTextField.vue). */
export interface PageTextRow {
  key: string
  kind: 'title' | 'text' | 'button' | 'field' | 'hint' | 'aria' | 'seo' | 'other'
  /** what the text names, when it is the name of a status or type: «حالة الفرصة» */
  of?: string
  /** what the visitor reads, being edited */
  ar: string
  en: string
  /** the platform's own wording */
  was: { ar: string; en: string }
  plural: boolean
}
