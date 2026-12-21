/**
 * What the visitor chose or typed before signing up — carried to the sign-up form and the investment profile so nothing
 * is asked twice. Kept in this browser tab only; cleared once used or when the tab closes.
 */
export interface LookingFor { category?: string, region?: string, stage?: string }
export interface Applicant { name?: string, org_name?: string, phone?: string, email?: string }

const store = <T>(key: string) => ({
  read: (): T | null => { try { return JSON.parse(sessionStorage.getItem(key) ?? 'null') as T | null } catch { return null } },
  keep: (v: T) => { try { sessionStorage.setItem(key, JSON.stringify(v)) } catch { /* private mode: the forms simply start empty */ } },
  clear: () => { try { sessionStorage.removeItem(key) } catch { /* nothing was kept */ } },
})
export const useLookingFor = () => store<LookingFor>('sciis_looking_for')
export const useApplicant = () => store<Applicant>('sciis_applicant')
