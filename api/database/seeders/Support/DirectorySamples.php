<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

/** Complete profile documents with invented data, used by the demo seeder and by the tests. */
final class DirectorySamples
{
    /** @param array<string, mixed> $s name_ar, name_en, tagline_ar, tagline_en, sector, region, city, stage, founded, team, ask, rounds, years, indicator @return array<string, mixed> */
    public static function startup(array $s = []): array
    {
        $s += [
            'name_ar' => 'دواء قريب', 'name_en' => 'Dawa Qareeb', 'tagline_ar' => 'توصيل أدوية الأمراض المزمنة لكبار السن في المدن الصغيرة', 'tagline_en' => 'Chronic medicine delivery for older people in small cities',
            'sector' => 'health', 'region' => 'qassim', 'city' => 'بريدة', 'stage' => 'growth', 'founded' => 2021, 'team' => 24, 'raising' => true,
            'round' => 'series_a', 'amount' => 6_000_000, 'committed' => 2_100_000, 'ticket' => 250_000, 'rounds' => [[2022, 'seed', 1_500_000], [2024, 'bridge', 900_000]],
            'revenue' => [420_000, 1_150_000, 2_640_000], 'customers' => [900, 3_100, 7_800], 'areas' => ['health_access', 'inclusion'],
            'indicator' => ['مستفيدون تصلهم أدويتهم شهريًا', 'People receiving their medicine monthly', 0, 12_000, 7_800, 'مستفيد', 'people'],
        ];
        $year = (int) now()->year;
        $first = $year - count($s['revenue']);

        return [
            'basics' => [
                'name_ar' => $s['name_ar'], 'name_en' => $s['name_en'], 'tagline_ar' => $s['tagline_ar'], 'tagline_en' => $s['tagline_en'], 'sector' => $s['sector'], 'region' => $s['region'], 'city' => $s['city'],
                'stage' => $s['stage'], 'founded_year' => $s['founded'], 'team_size' => $s['team'], 'website' => 'https://example.com', 'linkedin' => 'https://www.linkedin.com/company/example', 'impact_areas' => $s['areas'],
            ],
            'overview' => [
                'about_ar' => $s['name_ar'].' شركة سعودية ناشئة تعمل على '.$s['tagline_ar'].'. بدأت بمدينة واحدة ثم توسعت بعد ثبات الطلب وتحسن التكلفة لكل مستفيد.',
                'about_en' => $s['name_en'].' is a Saudi startup. '.$s['tagline_en'].'. It started in one city and expanded once demand was steady and the cost per beneficiary fell.',
                'problem_ar' => 'الخدمة متاحة في المدن الكبرى، وتصل متأخرة أو بتكلفة عالية إلى من يحتاجها في المدن الصغيرة.', 'problem_en' => 'The service exists in large cities and reaches small ones late or at a high cost.',
                'solution_ar' => 'شبكة شركاء محليين يديرها نظام واحد يحدد الأولويات ويتابع التنفيذ والجودة.', 'solution_en' => 'A network of local partners run by one system that sets priorities and follows delivery and quality.',
                'business_model_ar' => 'اشتراك شهري للجهات المتعاقدة ورسوم خدمة رمزية من المستفيد.', 'business_model_en' => 'A monthly subscription for contracted entities and a small service fee from the beneficiary.',
                'milestones' => [
                    ['date' => $s['founded'].'-03-01', 'title_ar' => 'التأسيس وإطلاق النسخة الأولى', 'title_en' => 'Founded, first release'],
                    ['date' => ($s['founded'] + 1).'-09-15', 'title_ar' => 'أول عقد مع جهة حكومية', 'title_en' => 'First government contract'],
                    ['date' => ($year - 1).'-05-10', 'title_ar' => 'التوسع إلى 3 مدن', 'title_en' => 'Expansion to 3 cities'],
                ],
            ],
            'ask' => $s['raising'] ? [
                'is_raising' => true, 'round_type' => $s['round'], 'instrument' => 'equity', 'amount_sought' => $s['amount'], 'amount_committed' => $s['committed'], 'min_ticket' => $s['ticket'], 'max_ticket' => $s['amount'] / 2,
                'closes_on' => now()->addDays(60)->toDateString(), 'valuation' => $s['amount'] * 5, 'valuation_kind' => 'pre_money',
                'use_of_funds' => [
                    ['item_ar' => 'التوسع إلى مدن جديدة', 'item_en' => 'Expansion to new cities', 'percent' => 45], ['item_ar' => 'تطوير المنتج', 'item_en' => 'Product development', 'percent' => 35], ['item_ar' => 'رأس المال العامل', 'item_en' => 'Working capital', 'percent' => 20],
                ],
                'committed_investors' => [['name' => 'شركة النماء للاستثمار (افتراضي)', 'consent' => true], ['name' => 'مستثمر لم يوافق على النشر', 'consent' => false]],
                'timeline' => [['date' => now()->addDays(30)->toDateString(), 'title_ar' => 'نهاية الفحص المالي', 'title_en' => 'End of due diligence'], ['date' => now()->addDays(60)->toDateString(), 'title_ar' => 'إغلاق الجولة', 'title_en' => 'Round closes']],
                'investor_gets_ar' => 'حصة ملكية وتقرير أثر ومالي كل ربع.', 'investor_gets_en' => 'Equity, and a financial and impact report every quarter.', 'as_of' => today()->toDateString(),
            ] : ['is_raising' => false],
            'funding' => [
                'rounds' => array_map(fn (array $r): array => ['date' => $r[0].'-06-30', 'round_type' => $r[1], 'amount' => $r[2], 'instrument' => 'equity', 'lead_investor' => 'صندوق أثر الأول (افتراضي)', 'investors' => ['شبكة مستثمري الشرقية (افتراضي)'], 'investors_consent' => $r[3] ?? true], $s['rounds']),
                'grants' => [['name_ar' => 'منحة مسرّعة الابتكار الاجتماعي', 'name_en' => 'Social innovation accelerator grant', 'source' => 'مؤسسة أهلية (افتراضي)', 'amount' => 150_000, 'year' => $s['founded']]],
                'cap_table' => [['holder_ar' => 'المؤسسون', 'holder_en' => 'Founders', 'percent' => 68], ['holder_ar' => 'مستثمرو الجولات السابقة', 'holder_en' => 'Previous investors', 'percent' => 24], ['holder_ar' => 'خيارات الموظفين', 'holder_en' => 'Employee options', 'percent' => 8]],
                'as_of' => today()->subDays(20)->toDateString(),
            ],
            'results' => [
                'years' => array_map(fn (float|int $rev, int $i): array => [
                    'year' => $first + $i, 'revenue' => $rev, 'gross_margin' => 22 + $i * 7, 'customers' => $s['customers'][$i] ?? null, 'beneficiaries' => ($s['customers'][$i] ?? 0) * 2, 'burn' => 90_000 + $i * 20_000, 'runway_months' => 10 + $i,
                ], $s['revenue'], array_keys($s['revenue'])),
                'as_of' => today()->subDays(20)->toDateString(),
            ],
            'impact' => [
                'indicators' => [
                    self::indicator(...$s['indicator']),
                    self::indicator('وظائف محلية مستحدثة', 'Local jobs created', 0, 80, 36, 'وظيفة', 'jobs'),
                ],
                'beneficiaries_ar' => 'كبار السن والأسر محدودة الدخل في المدن الصغيرة.', 'beneficiaries_en' => 'Older people and low-income families in small cities.', 'sdgs' => ['sdg_3', 'sdg_10'], 'vision_tags' => ['quality_of_life', 'vibrant_society'], 'as_of' => today()->subDays(20)->toDateString(),
            ],
            'team' => [
                'members' => [
                    ['group' => 'founder', 'name' => 'نورة السالم (افتراضي)', 'role_ar' => 'الرئيسة التنفيذية', 'role_en' => 'Chief executive', 'bio_ar' => 'خبرة 10 سنوات في تشغيل الخدمات الصحية.', 'bio_en' => '10 years in running health services.', 'linkedin' => 'https://www.linkedin.com/in/example'],
                    ['group' => 'founder', 'name' => 'فهد العمري (افتراضي)', 'role_ar' => 'المدير التقني', 'role_en' => 'Chief technology officer', 'bio_ar' => 'بنى منصات توصيل وخدمات لوجستية.', 'bio_en' => 'Built delivery and logistics platforms.'],
                    ['group' => 'advisor', 'name' => 'د. منى الحارثي (افتراضي)', 'role_ar' => 'مستشارة قياس الأثر', 'role_en' => 'Impact measurement adviser'],
                ],
                'headcount' => [['year' => $year - 2, 'count' => max(1, (int) ($s['team'] / 3))], ['year' => $year - 1, 'count' => max(1, (int) ($s['team'] / 1.6))], ['year' => $year, 'count' => $s['team']]],
                'jobs' => [['title_ar' => 'مدير عمليات إقليمي', 'title_en' => 'Regional operations manager', 'url' => 'https://example.com/jobs']], 'as_of' => today()->subDays(20)->toDateString(),
            ],
            'contact' => [
                'public_email' => 'hello@example.com', 'phone' => '+966112345678', 'address_ar' => 'طريق الملك عبدالعزيز، '.$s['city'], 'address_en' => 'King Abdulaziz Road', 'lat' => 26.326, 'lng' => 43.975,
                'founder_name' => 'نورة السالم (افتراضي)', 'founder_email' => 'founder-secret@example.com', 'founder_phone' => '+966500000001',
            ],
        ];
    }

    /** @param array<string, mixed> $s @return array<string, mixed> */
    public static function opportunity(string $category = 'real_estate', array $s = []): array
    {
        $s += [
            'name_ar' => 'مجمع سكن ميسّر للأسر المستفيدة', 'name_en' => 'Affordable housing complex', 'tagline_ar' => '120 وحدة سكنية بإيجار أقل من السوق بنسبة 25%', 'tagline_en' => '120 homes let at 25% below market rent',
            'value_ar' => 'كل 100 ألف ريال توفر سكنًا مستقرًا لأسرة واحدة على مدى 10 سنوات.', 'value_en' => 'Every SAR 100,000 gives one family a stable home for 10 years.',
            'entity' => 'association', 'entity_ar' => 'جمعية سكن كريم (افتراضي)', 'entity_en' => 'Sakan Kareem Association', 'region' => 'riyadh', 'city' => 'الرياض', 'amount' => 18_000_000, 'committed' => 5_400_000, 'ticket' => 1_000_000,
            'return' => [6, 8], 'tenor' => 84, 'instrument' => 'equity', 'stage' => 'growth', 'areas' => ['poverty', 'inclusion'], 'days' => 90, 'indicator' => ['أسر حصلت على سكن مستقر', 'Families in a stable home', 0, 120, 34, 'أسرة', 'families'],
        ];

        return [
            'basics' => [
                'name_ar' => $s['name_ar'], 'name_en' => $s['name_en'], 'tagline_ar' => $s['tagline_ar'], 'tagline_en' => $s['tagline_en'], 'category' => $category, 'entity_type' => $s['entity'], 'region' => $s['region'], 'city' => $s['city'], 'stage' => $s['stage'], 'impact_areas' => $s['areas'],
            ],
            'overview' => [
                'about_ar' => $s['name_ar'].': '.$s['tagline_ar'].'. الأرض جاهزة والتراخيص الأساسية صادرة، ويبدأ التنفيذ بعد اكتمال التمويل.', 'about_en' => $s['name_en'].': '.$s['tagline_en'].'. The site is ready, the main licences are issued and work starts once funding is complete.',
                'problem_ar' => 'الطلب أعلى من المعروض، والحلول الحالية لا تناسب دخل الفئة المستهدفة.', 'problem_en' => 'Demand exceeds supply and current options do not fit the income of the target group.',
                'solution_ar' => 'مشروع مُدار من جهة متخصصة بعوائد معلنة وقياس أثر ربعي.', 'solution_en' => 'A project run by a specialised entity with declared returns and quarterly impact measurement.', 'added_value_ar' => $s['value_ar'], 'added_value_en' => $s['value_en'],
            ],
            'ask' => [
                'instrument' => $s['instrument'], 'amount_sought' => $s['amount'], 'amount_committed' => $s['committed'], 'min_ticket' => $s['ticket'], 'expected_return_min' => $s['return'][0], 'expected_return_max' => $s['return'][1], 'tenor_months' => $s['tenor'], 'closes_on' => now()->addDays($s['days'])->toDateString(),
                'use_of_funds' => [['item_ar' => 'الإنشاء', 'item_en' => 'Construction', 'percent' => 70], ['item_ar' => 'التجهيز', 'item_en' => 'Fit-out', 'percent' => 18], ['item_ar' => 'التشغيل الأولي', 'item_en' => 'Initial operation', 'percent' => 12]], 'as_of' => today()->toDateString(),
            ],
            'fact_sheet' => self::factSheet($category) + ['as_of' => today()->toDateString()],
            'financials' => [
                'structure_ar' => 'مشاركة في رأس مال شركة ذات غرض خاص تملك الأصل وتديره.', 'structure_en' => 'Equity in a special purpose company that owns and runs the asset.', 'return_profile_ar' => 'توزيعات سنوية من صافي الدخل بعد تكوين احتياطي الصيانة.', 'return_profile_en' => 'Yearly distributions from net income after a maintenance reserve.',
                'cash_flow_ar' => 'تدفق موجب متوقع من السنة الثالثة.', 'cash_flow_en' => 'Positive cash flow expected from year three.', 'exit_ar' => 'شراء الجهة للحصص بعد السنة السابعة بتقييم مستقل.', 'exit_en' => 'The entity buys the shares after year seven at an independent valuation.',
                'assumptions' => [['label_ar' => 'نسبة الإشغال', 'label_en' => 'Occupancy', 'value' => '92%'], ['label_ar' => 'نمو الإيجار السنوي', 'label_en' => 'Yearly rent growth', 'value' => '2%']], 'as_of' => today()->toDateString(),
            ],
            'impact' => ['indicators' => [self::indicator(...$s['indicator'])], 'beneficiaries_ar' => 'الأسر المستفيدة من الضمان الاجتماعي والأسر محدودة الدخل.', 'beneficiaries_en' => 'Families on social security and low-income families.', 'sdgs' => ['sdg_11', 'sdg_1'], 'vision_tags' => ['housing', 'nonprofit'], 'as_of' => today()->toDateString()],
            'entity' => [
                'name_ar' => $s['entity_ar'], 'name_en' => $s['entity_en'], 'about_ar' => 'جهة مرخصة تعمل منذ 2012 ونفذت مشاريع مشابهة.', 'about_en' => 'A licensed entity active since 2012 with similar projects.', 'governance_ar' => 'مجلس إدارة من 7 أعضاء ولجنة مراجعة مستقلة.', 'governance_en' => 'A board of 7 and an independent audit committee.',
                'license_no' => '1234', 'past_projects' => [['title_ar' => 'مشروع سابق من 40 وحدة', 'title_en' => 'A previous 40-unit project', 'year' => 2019]], 'as_of' => today()->toDateString(),
            ],
            'risks' => ['items' => [['risk_ar' => 'تأخر الإنشاء', 'risk_en' => 'Construction delay', 'mitigation_ar' => 'عقد مقاولة بسعر ثابت وغرامات تأخير.', 'mitigation_en' => 'A fixed-price contract with delay penalties.'], ['risk_ar' => 'انخفاض الإشغال', 'risk_en' => 'Lower occupancy', 'mitigation_ar' => 'قائمة انتظار معتمدة من الجهة.', 'mitigation_en' => 'A waiting list kept by the entity.']]],
            'location' => ['address_ar' => 'حي الرمال، '.$s['city'], 'address_en' => 'Ar Rimal district', 'lat' => 24.84, 'lng' => 46.83],
            'contact' => ['public_email' => 'projects@example.com', 'phone' => '+966112223334', 'founder_name' => 'سلمان الراشد (افتراضي)', 'founder_email' => 'owner-secret@example.com', 'founder_phone' => '+966500000002'],
        ];
    }

    /** @return array<string, mixed> */
    private static function factSheet(string $category): array
    {
        return match ($category) {
            'waqf' => ['waqf_name_ar' => 'وقف البر (افتراضي)', 'waqf_name_en' => 'Al Birr Waqf', 'nazir_ar' => 'مجلس نظارة من 5 أعضاء', 'nazir_en' => 'A board of 5 trustees', 'asset_type_ar' => 'أرض تجارية', 'asset_type_en' => 'Commercial land', 'masarif_ar' => 'تعليم الأيتام وعلاج المحتاجين', 'masarif_en' => 'Education of orphans and treatment of people in need', 'partnership_form' => 'bot', 'term_years' => 20, 'sharia_review' => 'approved', 'waqf_share' => 40],
            'heritage_tourism' => ['site_ar' => 'القرية التراثية', 'site_en' => 'The heritage village', 'heritage_class_ar' => 'مسجل في السجل الوطني', 'heritage_class_en' => 'On the national register', 'licences_ar' => 'ترخيص ترميم وتشغيل', 'licences_en' => 'Restoration and operation licence', 'visitors_current' => 18_000, 'visitors_expected' => 60_000, 'local_jobs' => 85, 'conservation_plan_ar' => 'خطة ترميم بمواد أصلية', 'conservation_plan_en' => 'Restoration with original materials'],
            'professional' => ['programme_type_ar' => 'معهد مهني للطاقة المتجددة', 'programme_type_en' => 'Vocational institute for renewable energy', 'accreditation_ar' => 'اعتماد مهني وطني', 'accreditation_en' => 'National vocational accreditation', 'yearly_trainees' => 600, 'completion_rate' => 88, 'employment_rate' => 71, 'cost_per_beneficiary' => 14_000, 'cities_ar' => 'الدمام والجبيل', 'cities_en' => 'Dammam and Jubail'],
            default => ['asset_type_ar' => 'مجمع سكني', 'asset_type_en' => 'Residential complex', 'district_ar' => 'حي الرمال', 'district_en' => 'Ar Rimal', 'land_area' => 9_400, 'built_area' => 15_200, 'development_stage' => 'design', 'deed_status' => 'electronic', 'social_use' => 'affordable_housing', 'beneficiaries_count' => 600, 'operator_ar' => 'شركة إدارة مرافق (افتراضي)', 'operator_en' => 'A facility manager'],
        };
    }

    /** @return array<string, mixed> */
    private static function indicator(string $ar, string $en, float $baseline, float $target, float $current, string $unitAr, string $unitEn): array
    {
        return [
            'title_ar' => $ar, 'title_en' => $en, 'unit_ar' => $unitAr, 'unit_en' => $unitEn, 'baseline' => $baseline, 'target' => $target, 'current' => $current,
            'source_ar' => 'نظام التشغيل الداخلي', 'source_en' => 'Internal operating system', 'frequency' => 'quarterly', 'last_reading_on' => today()->subDays(25)->toDateString(),
        ];
    }
}
