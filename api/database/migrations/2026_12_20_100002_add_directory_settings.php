<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * DIR / REQ — settings of the directory, the member tiers and the investor requests. Inserted only when missing so an
 * environment keeps any value already set; fresh installs get the same rows from SettingsSeeder.
 */
return new class extends Migration
{
    /** @var array<int, array{0: string, 1: mixed, 2: string, 3: string, 4: bool}> */
    private array $rows = [
        ['modules.membership', true, 'modules', 'تشغيل صفحة «العضوية» وفئتي العضوية (المستثمر المشارك / المنتسب) في الموقع', true],
        ['modules.startups', true, 'modules', 'تشغيل دليل «الشركات الناشئة» في الموقع', true],
        ['modules.opportunities', true, 'modules', 'تشغيل قسم «فرص الأثر» وتصنيفاته في الموقع', true],
        ['modules.requests', true, 'modules', 'تشغيل طلبات العرض التعريفي وعرض 10 دقائق وإبداء الاهتمام', true],
        ['modules.network', true, 'modules', 'تشغيل دليل الأعضاء واللقاءات الثنائية', true],
        ['directory.startups_public', true, 'directory', 'إظهار أسماء الشركات الناشئة وملفاتها التعريفية للزائر (إيقافه يجعل الأسماء للأعضاء فقط)', true],
        ['directory.early_access_days', 3, 'directory', 'عدد أيام الاطلاع المبكر للمستثمر المشارك على الفرص الجديدة قبل بقية الأعضاء (0 = معطّل)', true],
        ['directory.closing_soon_days', 14, 'directory', 'تظهر الفرصة بحالة «تُغلق قريبًا» قبل تاريخ إغلاقها بهذا العدد من الأيام', false],
        ['directory.stale_after_days', 120, 'directory', 'بعد هذا العدد من الأيام دون تحديث يظهر «قد تكون البيانات غير محدثة» وتُذكَّر الشركة (0 = معطّل)', false],
        ['directory.updates_require_review', true, 'directory', 'مراجعة المجلس لأخبار وتحديثات الشركات قبل نشرها في ملفها', false],
        ['directory.visibility_limits', [], 'directory', 'الحد الأعلى لظهور حقول الملف العام بصيغة JSON، مثل {"startup.results.revenue": "request"}. المستويات: public ثم members ثم request', false],
        ['requests.reply_working_days', 5, 'requests', 'مهلة رد الشركة على الطلب (أيام عمل)', true],
        ['requests.deck_access_days', 14, 'requests', 'مدة الوصول إلى العرض التعريفي بعد قبول الطلب (أيام)', true],
        ['requests.affiliate_deck_quota', 5, 'requests', 'عدد طلبات العرض التعريفي للمستثمر المنتسب في الشهر (0 = بلا حد)', true],
        ['requests.affiliate_pitch_quota', 2, 'requests', 'عدد طلبات عرض 10 دقائق للمستثمر المنتسب في الشهر (0 = بلا حد)', true],
        ['requests.pitch_review', 'all', 'requests', 'مراجعة منسق المجلس لطلبات عرض 10 دقائق قبل وصولها إلى الشركة: all (الكل) | affiliate (المنتسبون فقط) | none (دون مراجعة)', false],
        ['requests.reschedule_hours', 24, 'requests', 'آخر موعد لإعادة جدولة الاجتماع أو إلغائه قبل بدايته (ساعات)', true],
        ['requests.rerequest_days', 90, 'requests', 'المدة قبل إمكانية إعادة الطلب بعد الاعتذار (أيام)', true],
        ['requests.pitch_minutes', 10, 'requests', 'مدة العرض القصير (دقائق)', true],
        ['requests.slot_minutes', 30, 'requests', 'مدة الموعد المحجوز كاملًا مع الأسئلة (دقائق)', true],
        ['requests.slots_days_ahead', 21, 'requests', 'عدد الأيام القادمة التي تُعرض منها المواعيد المتاحة', false],
        ['requests.consent_version', '1.0', 'requests', 'إصدار نصي السرية ومشاركة الهوية في نماذج الطلب — ارفعه عند كل تعديل على النصين', true],
        ['membership.founding_free', true, 'membership', 'العضوية مجانية في المرحلة التأسيسية: لا يُطلب الاشتراك السنوي من المنتسب', true],
        ['membership.affiliate_fee', 10000, 'membership', 'الاشتراك السنوي للمستثمر المنتسب (ريال)', true],
        ['membership.partner_minimum', 1000000, 'membership', 'الحد الأدنى لمساهمة المستثمر المشارك (ريال)', true],
        ['membership.founding_seats', 7, 'membership', 'عدد مقاعد الشركاء المؤسسين', true],
        ['membership.founding_seats_min', 5, 'membership', 'الحد الأدنى من الشركاء المؤسسين لاكتمال التأسيس', true],
        ['membership.min_completion', 80, 'membership', 'نسبة اكتمال الملف الاستثماري المطلوبة قبل إرسال طلب العضوية (%)', true],
        ['membership.benefits_approved', false, 'membership', 'اعتُمد جدول مزايا العضوية رسميًا (عند إيقافه تظهر ملاحظة «المزايا مقترحة حتى اعتمادها»)', true],
        ['network.affiliate_limit', 12, 'network', 'عدد الأعضاء الذين يراهم المستثمر المنتسب في دليل الأعضاء (0 = بلا حد)', false],
    ];

    public function up(): void
    {
        $now = now();
        DB::table('settings')->insertOrIgnore(array_map(fn (array $r): array => [
            'key' => $r[0], 'value' => json_encode($r[1]), 'group' => $r[2], 'description' => $r[3], 'is_public' => $r[4],
            'created_at' => $now, 'updated_at' => $now,
        ], $this->rows));

        Cache::forget('sciis.settings.all');
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_column($this->rows, 0))->delete();
        Cache::forget('sciis.settings.all');
    }
};
