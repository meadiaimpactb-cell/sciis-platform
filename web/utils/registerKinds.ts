/** The four sign-up types of the council's specification, and where the older register links now land. */
export type RegisterKind = 'investor_partner' | 'investor_affiliate' | 'startup' | 'opportunity_owner'
export type AccountKind = 'individual' | 'family_office' | 'company'

export const REGISTER_KINDS: { kind: RegisterKind, icon: string }[] = [
  { kind: 'investor_partner', icon: 'shield' },
  { kind: 'investor_affiliate', icon: 'users' },
  { kind: 'startup', icon: 'rocket' },
  { kind: 'opportunity_owner', icon: 'layers' },
]

const LEGACY: Record<string, { kind: RegisterKind, accountKind?: AccountKind }> = {
  investor_individual: { kind: 'investor_affiliate', accountKind: 'individual' },
  investor_institutional: { kind: 'investor_affiliate', accountKind: 'company' },
  entrepreneur_entity: { kind: 'startup' },
  entrepreneur_individual: { kind: 'startup' },
}

export function kindFromQuery(raw: unknown): { kind: RegisterKind, accountKind?: AccountKind } | null {
  const q = String(Array.isArray(raw) ? raw[0] : raw ?? '')
  if (REGISTER_KINDS.some((k) => k.kind === q)) return { kind: q as RegisterKind }
  return LEGACY[q] ?? null
}

/**
 * Someone already signed in opens a sign-up form (`?type=`): does the form stay open for them? Yes for the council's
 * team, who see the site as a visitor does, and for a member asking for the other kind of account (an investor opening
 * «قدّم فرصتك»). The page tells them so, and sending the form signs them out first. A member asking for the kind they
 * already hold goes to their own workspace instead.
 */
export function signUpOpenFor(who: { isStaff: boolean, isInvestor: boolean }, rawType: unknown): boolean {
  if (who.isStaff) return true
  const asked = kindFromQuery(rawType)
  return !!asked && asked.kind.startsWith('investor') !== who.isInvestor
}
