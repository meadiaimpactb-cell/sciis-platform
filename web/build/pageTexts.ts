/**
 * Build-time list of the texts each public page shows, read from the page itself: its template and the components it is
 * made of, in the order a visitor meets them. Admin → content → «محتوى الصفحات العامة» (PageContentEditor.vue) offers
 * exactly these for editing, so a text added to a page is there without anybody listing it a second time.
 *
 * A text is a locale key: $t('membership.title'), or a pattern, $t(`membership.how.${step}.title`), which stands for
 * every key of that shape. Copy the page takes from the CMS, text('lead', 'about.lead'), is listed as `#lead`
 * (utils/pageSections.ts). Texts are grouped by the page's own sections, each named by its heading.
 */
import { existsSync, readdirSync, readFileSync } from 'node:fs'
import { join, resolve } from 'node:path'
import { addTemplate, addTypeTemplate, defineNuxtModule, updateTemplates } from '@nuxt/kit'
import type { AttributeNode, DirectiveNode, ElementNode, SimpleExpressionNode, TemplateChildNode } from '@vue/compiler-core'
import { parse } from '@vue/compiler-sfc'
import { PUBLIC_PAGE_SECTIONS, type PublicPageDef } from '../utils/pageSections'

/** What a text is on the page: names it in the editor. */
export type PageTextKind = 'title' | 'text' | 'button' | 'field' | 'hint' | 'aria' | 'seo' | 'other'
/** `title`: the text that heads the section, or the name of a part of the page (`@top`, `@names`, `@seo`, `@common`, PARTS below). */
export interface PageTextGroup { title: string | null; items: [key: string, kind: PageTextKind][] }

type Messages = Record<string, unknown>
type Env = Record<string, string>
type PageOf = Pick<PublicPageDef, 'source' | 'sections' | 'vars' | 'texts' | 'area'>
interface Source { template: { children: TemplateChildNode[] } | null; /** it draws a heading of a section */ heads: boolean; seo: string[]; decls: Map<string, string>; script: string; setup: string }

/** Drawings, controls and parts of the site with an editor of their own: nothing of the page's own copy in them. */
const SKIP_COMPONENTS = new Set(['BrandLogo', 'UiIcon', 'SitePhoto', 'LangSwitch', 'SiteThemeToggle', 'AdminEditButton', 'DemoBanner'])
/** Helpers whose words belong to the whole platform (messages of forms, names of statuses, the glossary's own list). */
const SKIP_MODULES = /^(validation|notify|apiError|useZodForm|useApi|useApiBase|adminContent|pageSections|siteButtons|siteNavigation|useSeo|uiTexts|useEnumLabel|useGlossary|glossary|assessments)\.ts$/
const SKIP_KEYS = /^(validation(?!\.passwordChecks)|errors|notify|enums|a11y)\./
const COMMON_KEYS = /^(common|components|phoneField|help|nav|app|directory\.money)\./
/** … of the frame around the pages, whose own copy the menus and the notices are. */
const COMMON_IN_FRAME = /^(common|components|directory\.money)\./

/** Parts of a page that have no heading of their own; the editor names them (admin.content.page.parts). */
const PARTS: Record<string, string> = {
  ListingFinder: '@finder', ListingFilterBar: '@filters', ListingResults: '@cards', AssessmentQuiz: '@quiz', RequestHub: '@requests', ListingRequestHub: '@requests',
  SiteHeader: '@header', SiteFooter: '@footer', CookieConsent: '@cookies', AppTabBar: '@tabbar',
}

/** `label('opportunityStatus', …)`: the name of a status or type (composables/useEnumLabel.ts), one of `enums.opportunityStatus.*`. */
const NAMED = /(?<![\w.$])(?:label|enumLabel)\('([A-Za-z]+)',/g

const KEY = /^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)+$/
const FROM_CMS = /\b(?:text|list|items)(?:<[^()]*>)?\(\s*(?:'[^']*'|`[^`]*`|[\w.]+)\s*,\s*$/

export function messageLeaves(messages: Messages, prefix = '', out: Record<string, string> = {}): Record<string, string> {
  for (const [k, v] of Object.entries(messages)) {
    if (typeof v === 'string') out[prefix + k] = v
    else if (v && typeof v === 'object' && !Array.isArray(v)) messageLeaves(v as Messages, `${prefix}${k}.`, out)
  }
  return out
}

/** Where the bracket opened just before `from` closes. */
function closing(code: string, from: number, open: string, close: string): number {
  let depth = 1
  let i = from
  for (; i < code.length && depth; i++) depth += code[i] === open ? 1 : code[i] === close ? -1 : 0
  return i
}

/** The value of an expression made of the known values only (`kind === 'terms'`); undefined when it needs anything else. */
function valueOf(code: string, env: Env): string | boolean | undefined {
  const names = code.replace(/'[^']*'/g, '').match(/(?<![\w.])[A-Za-z_$][\w$.]*/g) ?? []
  if (!names.length || names.some((n) => !(n.replace(/^props\./, '') in env)) || /[`;{}[\]]|=(?!=)(?<![=!]=)/.test(code.replace(/===?|!==?/g, ''))) return undefined
  try {
    const v: unknown = new Function('props', ...Object.keys(env), `return (${code})`)(env, ...Object.values(env))
    return typeof v === 'string' || typeof v === 'boolean' ? v : undefined
  } catch { return undefined }
}

/** Every string of a piece of code that may name a text: `a.b.c`, or a pattern with `*` where a template literal has a value. */
export function namesIn(code: string, env: Env = {}): { name: string; cms: boolean }[] {
  const src = code.replace(/\$btn\((?:[^()]|\([^()]*\))*\)/g, '')
  const out: { name: string; cms: boolean }[] = []
  for (let i = 0; i < src.length; i++) {
    const q = src[i]
    if (q === '/' && src[i + 1] === '/' && src[i - 1] !== ':') { i = src.indexOf('\n', i); if (i < 0) break; continue }
    if (q === '/' && src[i + 1] === '*') { i = src.indexOf('*/', i) + 1; if (i < 1) break; continue }
    if (q !== '\'' && q !== '"' && q !== '`') continue
    const cms = FROM_CMS.test(src.slice(Math.max(0, i - 160), i))
    let text = ''
    let j = i + 1
    for (; j < src.length && src[j] !== q; j++) {
      if (src[j] === '\\') { j++; continue }
      if (q === '`' && src[j] === '$' && src[j + 1] === '{') {
        const end = closing(src, j + 2, '{', '}')
        const inner = src.slice(j + 2, end - 1)
        const known = valueOf(inner, env)
        if (known === undefined) out.push(...namesIn(inner, env))
        text += typeof known === 'string' ? known : '*'
        j = end - 1
        continue
      }
      if (q !== '`' && src[j] === '\n') break
      text += src[j]
    }
    i = j
    if (KEY.test(text)) out.push({ name: text, cms })
    else if (/^[A-Za-z0-9_-]+\.[\w.*-]*$/.test(text) && (text.includes('*') || text.endsWith('.'))) out.push({ name: text.endsWith('.') ? `${text}*` : text, cms })
  }
  return out
}

const TOP = /^(?:export )?(?:async )?(?:function|const|let|class) (?:(\w+)|[{[]([^}\]]*)[}\]])/gm
/** The named pieces of a script: what each constant or function is made of. */
function declarations(script: string): Map<string, string> {
  const out = new Map<string, string>()
  const starts = [...script.matchAll(TOP)]
  starts.forEach((m, i) => {
    const code = script.slice(m.index, starts[i + 1]?.index ?? script.length)
    for (const name of m[1] ? [m[1]] : (m[2] ?? '').split(',').map((s) => s.split(':').pop()!.trim()).filter(Boolean)) out.set(name, code)
  })
  return out
}

export interface ScanOptions { root: string; /** component name → file */ components: Record<string, string>; messages: Messages }

export function createPageTextScanner({ root, components, messages }: ScanOptions) {
  const said = messageLeaves(messages)
  const leaves = Object.keys(said)
  const known = new Set(leaves)
  /** patterns that name nothing, and page copy printed past the CMS value of the same text: both are mistakes worth knowing */
  const problems = new Set<string>()
  const files = new Map<string, Source>()

  const read = (file: string): Source => {
    let source = files.get(file)
    if (!source) {
      const { descriptor } = parse(readFileSync(file, 'utf8'), { filename: file, sourceMap: false })
      const setup = [descriptor.script?.content, descriptor.scriptSetup?.content].filter(Boolean).join('\n')
      const seo = [...setup.matchAll(/use(?:Seo|Head)\(/g)].map((m) => setup.slice(m.index, closing(setup, m.index + m[0].length, '(', ')')))
      const script = seo.reduce((code, s) => code.replace(s, ''), setup)
      files.set(file, source = { template: descriptor.template?.ast ?? null, heads: /<h2[\s>]/.test(descriptor.template?.content ?? ''), seo, script, setup, decls: declarations(script) })
    }
    return source
  }

  /** The auto-imported functions and lists by name. */
  const modules = new Map<string, string>()
  for (const dir of ['utils', 'composables']) {
    const at = resolve(root, dir)
    if (!existsSync(at)) continue
    for (const name of readdirSync(at)) if (name.endsWith('.ts') && !SKIP_MODULES.test(name)) for (const [id, code] of declarations(readFileSync(join(at, name), 'utf8'))) modules.set(id, code)
  }

  const shape = (name: string) => new RegExp(`^${name.split('*').map((s) => s.replace(/\./g, '\\.')).join('[A-Za-z0-9_-]+')}$`)
  const expanded = new Map<string, string[]>()
  const expand = (name: string, inTypes = false): string[] => {
    if (known.has(name)) return SKIP_KEYS.test(name) ? [] : [name]
    if (!name.includes('*') || SKIP_KEYS.test(name)) return []
    let found = expanded.get(name)
    if (!found) {
      const like = shape(name)
      expanded.set(name, found = leaves.filter((k) => like.test(k)))
      if (!found.length && !inTypes) problems.add(`no text: ${name}`)
    }
    return found
  }

  const scan = (page: PageOf): PageTextGroup[] => {
    const groups: PageTextGroup[] = []
    const common: PageTextGroup = { title: '@common', items: [] }
    const search: PageTextGroup = { title: '@seo', items: [] }
    const names: PageTextGroup = { title: '@names', items: [] }
    const seen = new Set<string>()
    let group: PageTextGroup | null = null
    const add = (key: string, kind: PageTextKind) => {
      if (seen.has(key) || (key in said && !/\p{L}/u.test(said[key]))) return // a sign («، », «%») is no text
      seen.add(key)
      if (kind === 'seo') return void search.items.push([key, kind])
      if ((page.area === 'shared' ? COMMON_IN_FRAME : COMMON_KEYS).test(key)) return void common.items.push([key, kind])
      if (!group) groups.push(group = { title: null, items: [] })
      if (kind === 'title' && !group.title) group.title = key
      group.items.push([key, kind])
    }
    const addAll = (code: string, kind: PageTextKind, env: Env, helper = false) => {
      for (const { name, cms } of namesIn(code, env)) {
        const like = name.includes('*') && page.sections.length ? shape(name) : null
        const own = page.sections.filter((s) => (like ? like.test(s.i18nKey) : s.i18nKey === name))
        if (own.length) {
          for (const s of own) {
            if (cms) add(`#${s.key}`, kind)
            else if (kind !== 'seo') problems.add(`${page.source}: ${s.i18nKey} is shown without its CMS value (#${s.key})`)
          }
          continue
        }
        for (const k of expand(name, helper)) add(k, kind) // a helper's types may hold patterns that are not texts
      }
      if (!helper) for (const [, g] of code.matchAll(NAMED)) for (const k of leaves) if (k.startsWith(`enums.${g}.`) && !seen.has(k)) { seen.add(k); names.items.push([k, 'other']) }
    }

    const usedModules = new Set<string>()
    const stack: string[] = []
    const file = (path: string, props: Env, slot: (() => void) | null) => {
      if (stack.includes(path)) return
      stack.push(path)
      const { template, seo, script, setup, decls } = read(path)
      const env: Env = { ...props }
      for (const [, name, code] of setup.matchAll(/^const (\w+) = (.+)$/gm)) {
        const v = valueOf(code.replace(/ as const/g, '').replace(/\s*\/\/.*$/, ''), env)
        if (typeof v === 'string') env[name] = v
      }
      const usedHere = new Set<string>()
      /** The texts of an expression, then those of whatever it refers to. */
      const code = (source: string, kind: PageTextKind, helper = false) => {
        addAll(source, kind, env, helper)
        for (const [id] of source.replace(/'[^'\n]*'/g, '\'\'').matchAll(/(?<![\w.$])[A-Za-z_]\w*/g)) {
          const own = decls.get(id)
          if (own !== undefined) { if (!usedHere.has(id)) { usedHere.add(id); code(own, kind, helper) } } else if (!usedModules.has(id) && modules.has(id)) { usedModules.add(id); code(modules.get(id)!, 'other', true) }
        }
      }
      const walk = (nodes: TemplateChildNode[], within: PageTextKind) => {
        let before: boolean | undefined // the value of the condition an else belongs to, when it is known now
        for (const n of nodes) {
          if (n.type === 5) { code(sourceOf(n.content), within); continue }
          if (n.type !== 1) continue
          const cond = n.props.find((p): p is DirectiveNode => p.type === 7 && ['if', 'else-if', 'else'].includes(p.name))
          if (cond) {
            if (cond.name !== 'if' && before === true) continue
            const v = cond.exp ? valueOf(sourceOf(cond.exp), env) : undefined
            before = v === undefined ? undefined : !!v
            if (before === false) continue
          }
          const tag = n.tag
          const kind = kindOf(tag, within)
          const name = tag.replace(/^Lazy(?=[A-Z])/, '')
          if (SKIP_COMPONENTS.has(name)) continue
          const component = /^[A-Z]/.test(name) ? components[name] : undefined
          const heads = tag === 'h2' || (!!component && n.props.some((p) => (p.type === 6 ? p.name === 'title' : p.arg?.type === 4 && p.arg.content === 'title')) && read(component).heads)
          if (tag === 'section' || (heads && group?.title)) group = null
          if (PARTS[name]) groups.push(group = { title: PARTS[name], items: [] })
          for (const p of n.props) prop(p, kind, !!component, code)
          if (tag === 'slot') { if (slot) slot(); else walk(n.children, kind); continue }
          if (component) {
            const given: Env = {}
            for (const p of n.props) {
              if (p.type === 6 && p.value) given[camel(p.name)] = p.value.content
              else if (p.type === 7 && p.name === 'bind' && p.arg?.type === 4 && p.exp) { const v = valueOf(sourceOf(p.exp), env) ?? /^'([^']*)'$/.exec(sourceOf(p.exp))?.[1]; if (typeof v === 'string') given[camel(p.arg.content)] = v }
            }
            // an explained word: its definition is a text of this page
            if ((tag === 'Term' || tag === 'HelpTip') && given.k) for (const k of expand(`glossary.terms.${given.k}.*`)) add(k, 'hint')
            file(component, given, () => walk(n.children, kind === 'button' || kind === 'title' ? kind : 'other'))
            if (PARTS[name]) group = null
          } else walk(n.children, kind)
        }
      }
      if (template) walk(template.children, 'other')
      // said only in a certain case (a message, a state): not tied to a place in the template
      code(script, 'other')
      for (const s of seo) addAll(s, 'seo', env)
      stack.pop()
    }
    file(resolve(root, page.source), { ...page.vars }, null)
    group = null
    for (const name of page.texts ?? []) for (const k of expand(name)) add(k, 'text')
    // a piece without a heading belongs to the section above it
    const named: PageTextGroup[] = []
    for (const g of groups) {
      if (g.title || !named.length) named.push({ title: g.title ?? '@top', items: g.items })
      else named[named.length - 1].items.push(...g.items)
    }
    // the heading first: it names the section in the editor
    for (const g of named) g.items.sort((a, b) => Number(b[0] === g.title) - Number(a[0] === g.title))
    return [...named, names, search, common].filter((g) => g.items.length)
  }
  return { scan, problems }
}

const sourceOf = (e: { loc: { source: string } }) => (e as SimpleExpressionNode).loc.source
const camel = (s: string) => s.replace(/-(\w)/g, (_, c: string) => c.toUpperCase())

/** Attributes that hold an address, a style or the name of a button, never words. */
const NO_WORDS = new Set(['button', 'data-btn', 'name', 'class', 'style', 'to', 'href', 'src', 'key', 'id', 'ref'])

function prop(p: AttributeNode | DirectiveNode, kind: PageTextKind, component: boolean, code: (s: string, k: PageTextKind) => void) {
  if (p.type === 6) {
    if (p.value && KEY.test(p.value.content) && !NO_WORDS.has(p.name)) code(`'${p.value.content}'`, kindOfProp(p.name, kind, component))
  } else if (p.exp && p.name !== 'slot') {
    const name = p.name === 'bind' && p.arg?.type === 4 ? p.arg.content : null
    if (!name || !NO_WORDS.has(name)) code(sourceOf(p.exp), name ? kindOfProp(name, kind, component) : kind)
  }
}
function kindOf(tag: string, within: PageTextKind): PageTextKind {
  if (/^h[1-6]$/.test(tag)) return 'title'
  if (/^(AppButton|NuxtLink|a|button|summary)$/.test(tag)) return 'button'
  if (/^(p|li|dd|figcaption)$/.test(tag)) return 'text'
  if (tag === 'label' || tag === 'legend') return 'field'
  return within
}
function kindOfProp(name: string, within: PageTextKind, component: boolean): PageTextKind {
  if (/^(placeholder|help|hint)$/.test(name)) return 'hint'
  if (/^(aria-label|ariaLabel|alt)$/.test(name) || (name === 'title' && !component)) return 'aria'
  if (name === 'title') return 'title'
  if (/^(lead|text|sub)$/.test(name)) return 'text'
  if (name === 'label') return within === 'button' ? 'button' : 'field'
  return within
}

/** `#build/page-texts.mjs`: page slug → groups. Downloaded by the page editor only. */
export default defineNuxtModule({
  meta: { name: 'page-texts' },
  setup(_, nuxt) {
    const root = nuxt.options.srcDir
    let components: Record<string, string> = {}
    nuxt.hook('components:extend', (list) => { components = Object.fromEntries(list.filter((c) => c.filePath.endsWith('.vue')).map((c) => [c.pascalName, c.filePath])) })
    addTemplate({
      filename: 'page-texts.mjs',
      getContents: () => {
        const scanner = createPageTextScanner({ root, components, messages: JSON.parse(readFileSync(join(root, 'locales/ar.json'), 'utf8')) as Messages })
        return `export default ${JSON.stringify(Object.fromEntries(PUBLIC_PAGE_SECTIONS.map((p) => [p.slug, scanner.scan(p)])))}\n`
      },
    })
    addTypeTemplate({ filename: 'types/page-texts.d.ts', getContents: () => `declare module '#build/page-texts.mjs' {\n  const pages: Record<string, import('${join(root, 'build/pageTexts').replace(/\\/g, '/')}').PageTextGroup[]>\n  export default pages\n}\n` })
    if (nuxt.options.dev) nuxt.hook('builder:watch', (_event, path) => { if (/(\.vue|ar\.json|pageSections\.ts)$/.test(path)) void updateTemplates({ filter: (t) => t.filename === 'page-texts.mjs' }) })
  },
})
