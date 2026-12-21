<?php

declare(strict_types=1);

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/**
 * Default copy of the public pages, 2026-12-20: shorter sentences without dashes, and review times stated once. A stored
 * value is replaced only while it still equals the previous default, so copy edited in admin → content is never touched.
 */
return new class extends Migration
{
    /** previous default => new default */
    private const COPY = [
        'منصة وطنية تربط المستثمرين الاجتماعيين المعتمدين بفرص ذات أثر اجتماعي قابل للقياس في السعودية: تقييم مستقل، ترشيح شفاف، وموافقة مزدوجة — بلا وساطة مالية.' => 'منصة وطنية تربط المستثمرين الاجتماعيين المعتمدين بفرص ذات أثر اجتماعي قابل للقياس في السعودية: تقييم مستقل، ترشيح شفاف، وموافقة مزدوجة، بلا وساطة مالية.',
        'منصة المجلس السعودي للمستثمرين الاجتماعيين تربط المستثمرين المعتمدين بفرص اجتماعية مُقيَّمة بمعايير واضحة، وتدير رحلة الربط من أول اهتمام حتى التواصل المباشر — بشفافية، وبدون وساطة مالية.' => 'منصة المجلس السعودي للمستثمرين الاجتماعيين تربط المستثمرين المعتمدين بفرص اجتماعية مُقيَّمة بمعايير واضحة، وتدير رحلة الربط من أول اهتمام حتى التواصل المباشر، بشفافية ودون وساطة مالية.',
        'اختر المسار المناسب لك — ولكل مسار رحلة واضحة ومتطلبات محددة.' => 'اختر المسار المناسب لك، ولكل مسار رحلة واضحة ومتطلبات محددة.',
        'GIIN — الشبكة العالمية للاستثمار المؤثر' => 'الشبكة العالمية للاستثمار المؤثر (GIIN)',
        'فرص مُقيَّمة بمعايير معلنة، وترشيحات تطابق اهتماماتك، ومتابعة للأثر بعد الربط — ضمن شبكة من المستثمرين الاجتماعيين.' => 'فرص مُقيَّمة بمعايير معلنة، وترشيحات تطابق اهتماماتك، ومتابعة للأثر بعد الربط، ضمن شبكة من المستثمرين الاجتماعيين.',
        'قدّم مشروعك عبر نموذج موحّد، واحصل على تقييم مهني بملاحظات واضحة، وتواصل مع مستثمرين مهتمين فعلًا بمجالك — بموافقتك أولًا.' => 'قدّم مشروعك عبر نموذج موحّد، واحصل على تقييم مهني بملاحظات واضحة، وتواصل مع مستثمرين مهتمين فعلًا بمجالك، وبموافقتك أولًا.',
        'اكتمال الطلب ووقوعه ضمن نطاق المنصة — خلال 5 أيام عمل.' => 'اكتمال الطلب ووقوعه ضمن نطاق المنصة.',
        'إن وُجدت نواقص، تصلك قائمة واضحة بما هو مطلوب — مهلة 14 يومًا.' => 'إن وُجدت نواقص، تصلك قائمة واضحة بما هو مطلوب.',
        'مقيّمان مستقلان يسجّلان الدرجات على ثلاثة محاور — خلال 10 أيام عمل.' => 'مقيّمان مستقلان يسجّلان الدرجات على ثلاثة محاور.',
        'The SCII platform connects accredited investors with impact opportunities evaluated against clear criteria, and manages the journey from first interest to direct connection — transparently and without financial intermediation.' => 'The SCII platform connects accredited investors with impact opportunities evaluated against clear criteria, and manages the journey from first interest to direct connection, transparently and without financial intermediation.',
        'Choose your path — each has a clear journey and defined requirements.' => 'Choose your path. Each has a clear journey and defined requirements.',
        'Impact is the measurable positive change in the lives of beneficiaries or the community caused by the project, evidenced by indicators with a baseline, a target and a clear data source. Impact is not an intention or a slogan — it is a result that is measured, tracked and verified.' => 'Impact is the measurable positive change in the lives of beneficiaries or the community caused by the project, evidenced by indicators with a baseline, a target and a clear data source. Impact is not an intention or a slogan. It is a result that is measured, tracked and verified.',
        'GIIN — Global Impact Investing Network' => 'Global Impact Investing Network (GIIN)',
        'Opportunities evaluated against published criteria, nominations matched to your interests and impact follow-up after connection — within a network of impact investors.' => 'Opportunities evaluated against published criteria, nominations matched to your interests and impact follow-up after connection, within a network of impact investors.',
        'Submit your project through one unified form, receive a professional evaluation with clear feedback and connect with investors genuinely interested in your field — with your consent first.' => 'Submit your project through one unified form, receive a professional evaluation with clear feedback and connect with investors genuinely interested in your field, with your consent first.',
        'Completeness and scope — within 5 working days.' => 'Completeness and scope.',
        'If anything is missing you get a clear list — 14-day window.' => 'If anything is missing you get a clear list.',
        'Two independent evaluators score three axes — within 10 working days.' => 'Two independent evaluators score three axes.',
    ];

    /** for-entrepreneurs → stages → sla: previous default => new default */
    private const TIMES = [
        '5 أيام' => 'خلال 5 أيام عمل',
        '14 يومًا' => 'مهلة 14 يومًا',
        '10 أيام' => 'خلال 10 أيام عمل',
        '5 days' => 'Within 5 working days',
        '14 days' => '14 days to complete it',
        '10 days' => 'Within 10 working days',
    ];

    public function up(): void
    {
        $this->swap(self::COPY, self::TIMES);
    }

    public function down(): void
    {
        $this->swap(array_flip(self::COPY), array_flip(self::TIMES));
    }

    /**
     * @param  array<string, string>  $copy
     * @param  array<string, string>  $times
     */
    private function swap(array $copy, array $times): void
    {
        foreach (Page::query()->whereIn('slug', ['home', 'about', 'impact-investing', 'for-investors', 'for-entrepreneurs'])->get() as $page) {
            $meta = $page->meta;
            if (! is_array($meta) || ! is_array($meta['sections'] ?? null)) {
                continue;
            }
            $before = $meta;
            array_walk_recursive($meta['sections'], function (mixed &$value, int|string $key) use ($copy, $times): void {
                if (is_string($value)) {
                    $value = $key === 'sla' ? ($times[$value] ?? $value) : ($copy[$value] ?? $value);
                }
            });
            if ($meta !== $before) {
                $page->forceFill(['meta' => $meta])->save();
            }
        }
    }
};
