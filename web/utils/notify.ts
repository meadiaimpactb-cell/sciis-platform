/**
 * Central notification & confirmation layer — the ONLY place that talks to SweetAlert2.
 * Screens and components import these functions (or `useToast()`, which delegates here); never `Swal` directly.
 *
 * Visual contract (design v5, look in assets/css/main.css → "SweetAlert2 skin"):
 *  - toasts: top-centre (direction-neutral), 360–480 px (full width minus 24 px on phones), a coloured icon disc, a
 *    bold title and an optional second line, the type colour on the inline-start edge and a progress bar;
 *    success / info 4 s · warning 6 s · error 8 s, a close ×, the timer paused on hover;
 *  - one toast at a time: a new one replaces the previous one, and waits while a confirmation dialog is open
 *    (SweetAlert shows a single popup, so firing a toast would otherwise close the dialog);
 *  - confirmation dialogs carry a tone — `danger` (red: delete, reject, revoke …), `warning` (amber: close, cancel,
 *    withdraw …) or `primary` (teal: approve, publish, send …) — shown by the icon, the top stripe and the button;
 *  - "confirm → done": the success / error message that follows a confirmed dialog within a few seconds is shown as
 *    a centred SweetAlert result (animated tick, or the error with an OK button) instead of a corner toast, so a
 *    decision always ends with a clear "it worked / it did not";
 *  - `role="alert"` with `aria-live` assertive for errors, polite otherwise.
 *
 * Wording: past tense, names the item («تم تحديث الفرصة»), one short line, shown only after the server confirmed.
 * SweetAlert2 (+ its CSS) is loaded lazily on first use, keeping it out of the entry bundle.
 */
import type { SweetAlertIcon } from 'sweetalert2'
import { parseApiError } from '~/utils/apiError'

type ToastKind = Extract<SweetAlertIcon, 'success' | 'error' | 'warning' | 'info'>
export type ConfirmTone = 'danger' | 'warning' | 'primary'
const DURATION: Record<ToastKind, number> = { success: 4000, info: 4000, warning: 6000, error: 8000 }
/** A result message this soon after a confirmed dialog is shown as the dialog's outcome (centred). */
const OUTCOME_WINDOW_MS = 8000

type SwalModule = typeof import('sweetalert2')['default']
let swalPromise: Promise<SwalModule> | null = null
/** Resolves when the open confirmation dialog closes (toasts queue behind it). */
let dialogOpen: Promise<unknown> | null = null
/** When the last dialog was confirmed (0 = none pending). */
let confirmedAt = 0

function loadSwal(): Promise<SwalModule> {
  swalPromise ??= Promise.all([import('sweetalert2'), import('sweetalert2/dist/sweetalert2.min.css')]).then(([m]) => m.default, (e: unknown) => { swalPromise = null; throw e }) // a failed download is tried again next time
  return swalPromise
}

/** Loads the dialogs ahead of time, for screens that must still be able to warn after the connection drops. */
export const warmDialogs = () => { void loadSwal().catch(() => {}) }

function isRtl(): boolean {
  if (typeof document === 'undefined') return true
  return (document.documentElement.getAttribute('dir') ?? 'rtl') === 'rtl'
}

/** Translate with the app's i18n when available (call-time, so the current locale is used). */
function tr(key: string, fallback: string, params?: Record<string, unknown>): string {
  try {
    const i18n = useNuxtApp().$i18n as { t: (k: string, p?: Record<string, unknown>) => string; te: (k: string) => boolean }
    return i18n.te(key) ? i18n.t(key, params ?? {}) : fallback
  } catch {
    return fallback
  }
}

/** Centred outcome of a confirmed decision: an animated tick (auto-closes) or the error with an OK button. */
async function outcome(kind: ToastKind, title: string, text?: string): Promise<void> {
  const Swal = await loadSwal()
  const ok = kind === 'success' || kind === 'info'
  void Swal.fire({
    icon: kind,
    title,
    text: text || undefined,
    target: 'body',
    showConfirmButton: !ok,
    confirmButtonText: tr('notify.ok', 'حسنًا'),
    timer: ok ? 1900 : undefined,
    timerProgressBar: ok,
    customClass: { container: 'sciis-swal-layer', popup: `sciis-dialog sciis-dialog--result sciis-dialog--${kind}` },
    didOpen: (el) => {
      el.setAttribute('dir', isRtl() ? 'rtl' : 'ltr')
      el.setAttribute('role', 'alert')
      el.setAttribute('aria-live', ok ? 'polite' : 'assertive')
    },
  })
}

/** Shows the toast and resolves once it is on screen (not when it closes), so callers can `await` it freely. */
async function fire(kind: ToastKind, title: string, text?: string): Promise<void> {
  if (typeof window === 'undefined' || !title) return
  const Swal = await loadSwal()
  while (dialogOpen) await dialogOpen
  if (confirmedAt && Date.now() - confirmedAt < OUTCOME_WINDOW_MS && kind !== 'info') {
    confirmedAt = 0
    return outcome(kind, title, text)
  }
  void Swal.fire({
    toast: true,
    icon: kind,
    title,
    text: text || undefined,
    position: 'top',
    target: 'body',
    showConfirmButton: false,
    showCloseButton: true,
    closeButtonAriaLabel: tr('notify.close', 'إغلاق'),
    timer: DURATION[kind],
    timerProgressBar: true,
    showClass: { popup: 'sciis-toast-in', icon: 'swal2-icon-show' },
    hideClass: { popup: 'sciis-toast-out' },
    customClass: { container: 'sciis-swal-layer', popup: `sciis-toast sciis-toast--${kind}`, title: 'sciis-toast__title', htmlContainer: 'sciis-toast__text' },
    didOpen: (el) => {
      el.setAttribute('dir', isRtl() ? 'rtl' : 'ltr')
      el.setAttribute('role', 'alert')
      el.setAttribute('aria-live', kind === 'error' ? 'assertive' : 'polite')
      el.addEventListener('mouseenter', Swal.stopTimer)
      el.addEventListener('mouseleave', Swal.resumeTimer)
    },
  })
}

export const toastSuccess = (title: string, text?: string) => fire('success', title, text)
export const toastError = (title: string, text?: string) => fire('error', title, text)
export const toastWarning = (title: string, text?: string) => fire('warning', title, text)
export const toastInfo = (title: string, text?: string) => fire('info', title, text)

/**
 * Error toast for an API failure outside a form (row actions, buttons): 429 → `notify.tooMany`, a 422 → its first
 * field message, anything else → the mapped server / network message (`parseApiError`).
 */
export function toastApiError(e: unknown) {
  const p = parseApiError(e)
  if (p.status === 429) return toastError(tr('notify.tooMany', p.message))
  return toastError(Object.values(p.errors)[0] ?? p.message)
}

const TONE_ICON: Record<ConfirmTone, SweetAlertIcon> = { danger: 'warning', warning: 'warning', primary: 'question' }

/**
 * Confirmation dialog — decisions that need explicit consent (delete, cancel, irreversible actions).
 * Always name the item in `text`. `tone`: danger (red) for destructive actions, warning (amber) for closing /
 * cancelling, primary (teal, the default) for approvals and sends.
 */
export async function confirmDialog(title: string, text = '', confirmText?: string, tone: ConfirmTone = 'primary'): Promise<boolean> {
  if (typeof window === 'undefined') return false
  const Swal = await loadSwal()
  const result = Swal.fire({
    icon: TONE_ICON[tone],
    title,
    text,
    target: 'body',
    showCancelButton: true,
    confirmButtonText: confirmText ?? tr('notify.confirm', 'تأكيد'),
    cancelButtonText: tr('notify.cancel', 'إلغاء'),
    // swal2 renders [confirm, cancel] in DOM order and the dialog itself is `dir=rtl` in Arabic, so the natural order
    // already puts confirm on the right (reading start); only LTR needs reversing to keep confirm on the right.
    reverseButtons: !isRtl(),
    focusCancel: true,
    // buttons styled from the theme tokens (main.css), not swal2's inline colours
    customClass: { container: 'sciis-swal-layer', popup: `sciis-dialog sciis-dialog--${tone}` },
    didOpen: (el) => el.setAttribute('dir', isRtl() ? 'rtl' : 'ltr'),
  })
  // swal2 returns a thenable, not a native Promise (no .catch/.finally).
  const pending = Promise.resolve(result).catch(() => undefined).finally(() => {
    if (dialogOpen === pending) dialogOpen = null
  })
  dialogOpen = pending
  const confirmed = (await result).isConfirmed
  confirmedAt = confirmed ? Date.now() : 0
  return confirmed
}

/** Destructive confirmation (delete, reject, revoke): red icon, stripe and button. */
export const confirmDanger = (title: string, text = '', confirmText?: string) => confirmDialog(title, text, confirmText, 'danger')

/**
 * A milestone worth a moment (an application submitted, an account created): a centred success popup with the
 * animated tick and an OK button. Resolves when it closes.
 */
export async function successDialog(title: string, text = '', confirmText?: string): Promise<void> {
  if (typeof window === 'undefined') return
  const Swal = await loadSwal()
  while (dialogOpen) await dialogOpen
  await Swal.fire({
    icon: 'success',
    title,
    text: text || undefined,
    target: 'body',
    confirmButtonText: confirmText ?? tr('notify.ok', 'حسنًا'),
    customClass: { container: 'sciis-swal-layer', popup: 'sciis-dialog sciis-dialog--result sciis-dialog--success' },
    didOpen: (el) => el.setAttribute('dir', isRtl() ? 'rtl' : 'ltr'),
  })
}
