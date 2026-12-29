/**
 * Product events of the specification (filter_applied, deck_request_submitted …). They are only queued on
 * `window.dataLayer`, and only after the visitor accepted analytics cookies; no provider is connected yet.
 * Never pass names, e-mails or anything that identifies a person.
 */
export type TrackEvent =
  | 'filter_applied' | 'card_opened' | 'project_opened' | 'project_meeting_requested' | 'profile_tab_viewed' | 'locked_block_cta' | 'save_toggled'
  | 'deck_request_started' | 'deck_request_submitted' | 'pitch_request_started' | 'pitch_request_submitted'
  | 'interest_request_started' | 'interest_request_submitted'
  | 'request_accepted' | 'deck_viewed' | 'meeting_joined' | 'feedback_submitted'

export function useTrack() {
  const consent = useCookieConsent()
  const track = (event: TrackEvent, data: Record<string, string | number | boolean | null | undefined> = {}) => {
    if (import.meta.server) return
    consent.load()
    if (!consent.accepted.value) return
    const w = window as Window & { dataLayer?: unknown[] }
    ;(w.dataLayer ??= []).push({ event, ...data })
  }
  return { track }
}
