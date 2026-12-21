/**
 * UX — the plain-language glossary (texts in the locales: glossary.terms.<key>.{term, def, example}), grouped as the
 * /glossary page shows it. Term.vue and HelpTip.vue explain any of these keys in place through the shared tooltip.
 */
export const GLOSSARY_GROUPS = {
  basics: ['impact', 'impactInvesting', 'patientCapital', 'beneficiaries', 'sdgs', 'vision2030'],
  measure: ['indicator', 'baseline', 'target', 'currentReading', 'dataSource', 'updateFrequency', 'outputsOutcomes', 'iris'],
  investor: ['membership', 'riskAppetite', 'investmentTypes', 'blendedFinance', 'teaser', 'nda', 'dualConsent', 'dueDiligence'],
  figures: ['minTicket', 'valuation', 'safe', 'grossMargin', 'runway'],
  project: ['projectStage', 'traction', 'revenueModel', 'scalability', 'evaluation', 'readiness', 'feasibility', 'milestone'],
} as const

export type GlossaryGroup = keyof typeof GLOSSARY_GROUPS
export type GlossaryKey = (typeof GLOSSARY_GROUPS)[GlossaryGroup][number]
