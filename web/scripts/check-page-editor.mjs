/**
 * Every public page must open in the page editor (admin → content → «محتوى الصفحات») with all its texts:
 *   npm run pages:check      (after `nuxi prepare`)
 * Fails when a page file has no entry in utils/pageSections.ts, when «تعديل هذه الصفحة» would open another page's editor,
 * when copy kept in the CMS is not found on its page, or when a page names a text that does not exist.
 */
import { existsSync, readFileSync, readdirSync } from 'node:fs'
import { join, resolve } from 'node:path'
import { createJiti } from 'jiti'

const root = resolve(import.meta.dirname, '..')
const jiti = createJiti(import.meta.url, { alias: { '~': root } })
const { createPageTextScanner, messageLeaves } = await jiti.import(join(root, 'build/pageTexts.ts'))
const { PUBLIC_PAGE_SECTIONS } = await jiti.import(join(root, 'utils/pageSections.ts'))
const { contentEditLink } = await jiti.import(join(root, 'utils/adminContent.ts'))

const errors = []
const read = (f) => readFileSync(join(root, f), 'utf8')
const ar = JSON.parse(read('locales/ar.json'))
const en = messageLeaves(JSON.parse(read('locales/en.json')))

// a page kept out of the editor on purpose: the old address of the events list, and the testers' map of screens
const APART = new Set(['pages/events/index.vue', 'pages/prototype.vue'])
const files = readdirSync(join(root, 'pages'), { recursive: true }).map((f) => `pages/${String(f).replaceAll('\\', '/')}`).filter((f) => f.endsWith('.vue') && !f.startsWith('pages/app/'))
const sources = new Set(PUBLIC_PAGE_SECTIONS.map((p) => p.source))
for (const f of files) if (!sources.has(f) && !APART.has(f)) errors.push(`${f} is not in the page editor (utils/pageSections.ts)`)

const components = {}
for (const m of read('.nuxt/components.d.ts').matchAll(/^export const (\w+): typeof import\(["']\.\.\/(components\/[^"']+\.vue)["']\)/gm)) if (!m[1].startsWith('Lazy')) components[m[1]] = join(root, m[2])
const scanner = createPageTextScanner({ root, components, messages: ar })
let texts = 0
for (const p of PUBLIC_PAGE_SECTIONS) {
  if (!existsSync(join(root, p.source))) { errors.push(`${p.slug}: ${p.source} does not exist`); continue }
  if (!p.perItem && p.area !== 'shared') {
    for (const path of [p.path, p.path === '/' ? '/en' : `/en${p.path}`]) if ((contentEditLink(path).query.page ?? 'home') !== p.slug) errors.push(`«تعديل هذه الصفحة» on ${path} does not open ${p.slug}`)
  }
  const keys = scanner.scan(p).flatMap((g) => g.items.map(([k]) => k))
  texts += keys.length
  if (!keys.length) errors.push(`${p.slug}: no texts found`)
  for (const s of p.sections) if (!keys.includes(`#${s.key}`)) errors.push(`${p.slug}: «${s.label}» (${s.key}) is not on the page`)
  for (const k of keys) if (!k.startsWith('#') && !(k in en)) errors.push(`${p.slug}: ${k} has no English text`)
}
errors.push(...scanner.problems)

if (errors.length) {
  console.error(`✗ page editor: ${errors.length}\n  ${errors.join('\n  ')}`)
  process.exit(1)
}
console.log(`✓ page editor: ${PUBLIC_PAGE_SECTIONS.length} pages, ${texts} texts`)
