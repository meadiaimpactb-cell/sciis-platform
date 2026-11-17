import type { GlossaryKey } from '~/utils/glossary'

/** Glossary texts for the tooltips: the term, and its definition followed by the example ("… Example: …"). */
export function useGlossary() {
  const { t } = useI18n()
  const term = (k: GlossaryKey) => t(`glossary.terms.${k}.term`)
  const tip = (k: GlossaryKey) => `${t(`glossary.terms.${k}.def`)} ${t('glossary.example')}: ${t(`glossary.terms.${k}.example`)}`
  return { term, tip }
}
