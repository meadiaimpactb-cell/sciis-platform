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
