/**
 * What FormField and FormAlert need from the form around them. Kept out of useZodForm.ts, which brings zod and the phone
 * library: a page that only shows a field must not download them.
 */
import type { InjectionKey, Ref } from 'vue'

export interface ZodFormContext {
  validateField: (name: string) => Promise<void>
  has: (name: string) => boolean
  /** Form-level message (429 rate limit) shown by `<FormAlert />`. */
  formError: Readonly<Ref<string | null>>
  /** `<FormAlert />` instances mounted for the form(s) of this component; 0 → the message falls back to a toast. */
  alerts: Ref<number>
}

export const ZOD_FORM_KEY: InjectionKey<ZodFormContext> = Symbol('sciis-zod-form')
