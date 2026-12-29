/**
 * The public pages as the page editor knows them (admin → content → «محتوى الصفحات العامة», PageContentEditor.vue):
 * where each one is, which file it is written in, the copy it takes from the CMS and what else on it is kept on another
 * screen. Every other text of a page is found by reading its file (`source`) at build time: build/pageTexts.ts.
 *
 * `sections` is the copy stored on the page itself (CMS → pages.meta.sections). Each section is stored as `{ ar: value, en: value }`; the value shape follows `type`:
 *  - text / textarea → string
 *  - list            → string[]
 *  - items           → flat objects whose fields are listed in `fields` (same shapes as the i18n fallback).
 * `i18nKey` is the locale key used as the fallback when the CMS value is missing or empty.
 * A section the council emptied is named in `off`, the languages in which it shows nothing: the page then prints no
 * text there instead of going back to the platform's wording (`sectionOff`).
 */
export type PageSectionType = 'text' | 'textarea' | 'list' | 'items'

export interface PageSectionField {
  key: string
  label: string
  type: 'text' | 'textarea' | 'boolean' | 'select'
  /** the choices of a `select` */
  options?: { value: string; label: string }[]
}

export interface PageSectionDef {
  key: string
  label: string
  type: PageSectionType
  i18nKey: string
  fields?: PageSectionField[]
  group?: string
}

/** Groups of the page list. */
export type PublicPageArea = 'main' | 'directory' | 'media' | 'contact' | 'legal' | 'account' | 'shared'
/** What a page shows and another screen keeps: the questions, the projects, the photos of the news … */
export type PageExtra = 'news' | 'stories' | 'partners' | 'resources' | 'faqs' | 'portfolio' | 'documents' | 'filters' | 'menus' | 'join' | 'profile' | 'frames' | 'listings' | 'figures' | 'fees' | 'contacts' | 'fields' | 'questions'

export interface PublicPageDef {
  slug: PublicPageSlug
  label: string
  /** its address; for a page made once per item (a company, an article) the address of their list */
  path: string
  sections: PageSectionDef[]
  /** the file it is written in: its texts are read from there */
  source: string
  area: PublicPageArea
  /** the values of a file that serves several pages (the category of the opportunities) */
  vars?: Record<string, string>
  /** texts the file does not name itself (locale keys, `*` for one part) */
  texts?: string[]
  /** names of statuses and types the page gets from the API (App\Support\PlatformNames), by their group there */
  names?: string[]
  /** the questions of a readiness test (utils/assessments.ts) */
  quiz?: 'investor-readiness' | 'project-readiness'
  also?: PageExtra[]
  /** one file for many items: the page is only the words around them */
  perItem?: boolean
}

export type PublicPageSlug =
  | 'home' | 'about' | 'impact-investing' | 'for-investors' | 'for-entrepreneurs' | 'for-startups' | 'for-opportunity-owners' | 'membership'
  | 'opportunities' | 'opportunities-real-estate' | 'opportunities-waqf' | 'opportunities-heritage-tourism' | 'opportunities-professional'
  | 'startups' | 'startup-profile' | 'opportunity-profile' | 'portfolio'
  | 'news' | 'news-article' | 'event-page' | 'stories' | 'resources' | 'tools' | 'investor-readiness' | 'project-readiness' | 'faq' | 'glossary'
  | 'contact' | 'request-call' | 'legal-terms' | 'legal-privacy' | 'legal-disclaimer'
  | 'login' | 'register' | 'forgot-password' | 'reset-password' | 'verify-account' | 'invitation' | 'site-frame'

export type SectionScalar = string | boolean | number | null
export type SectionItem = Record<string, SectionScalar>
export type SectionValue = string | string[] | SectionItem[] | null
export type PageSections = Record<string, { ar?: SectionValue; en?: SectionValue; off?: ('ar' | 'en')[] }>

/** The council emptied this section in this language: it shows nothing, whatever a value beside it says. */
export const sectionOff = (sections: PageSections, key: string, lang: 'ar' | 'en'): boolean => {
  const off = sections[key]?.off
  return Array.isArray(off) && off.includes(lang)
}

/** Nothing a visitor could read: an empty text, no lines, or items with no word in them. */
export const sectionBlank = (v: SectionValue | undefined): boolean => {
  if (typeof v === 'string') return v.trim() === ''
  if (!Array.isArray(v)) return true
  return v.every((row) => (typeof row === 'string' ? row.trim() === '' : !Object.values(row ?? {}).some((x) => typeof x === 'string' && x.trim() !== '')))
}

/** Hard limits mirrored from the API rule (App\Rules\PageSections). */
export const SECTION_LIMITS = { maxString: 2000, maxItems: 20 } as const

const TITLE_TEXT: PageSectionField[] = [
  { key: 'title', label: 'العنوان', type: 'text' },
  { key: 'text', label: 'النص', type: 'textarea' },
]

const NAMES = {
  cards: ['deal_status', 'entity_type', 'listing_stage', 'round_type'],
  opportunities: ['deal_status', 'entity_type'],
  startups: ['listing_stage', 'round_type'],
  profile: ['listing_instrument', 'indicator_frequency', 'listing_document_type', 'listing_update_type', 'listing_request_status', 'valuation_kind', 'vision_tag', 'request_topic', 'request_format'],
  facts: ['listing_fact', 'fact_development_stage', 'fact_deed_status', 'fact_social_use', 'fact_partnership_form', 'fact_sharia_review'],
}

export const PUBLIC_PAGE_SECTIONS: PublicPageDef[] = [
  {
    slug: 'home',
    label: 'الصفحة الرئيسية',
    path: '/',
    source: 'pages/index.vue',
    area: 'main',
    also: ['portfolio', 'news', 'partners', 'stories', 'listings', 'filters', 'fees'],
    names: NAMES.cards,
    // Design v3 (landing.*). New keys on purpose: copy saved for the previous home design is not shown here.
    sections: [
      { group: 'القسم الرئيسي', key: 'headline', label: 'العنوان الرئيسي', type: 'textarea', i18nKey: 'landing.hero.title' },
      { group: 'القسم الرئيسي', key: 'headline_lead', label: 'النص التعريفي', type: 'textarea', i18nKey: 'landing.hero.lead' },
      { group: 'القسم الرئيسي', key: 'investors_cta', label: 'الزر الأول', type: 'text', i18nKey: 'landing.hero.aCta' },
      { group: 'القسم الرئيسي', key: 'projects_cta', label: 'الزر الثاني', type: 'text', i18nKey: 'landing.hero.bCta' },
      { group: 'القسم الرئيسي', key: 'hero_facts', label: 'السطور الثلاثة تحت الأزرار', type: 'list', i18nKey: 'landing.hero.facts' },
      { group: 'شريط المراحل', key: 'stages_label', label: 'العنوان', type: 'text', i18nKey: 'landing.stages.label' },
      { group: 'شريط المراحل', key: 'stages_list', label: 'المراحل', type: 'list', i18nKey: 'landing.stages.items' },
      { group: 'من أين أبدأ', key: 'start_heading', label: 'العنوان', type: 'text', i18nKey: 'landing.start.title' },
      { group: 'من أين أبدأ', key: 'learn_title', label: 'سطر «أفهم أولًا»: العنوان', type: 'text', i18nKey: 'landing.learn.title' },
      { group: 'من أين أبدأ', key: 'learn_text', label: 'سطر «أفهم أولًا»: النص', type: 'textarea', i18nKey: 'landing.learn.text' },
      { group: 'من أين أبدأ', key: 'learn_cta', label: 'سطر «أفهم أولًا»: نص الرابط', type: 'text', i18nKey: 'landing.learn.cta' },
      { group: 'مسار المستثمر', key: 'path_investor_title', label: 'العنوان', type: 'text', i18nKey: 'landing.paths.investor.title' },
      { group: 'مسار المستثمر', key: 'investors_title', label: 'الوعد (سطر بارز)', type: 'text', i18nKey: 'landing.hero.aTitle' },
      { group: 'مسار المستثمر', key: 'investors_text', label: 'النص', type: 'textarea', i18nKey: 'landing.hero.aText' },
      { group: 'مسار المستثمر', key: 'path_investor_points', label: 'النقاط', type: 'list', i18nKey: 'landing.paths.investor.points' },
      { group: 'مسار المستثمر', key: 'path_investor_cta', label: 'نص الزر', type: 'text', i18nKey: 'landing.paths.investor.cta' },
      { group: 'مسار المستثمر', key: 'path_investor_tool', label: 'رابط أداة الجاهزية', type: 'text', i18nKey: 'landing.paths.investor.tool' },
      { group: 'مسار صاحب المشروع', key: 'path_project_title', label: 'العنوان', type: 'text', i18nKey: 'landing.paths.project.title' },
      { group: 'مسار صاحب المشروع', key: 'projects_title', label: 'الوعد (سطر بارز)', type: 'text', i18nKey: 'landing.hero.bTitle' },
      { group: 'مسار صاحب المشروع', key: 'projects_text', label: 'النص', type: 'textarea', i18nKey: 'landing.hero.bText' },
      { group: 'مسار صاحب المشروع', key: 'path_project_points', label: 'النقاط', type: 'list', i18nKey: 'landing.paths.project.points' },
      { group: 'مسار صاحب المشروع', key: 'path_project_cta', label: 'نص الزر', type: 'text', i18nKey: 'landing.paths.project.cta' },
      { group: 'مسار صاحب المشروع', key: 'path_project_tool', label: 'رابط أداة الجاهزية', type: 'text', i18nKey: 'landing.paths.project.tool' },
      { group: 'قسم مشاريعنا', key: 'showcase_title', label: 'العنوان', type: 'text', i18nKey: 'landing.showcase.title' },
      { group: 'قسم مشاريعنا', key: 'showcase_lead', label: 'النص', type: 'textarea', i18nKey: 'landing.showcase.lead' },
      { group: 'قسم مشاريعنا', key: 'showcase_cta', label: 'نص الزر', type: 'text', i18nKey: 'landing.showcase.all' },
      { group: 'تعريف الأثر', key: 'impact_heading', label: 'العنوان', type: 'textarea', i18nKey: 'landing.impact.title' },
      { group: 'تعريف الأثر', key: 'impact_body', label: 'النص', type: 'textarea', i18nKey: 'landing.impact.text' },
      { group: 'تعريف الأثر', key: 'impact_criteria', label: 'المعايير', type: 'list', i18nKey: 'landing.impact.criteria' },
      { group: 'كيف تعمل المنصة', key: 'how_heading', label: 'العنوان', type: 'text', i18nKey: 'landing.how.title' },
      { group: 'كيف تعمل المنصة', key: 'how_steps_list', label: 'الخطوات', type: 'items', i18nKey: 'landing.how.steps', fields: [...TITLE_TEXT, { key: 'meta', label: 'ملاحظة قصيرة', type: 'text' }] },
      { group: 'كيف تعمل المنصة', key: 'how_note', label: 'الملاحظة أسفل القسم', type: 'text', i18nKey: 'landing.how.note' },
      { group: 'الدعوة للانضمام', key: 'join_title', label: 'العنوان', type: 'text', i18nKey: 'landing.cta.title' },
      { group: 'الدعوة للانضمام', key: 'join_text', label: 'النص', type: 'text', i18nKey: 'landing.cta.text' },
      { group: 'مزايا العضوية', key: 'benefits_heading', label: 'العنوان', type: 'text', i18nKey: 'landing.benefits.title' },
      { group: 'مزايا العضوية', key: 'benefits_list', label: 'المزايا', type: 'list', i18nKey: 'landing.benefits.items' },
    ],
  },
  {
    slug: 'about',
    label: 'عن المجلس',
    path: '/about',
    source: 'pages/about.vue',
    area: 'main',
    also: ['partners'],
    sections: [
      { key: 'title', label: 'عنوان الصفحة', type: 'text', i18nKey: 'about.title' },
      { key: 'lead', label: 'المقدمة', type: 'textarea', i18nKey: 'about.lead' },
      { key: 'vision_text', label: 'الرؤية', type: 'textarea', i18nKey: 'about.visionText' },
      { key: 'mission_text', label: 'الرسالة', type: 'textarea', i18nKey: 'about.missionText' },
      { key: 'goals', label: 'الأهداف', type: 'list', i18nKey: 'about.goalsList' },
      { key: 'governance_text', label: 'نص هيكل الحوكمة', type: 'textarea', i18nKey: 'about.governanceText' },
      {
        key: 'governance_bodies', label: 'مخطط هيكل الحوكمة', type: 'items', i18nKey: 'about.governanceChart',
        fields: [{ key: 'name', label: 'الاسم', type: 'text' }, { key: 'level', label: 'مكانه في المخطط', type: 'select', options: ['الصف الأول (الأعلى)', 'الصف الثاني', 'الصف الثالث', 'الصف الرابع', 'الصف الخامس'].map((label, i) => ({ value: String(i + 1), label })) }],
      },
      { key: 'ecosystem_title', label: 'عنوان منظومة الشركاء', type: 'text', i18nKey: 'about.ecosystemTitle' },
      { key: 'ecosystem_lead', label: 'مقدمة منظومة الشركاء', type: 'textarea', i18nKey: 'about.ecosystemLead' },
      { key: 'ecosystem', label: 'منظومة الشركاء (أصحاب المصلحة)', type: 'items', i18nKey: 'about.ecosystem', fields: TITLE_TEXT },
    ],
  },
  {
    slug: 'impact-investing',
    label: 'الاستثمار الاجتماعي',
    path: '/impact-investing',
    source: 'pages/impact-investing.vue',
    area: 'main',
    sections: [
      { key: 'title', label: 'عنوان الصفحة', type: 'text', i18nKey: 'impactInvesting.title' },
      { key: 'lead', label: 'المقدمة', type: 'textarea', i18nKey: 'impactInvesting.lead' },
      { key: 'definition_text', label: 'التعريف', type: 'textarea', i18nKey: 'impactInvesting.definitionText' },
      { key: 'impact_def_text', label: 'تعريف الأثر', type: 'textarea', i18nKey: 'impactInvesting.impactDefText' },
      { key: 'characteristics', label: 'الخصائص الأربع', type: 'items', i18nKey: 'impactInvesting.chars', fields: TITLE_TEXT },
      { key: 'networks_text', label: 'وصف الشبكات الدولية', type: 'textarea', i18nKey: 'impactInvesting.networksText' },
      {
        key: 'networks', label: 'الشبكات الدولية', type: 'items', i18nKey: 'impactInvesting.networksList',
        fields: [{ key: 'name', label: 'الاسم', type: 'text' }, { key: 'desc', label: 'الوصف', type: 'textarea' }],
      },
    ],
  },
  {
    slug: 'for-investors',
    label: 'للمستثمرين',
    path: '/for-investors',
    source: 'pages/for-investors.vue',
    area: 'main',
    also: ['faqs', 'fees'],
    sections: [
      { key: 'title', label: 'عنوان الصفحة', type: 'text', i18nKey: 'forInvestors.title' },
      { key: 'lead', label: 'المقدمة', type: 'textarea', i18nKey: 'forInvestors.lead' },
      { key: 'why', label: 'لماذا المنصة؟', type: 'items', i18nKey: 'forInvestors.why', fields: TITLE_TEXT },
      { key: 'journey', label: 'رحلة العضوية', type: 'items', i18nKey: 'forInvestors.journey', fields: TITLE_TEXT },
      { key: 'requirements', label: 'متطلبات العضوية', type: 'list', i18nKey: 'forInvestors.requirements' },
      { key: 'guarantees_title', label: 'عنوان الضمانات', type: 'text', i18nKey: 'forInvestors.guaranteesTitle' },
      { key: 'guarantees', label: 'الضمانات', type: 'items', i18nKey: 'forInvestors.guarantees', fields: TITLE_TEXT },
    ],
  },
  {
    slug: 'for-entrepreneurs',
    label: 'لأصحاب المشاريع',
    path: '/for-entrepreneurs',
    source: 'pages/for-entrepreneurs.vue',
    area: 'main',
    also: ['faqs', 'figures'],
    sections: [
      { key: 'title', label: 'عنوان الصفحة', type: 'text', i18nKey: 'forEntrepreneurs.title' },
      { key: 'lead', label: 'المقدمة', type: 'textarea', i18nKey: 'forEntrepreneurs.lead' },
      {
        key: 'stages', label: 'مراحل التقييم', type: 'items', i18nKey: 'forEntrepreneurs.stages',
        fields: [...TITLE_TEXT, { key: 'sla', label: 'المدة (اختياري)', type: 'text' }],
      },
    ],
  },
  {
    slug: 'for-startups',
    label: 'للشركات الناشئة',
    path: '/for-startups',
    source: 'pages/for-startups.vue',
    area: 'main',
    also: ['faqs', 'figures'],
    sections: [
      { key: 'title', label: 'عنوان الصفحة', type: 'text', i18nKey: 'intro.startup.title' },
      { key: 'lead', label: 'المقدمة', type: 'textarea', i18nKey: 'intro.startup.lead' },
      { key: 'points', label: 'البطاقات أسفل المقدمة', type: 'items', i18nKey: 'intro.startup.points', fields: TITLE_TEXT },
      {
        key: 'documents', label: 'المستندات المطلوبة', type: 'items', i18nKey: 'intro.startup.documents',
        fields: [{ key: 'name', label: 'اسم المستند', type: 'text' }, { key: 'required', label: 'إلزامي', type: 'boolean' }],
      },
    ],
  },
  {
    slug: 'for-opportunity-owners',
    label: 'لأصحاب الفرص',
    path: '/for-opportunity-owners',
    source: 'pages/for-opportunity-owners.vue',
    area: 'main',
    also: ['faqs', 'figures'],
    sections: [
      { key: 'title', label: 'عنوان الصفحة', type: 'text', i18nKey: 'intro.owner.title' },
      { key: 'lead', label: 'المقدمة', type: 'textarea', i18nKey: 'intro.owner.lead' },
      { key: 'points', label: 'البطاقات أسفل المقدمة', type: 'items', i18nKey: 'intro.owner.points', fields: TITLE_TEXT },
      {
        key: 'documents', label: 'المستندات المطلوبة', type: 'items', i18nKey: 'intro.owner.documents',
        fields: [{ key: 'name', label: 'اسم المستند', type: 'text' }, { key: 'required', label: 'إلزامي', type: 'boolean' }],
      },
    ],
  },
]

/** A page whose own copy is its title and lead; the rest of its texts are read from its file. */
const header = (slug: PublicPageSlug, label: string, path: string, ns: string, source: string, area: PublicPageArea, also?: PageExtra[], names?: string[]): PublicPageDef => ({
  slug, label, path, source, area, also, names,
  sections: [
    { key: 'title', label: 'عنوان الصفحة', type: 'text', i18nKey: `${ns}.title` },
    { key: 'lead', label: 'المقدمة', type: 'textarea', i18nKey: `${ns}.lead` },
  ],
})
/** A page with no copy of its own in the CMS: every text is read from its file. */
const plain = (slug: PublicPageSlug, label: string, path: string, source: string, area: PublicPageArea, more: Partial<PublicPageDef> = {}): PublicPageDef => ({ slug, label, path, source, area, sections: [], ...more })

const CATEGORIES = [['real-estate', 'الفرص العقارية'], ['waqf', 'الفرص الوقفية'], ['heritage-tourism', 'فرص التراث والسياحة'], ['professional', 'الفرص المهنية']] as const

PUBLIC_PAGE_SECTIONS.push(
  plain('membership', 'العضوية', '/membership', 'pages/membership.vue', 'main', { also: ['fees'] }),

  plain('opportunities', 'فرص الأثر', '/opportunities', 'pages/opportunities/index.vue', 'directory', { also: ['listings', 'filters', 'fields'], names: NAMES.opportunities }),
  ...CATEGORIES.map(([c, label]) => plain(`opportunities-${c}`, label, `/opportunities/${c}`, 'pages/opportunities/[category]/index.vue', 'directory', { vars: { slug: c, key: c.replace('-', '_') }, also: ['listings', 'filters', 'fields'], names: NAMES.opportunities })),
  plain('opportunity-profile', 'صفحة الفرصة الواحدة', '/opportunities', 'pages/opportunities/[category]/[slug].vue', 'directory', { perItem: true, also: ['listings', 'fields'], texts: ['directory.category.*.title'], names: [...NAMES.opportunities, ...NAMES.profile, 'listing_request_type_opportunity', ...NAMES.facts] }),
  plain('startups', 'دليل الشركات الناشئة', '/startups', 'pages/startups/index.vue', 'directory', { also: ['listings', 'filters', 'fields'], names: NAMES.startups }),
  plain('startup-profile', 'صفحة الشركة الواحدة', '/startups', 'pages/startups/[slug].vue', 'directory', { perItem: true, also: ['listings', 'fields'], names: [...NAMES.startups, ...NAMES.profile, 'listing_request_type'] }),
  header('portfolio', 'مشاريعنا', '/portfolio', 'portfolio', 'pages/portfolio.vue', 'directory', ['portfolio']),

  header('news', 'المركز الإعلامي', '/news', 'news', 'pages/news/index.vue', 'media', ['news']),
  plain('news-article', 'صفحة الخبر الواحد', '/news', 'pages/news/[slug].vue', 'media', { perItem: true, also: ['news'] }),
  plain('event-page', 'صفحة الفعالية الواحدة', '/news', 'pages/events/[slug].vue', 'media', { perItem: true, also: ['news'] }),
  header('stories', 'قصص الأثر', '/stories', 'stories', 'pages/stories.vue', 'media', ['stories']),
  header('resources', 'الأدلة والمراجع', '/resources', 'resources', 'pages/resources.vue', 'media', ['resources']),
  header('tools', 'أدوات التقييم الذاتي', '/tools', 'tools', 'pages/tools/index.vue', 'media', ['resources']),
  plain('investor-readiness', 'اختبار جاهزية المستثمر', '/tools/investor-readiness', 'pages/tools/investor-readiness.vue', 'media', { quiz: 'investor-readiness' }),
  plain('project-readiness', 'اختبار جاهزية المشروع', '/tools/project-readiness', 'pages/tools/project-readiness.vue', 'media', { quiz: 'project-readiness' }),
  header('faq', 'الأسئلة الشائعة', '/faq', 'faq', 'pages/faq.vue', 'media', ['faqs']),
  { ...header('glossary', 'دليل المصطلحات', '/glossary', 'glossary', 'pages/glossary.vue', 'media'), texts: ['glossary.terms.*.*'] },

  header('contact', 'تواصل معنا', '/contact', 'contact', 'pages/contact.vue', 'contact', ['contacts']),
  header('request-call', 'اطلب اتصالًا', '/request-call', 'requestCall', 'pages/request-call.vue', 'contact', ['questions', 'filters'], ['call_sector', 'call_time']),

  plain('legal-terms', 'الشروط والأحكام', '/legal/terms', 'pages/legal/terms.vue', 'legal', { also: ['documents'] }),
  plain('legal-privacy', 'سياسة الخصوصية', '/legal/privacy', 'pages/legal/privacy.vue', 'legal', { also: ['documents'] }),
  plain('legal-disclaimer', 'إخلاء المسؤولية', '/legal/disclaimer', 'pages/legal/disclaimer.vue', 'legal', { also: ['documents'] }),

  plain('login', 'تسجيل الدخول', '/auth/login', 'pages/auth/login.vue', 'account'),
  plain('register', 'إنشاء حساب', '/auth/register', 'pages/auth/register.vue', 'account'),
  plain('forgot-password', 'نسيت كلمة المرور', '/auth/forgot', 'pages/auth/forgot.vue', 'account'),
  plain('reset-password', 'كلمة مرور جديدة', '/auth/reset', 'pages/auth/reset.vue', 'account'),
  plain('verify-account', 'التحقق من الحساب', '/auth/verify', 'pages/auth/verify.vue', 'account'),
  plain('invitation', 'قبول دعوة الانضمام إلى جهة', '/auth/invitation', 'pages/auth/invitation.vue', 'account'),

  plain('site-frame', 'أعلى الموقع وأسفله ونافذة «انضم»', '/', 'layouts/default.vue', 'shared', { also: ['menus', 'join', 'profile', 'frames'] }),
)

export const PUBLIC_PAGE_AREAS: PublicPageArea[] = ['main', 'directory', 'media', 'contact', 'legal', 'account', 'shared']
export const publicPageDef = (slug: string) => PUBLIC_PAGE_SECTIONS.find((p) => p.slug === slug)
