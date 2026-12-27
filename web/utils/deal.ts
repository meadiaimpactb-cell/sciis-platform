/** Where an opportunity stands (API: App\Enums\DealStatus). `closing_soon` is computed from the closing date. */
import type { DealStatus } from '~/types/directory'

/** What the council can choose, in the order an opportunity lives through them. */
export const DEAL_CHOICES = ['coming_soon', 'open', 'negotiating', 'paused', 'funded', 'closed', 'cancelled'] as const satisfies DealStatus[]

const LOOK: Record<DealStatus, { tone: 'ok' | 'wait' | 'bad' | 'off', icon: string }> = {
  coming_soon: { tone: 'wait', icon: 'calendar' },
  open: { tone: 'ok', icon: 'checkCircle' },
  closing_soon: { tone: 'wait', icon: 'clock' },
  negotiating: { tone: 'wait', icon: 'message' },
  paused: { tone: 'off', icon: 'M9 6v12M15 6v12' },
  funded: { tone: 'ok', icon: 'flag' },
  closed: { tone: 'off', icon: 'lock' },
  cancelled: { tone: 'bad', icon: 'xCircle' },
}
export const dealTone = (s: string) => (LOOK[s as DealStatus] ?? LOOK.closed).tone
export const dealIcon = (s: string) => (LOOK[s as DealStatus] ?? LOOK.closed).icon

/** Only an open opportunity takes investor requests; a startup has no such status. */
export const dealTakes = (status?: { key: string } | null): boolean => !status || status.key === 'open' || status.key === 'closing_soon'
