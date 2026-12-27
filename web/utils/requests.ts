import type { ListingProfile, RequestItem, RequestType, StateTone } from '~/types/directory'

/** API tones (success, warning …) → tones of <StateChip>. */
export const chipTone = (tone?: string | null): StateTone => (({ success: 'ok', warning: 'wait', danger: 'bad', neutral: 'off' }) as Record<string, StateTone>)[tone ?? ''] ?? 'off'

/** Text key of a request: an opportunity shares a memo and takes meetings, a startup a deck and pitches. */
export const requestKey = (type: RequestItem['type'], listing?: 'startup' | 'opportunity' | null): string => (listing === 'opportunity' && type !== 'interest' ? `${type}Opp` : type)

/** The request buttons of a profile that show: those the council keeps on, and always a request already sent. */
export const shownActions = (actions: ListingProfile['actions'], on: (key: `listing.${RequestType}` | 'listing.join') => boolean) => (actions.enabled ? actions.items.filter((a) => a.state === 'open' || (a.state !== 'hidden' && on(`listing.${a.type}`))) : [])

/** States each kind of request goes through, in order; an ended request stops at the step it reached. */
const FLOW: Record<RequestItem['type'], string[]> = {
  deck: ['submitted', 'awaiting_startup', 'accepted', 'completed'],
  pitch: ['submitted', 'in_review', 'awaiting_startup', 'scheduled', 'completed'],
  interest: ['submitted', 'awaiting_startup', 'accepted'],
}
export interface RequestStep { key: string, state: 'done' | 'now' | 'next' | 'stopped' }
export function requestSteps(r: Pick<RequestItem, 'type' | 'status' | 'timeline'>): RequestStep[] {
  const reviewed = r.timeline.some((e) => e.event === 'in_review') || r.status === 'in_review'
  const keys = FLOW[r.type].filter((k) => k !== 'in_review' || reviewed)
  const stopped = ['rejected', 'declined', 'expired', 'cancelled', 'no_show'].includes(r.status)
  if (stopped) {
    const reached = Math.max(0, ...r.timeline.map((e) => keys.indexOf(e.event)))
    return [...keys.slice(0, reached + 1).map((key): RequestStep => ({ key, state: 'done' })), { key: r.status, state: 'stopped' }]
  }
  const now = Math.max(0, keys.indexOf(r.status))
  const last = now === keys.length - 1
  return keys.map((key, i): RequestStep => ({ key, state: i < now || (i === now && last) ? 'done' : i === now ? 'now' : 'next' }))
}
