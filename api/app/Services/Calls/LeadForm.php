<?php

declare(strict_types=1);

namespace App\Services\Calls;

use App\Models\CallLead;

/**
 * CALL — the form for an opportunity the team adds by hand. Its choices are the answers the application form offered, so a
 * row added here reads, filters and scores like the imported ones; only contact details and descriptions are typed. The
 * lists are stored in Arabic, as the applications are.
 */
final class LeadForm
{
    /** What must be filled before an opportunity is added. */
    public const REQUIRED = ['name', 'entity_type', 'sector', 'region', 'contact_name', 'phone', 'ownership'];

    /** Regions as the application form writes them → their cities in the applications received. */
    public const CITIES = [
        'منطقة الرياض' => ['الرياض', 'الخرج', 'المجمعة', 'الزلفي', 'القويعية', 'الدوادمي'],
        'منطقة مكة المكرمة' => ['مكة المكرمة', 'جدة', 'الطائف', 'القنفذة', 'الليث', 'رابغ'],
        'منطقة المدينة المنورة' => ['المدينة المنورة'],
        'المنطقة الشرقية' => ['الدمام', 'الأحساء', 'رأس تنورة'],
        'منطقة القصيم' => ['بريدة', 'عنيزة', 'الخبراء', 'البدائع', 'ضرية', 'عيون الجواء'],
        'منطقة عسير' => ['خميس مشيط', 'بارق', 'تنومة', 'وادي شهران'],
        'منطقة جازان' => ['جازان', 'أبوعريش', 'صبيا', 'ضمد', 'فيفاء', 'الريث', 'المضايا', 'أحد المسارحة'],
        'منطقة نجران' => ['نجران', 'شرورة', 'حبونا'],
        'منطقة حائل' => ['حائل', 'الحائط'],
        'منطقة الجوف' => ['سكاكا', 'صوير', 'القريات'],
        'منطقة الباحة' => ['الباحة', 'العقيق', 'القرى', 'المخواة', 'بلجرشي'],
        'منطقة الحدود الشمالية' => ['رفحاء'],
        'منطقة تبوك' => ['تبوك'],
    ];

    /** Fields whose choices never change. */
    private const FIXED = [
        'ownership' => ['نعم، أصل مملوك للجهة.', 'نعم، اكثر من نوع.', 'نعم، أصل موقوف أو مرتبط بوقف.', 'نعم، حق انتفاع او أصل تحت إدارة الجهة.', 'لا يوجد أصل حاليًا'],
        'asset_types' => ['أرض سكنية', 'أرض تجارية', 'أرض زراعية', 'مبانٍ', 'وحدات سكنية', 'عقارات تجارية', 'عقارات واصول وقفية', 'أصل متعدد الإستخدام', 'مستودع أو ورشة', 'مرافق أو منشآت'],
        'total_value' => ['أقل من 500 ألف ريال', '500 ألف إلى 1 مليون ريال', '1 مليون إلى 5 مليون ريال', '5 مليون إلى 20 مليون ريال', '20 مليون إلى 50 مليون ريال', '50 مليون ريال فأكثر', 'لا نملك تقييمًا واضحًا'],
        'utilisation' => ['غير مستغلة (معطّله)', 'بعضها مستغل وبعضها غير مستغل', 'مستغلة جزئياً', 'مستغلة حالياً ولكن توجد فرص لرفع كفاءتها', 'لا نملك تقييماً واضحاً حالياً'],
        'solvency' => ['توجد ملاءة مالية للمساهمة في المشروع', 'ملاءة مالية محدودة', 'لا توجد ملاءة مالية حاليًا'],
        'partnership' => ['مستعدون للمشاركة مع مستثمر', 'نحتاج إلى معرفة المتطلبات أولاً', 'لا نرغب في إدخال شريك حاليًا'],
        'data_commitment' => ['نعم', 'نحتاج إلى معرفة المتطلبات أولاً', 'غير جاهزين حالياً'],
        'goals' => [
            'تعزيز الاستدامة المالية للجمعية', 'الوصول إلى مستثمرين أو شركاء', 'الوصول إلى جهات مانحة أو داعمة', 'تنمية أصل عقاري غير مستغل ومعطل', 'رفع كفاءة الإستفادة من أصل قائم',
            'استكشاف أفضل استخدام ممكن للعقار', 'تحويل الأصل إلى مشروع استثمار اجتماعي عقاري', 'الوصول إلى مستثمرين عقاريين يمكن العقار الاجتماعي', 'تطوير مشروع استثمار اجتماعي عقاري',
        ],
    ];

    /** Fields offering what the applications answered, most frequent first → the answers offered before any application came in. */
    private const FROM_APPLICATIONS = [
        'entity_type' => ['جمعية أهلية', 'جهة وقفية / مؤسسة وقفية', 'مؤسسة أهلية', 'جمعية تعاونية', 'صندوق عائلي'],
        'sector' => ['اجتماعي وتنموي', 'ديني', 'متعدد المجالات', 'تعليمي', 'صحي', 'وقفي ومانح', 'إسكان', 'بيئي', 'اقتصادي وريادة أعمال'],
        'region' => [],
        'asset_count' => ['أصل واحد', 'أصلان', 'من 3 إلى 5 أصول', 'أكثر من 5 أصول'],
        'team_commitment' => ['نعم', 'نحتاج إلى معرفة المتطلبات أولاً'],
    ];

    /** Lists longer than this are free answers someone typed, not choices of the form. */
    private const MOST = 14;

    /** @return array{required: list<string>, choices: array<string, list<string>>, many: list<string>, long: list<string>, cities: array<string, list<string>>} */
    public function describe(): array
    {
        return [
            'required' => self::REQUIRED,
            'choices' => $this->choices(),
            'many' => ['asset_types', 'goals'],
            'long' => ['top_asset', 'description', 'reason', 'team'],
            'cities' => self::CITIES,
        ];
    }

    /** @return array<string, list<string>> */
    public function choices(): array
    {
        $counts = array_fill_keys(array_keys(self::FROM_APPLICATIONS), []);
        $leads = CallLead::query()->where('origin', 'file')->get(['id', 'entity_type', 'sector', 'region', 'application']);
        foreach ($leads as $lead) {
            foreach (array_keys($counts) as $field) {
                $value = $lead->field($field);
                if ($value !== '' && mb_strlen($value) <= 60) {
                    $counts[$field][$value] = ($counts[$field][$value] ?? 0) + 1;
                }
            }
        }
        $choices = self::FIXED;
        foreach (self::FROM_APPLICATIONS as $field => $defaults) {
            arsort($counts[$field]); // stable: equal counts keep the order the applications came in
            $said = array_slice(array_map(strval(...), array_keys($counts[$field])), 0, self::MOST);
            $defaults = $field === 'region' ? array_keys(self::CITIES) : $defaults;
            $choices[$field] = array_values(array_unique([...$said, ...$defaults]));
        }

        return $choices;
    }

    /**
     * @param  bool  $adding  a new opportunity must come with everything required; a correction only with what it changes
     * @param  bool  $strict  whether the required answers may be emptied (they may in an imported application, which came as it was written)
     * @return array<string, list<mixed>>
     */
    public static function rules(bool $adding, bool $strict): array
    {
        $rules = [];
        foreach (CallLead::FIELDS + CallLead::PARTS as $key => $_) {
            $max = CallLead::COLUMNS[$key] ?? CallLead::PARTS[$key] ?? CallLead::TEXT_MAX;
            $rules[$key] = ['sometimes', 'nullable', 'string', 'max:'.$max];
        }
        foreach ($strict ? self::REQUIRED : ['name'] as $key) {
            $rules[$key] = [$adding ? 'required' : 'sometimes', 'required', 'string', 'max:'.(CallLead::COLUMNS[$key] ?? CallLead::TEXT_MAX)];
        }
        $rules['name'][] = 'min:2';
        $rules['email'][] = 'email';
        if ($strict) {
            $rules['founded_on'][] = 'date_format:Y-m-d'; // the form has a date picker; an imported application says it in its own words
        }

        return $rules;
    }

    /**
     * The form asks solvency and readiness to partner apart; the application keeps them as one answer, a line each.
     *
     * @param  array<string, ?string>  $fields
     * @return array<string, ?string>
     */
    public static function compose(array $fields): array
    {
        $parts = array_values(array_filter(array_map(fn (string $k): string => trim((string) ($fields[$k] ?? '')), array_keys(CallLead::PARTS)), fn (string $v): bool => $v !== ''));
        if ($parts !== []) {
            $fields['liquidity'] = implode("\n", $parts);
        }

        return $fields;
    }
}
