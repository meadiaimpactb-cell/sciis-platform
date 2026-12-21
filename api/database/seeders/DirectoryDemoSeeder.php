<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EvaluationResult;
use App\Enums\ListingCategory;
use App\Enums\ListingDocumentType;
use App\Enums\ListingRequestType;
use App\Enums\ListingType;
use App\Enums\MembershipStatus;
use App\Enums\MembershipTier;
use App\Enums\OpportunityStatus;
use App\Enums\ProjectStage;
use App\Enums\ScanResult;
use App\Enums\UserType;
use App\Models\Document;
use App\Models\Listing;
use App\Models\ListingRequest;
use App\Models\Membership;
use App\Models\Opportunity;
use App\Models\TaxonomyTerm;
use App\Models\User;
use App\Services\Listings\ListingAvailability;
use App\Services\Listings\ListingEditor;
use App\Services\Listings\ListingRequestService;
use Database\Seeders\Support\DirectorySamples;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Synthetic directory (startups, opportunities, members of both tiers, requests) for local work: never in production.
 * Password of every account: `Password123!`. Safe to run again: existing entries are left alone.
 */
class DirectoryDemoSeeder extends Seeder
{
    private const PASSWORD = 'Password123!';

    public function run(ListingEditor $editor, ListingRequestService $requests, ListingAvailability $availability): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DirectoryDemoSeeder must not run in production (SEC-04).');

            return;
        }
        Notification::fake(); // no e-mails for invented people

        $staff = User::query()->staff()->whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))->first();
        if ($staff === null) {
            $this->command?->error('Run DemoSeeder first.');

            return;
        }
        $startupOwner = $this->user('startup@owner.test', 'نورة السالم (افتراضي)', UserType::EntrepreneurEntity, '+966555000101', 'startup');
        $owner = $this->user('waqf@owner.test', 'سلمان الراشد (افتراضي)', UserType::EntrepreneurEntity, '+966555000102', 'owner');
        $partner = $this->member('partner@investor.test', 'خالد المشارك (افتراضي)', '+966555000103', MembershipTier::Partner, ['real_estate', 'tech', 'waqf'], 5_000_000, $staff);
        $affiliate = $this->member('affiliate@investor.test', 'ليلى المنتسبة (افتراضي)', '+966555000104', MembershipTier::Affiliate, ['tech', 'education', 'heritage'], 500_000, $staff);
        $this->user('pending@investor.test', 'مستثمر بانتظار الاعتماد (افتراضي)', UserType::InvestorIndividual, '+966555000105');

        foreach ($this->startups() as $i => $s) {
            $this->listing($editor, $startupOwner, $staff, ListingType::Startup, null, DirectorySamples::startup($s), [
                'verified' => $i % 2 === 0 ? ['ask', 'funding', 'results', 'impact'] : ['impact'],
            ], 3.4 + ($i % 5) * 0.3, $i);
        }
        foreach ($this->opportunities() as $i => [$category, $s, $options]) {
            $this->listing($editor, $owner, $staff, ListingType::Opportunity, $category, DirectorySamples::opportunity($category->value, $s), $options + ['verified' => ['ask', 'impact', 'entity'], 'early_access' => false], 3.6 + ($i % 4) * 0.3, $i);
        }
        $this->requests($requests, $availability, $affiliate, $partner);
    }

    private function user(string $email, string $name, UserType $type, string $phone, ?string $workspace = null): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], ['type' => $type, 'name' => $name, 'phone' => $phone, 'password' => self::PASSWORD, 'locale' => 'ar']);
        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now(), 'phone_verified_at' => $user->phone_verified_at ?? now(), 'workspace' => $workspace])->save();
        if ($user->isInvestor()) {
            $user->investorProfile()->firstOrCreate([]);
            Membership::query()->firstOrCreate(['user_id' => $user->id], ['status' => MembershipStatus::Registered, 'tier_requested' => MembershipTier::Affiliate]);
        }

        return $user->refresh();
    }

    /** @param array<int, string> $focus */
    private function member(string $email, string $name, string $phone, MembershipTier $tier, array $focus, float $amount, User $staff): User
    {
        $user = $this->user($email, $name, UserType::InvestorIndividual, $phone);
        $terms = fn (string $group, array $keys): array => TaxonomyTerm::query()->group($group)->whereIn('key', $keys)->pluck('id')->all();
        $profile = $user->investorProfile;
        $profile->fill(['investor_kind' => 'individual', 'focus_areas' => $focus, 'annual_amount' => $amount, 'stage_preference' => 'growth', 'country' => 'السعودية', 'city' => 'الرياض', 'job_title' => 'مستثمر', 'directory_opt_in' => true, 'directory_bio' => 'مهتم بالمشاريع التي تقيس أثرها بانتظام.'])->save();
        $profile->regions()->sync($terms('regions', ['riyadh', 'qassim', 'makkah']));
        $profile->investmentTypes()->sync($terms('investment_types', ['equity', 'revenue_share']));
        $profile->update(['completion_percent' => $profile->computeCompletion()]);
        Membership::query()->where('user_id', $user->id)->first()?->fill([
            'status' => MembershipStatus::Approved, 'approved_at' => now(), 'approved_by' => $staff->id, 'terms_accepted_at' => now(), 'tier' => $tier, 'tier_requested' => $tier,
            'is_founding_partner' => $tier === MembershipTier::Partner, 'relationship_manager_id' => $tier === MembershipTier::Partner ? $staff->id : null, 'renews_on' => $tier === MembershipTier::Affiliate ? now()->addYear() : null,
        ])->save();

        return $user->refresh();
    }

    /** @param array<string, mixed> $doc @param array<string, mixed> $options */
    private function listing(ListingEditor $editor, User $owner, User $staff, ListingType $type, ?ListingCategory $category, array $doc, array $options, float $score, int $i): void
    {
        if (Listing::query()->where('name_ar', $doc['basics']['name_ar'])->exists()) {
            return;
        }
        $application = Opportunity::query()->create([
            'owner_user_id' => $owner->id, 'organization_id' => $owner->organization_id, 'name' => $doc['basics']['name_ar'], 'short_description' => $doc['basics']['tagline_ar'], 'stage' => ProjectStage::EarlyStage,
            'status' => OpportunityStatus::Eligible, 'funding_amount' => $doc['ask']['amount_sought'] ?? null,
        ]);
        $application->forceFill(['reference_no' => sprintf('D-%s-%04d', now()->format('Y'), $application->id), 'submitted_at' => now()->subDays(40), 'evaluation_result' => EvaluationResult::Eligible, 'evaluation_approved_at' => now()->subDays(12)])->save();

        $listing = $editor->createFor($application, $type, $category, $owner);
        $listing->forceFill(['draft' => $doc])->save();
        $editor->submit($listing, $owner, true);
        $editor->publish($listing, $staff, $options);
        $listing->forceFill([
            'score' => $score, 'score_readiness' => $score - 0.2, 'score_feasibility' => $score, 'score_impact' => min(5, $score + 0.3), 'evaluated_on' => now()->subDays(12), 'published_at' => now()->subDays(3 + $i * 5),
            'evaluation_summary_ar' => 'فريق متمكن ونموذج مجرّب. المطلوب متابعة تكلفة التوسع كل ربع.', 'evaluation_summary_en' => 'A capable team with a proven model. Expansion cost should be followed every quarter.',
            'availability' => ['days' => [['weekday' => 0, 'from' => '10:00', 'to' => '14:00'], ['weekday' => 1, 'from' => '10:00', 'to' => '14:00'], ['weekday' => 3, 'from' => '13:00', 'to' => '17:00']], 'formats' => ['video', 'in_person'], 'address' => 'مقر الشركة', 'meeting_url' => 'https://meet.example.com/sciis'],
        ])->save();
        $type === ListingType::Startup ? $this->pdf($listing, $owner, ListingDocumentType::Deck, 'العرض التعريفي', 'request') : $this->pdf($listing, $owner, ListingDocumentType::Memo, 'مذكرة المعلومات', 'request');
        $this->pdf($listing, $owner, ListingDocumentType::Summary, 'ملخص تنفيذي', 'members');
        if ($i < 3) {
            $listing->updates()->createMany([
                ['type' => 'update', 'title_ar' => 'افتتاح فرع جديد', 'title_en' => 'A new branch opens', 'body_ar' => 'بدأ التشغيل في مدينة جديدة هذا الشهر.', 'body_en' => 'Operations started in a new city this month.', 'published_on' => today()->subDays(9), 'status' => 'published', 'created_by' => $owner->id],
                ['type' => 'award', 'title_ar' => 'جائزة الابتكار الاجتماعي', 'title_en' => 'Social innovation award', 'published_on' => today()->subDays(70), 'status' => 'published', 'created_by' => $owner->id],
            ]);
        }
    }

    private function pdf(Listing $listing, User $owner, ListingDocumentType $type, string $title, string $access): void
    {
        $pages = array_map(fn (int $n): string => $listing->name_en.' - page '.$n, range(1, 6));
        $bytes = self::simplePdf($pages);
        $path = 'listing/'.$listing->id.'/demo-'.$type->value.'.pdf';
        Storage::disk('local')->put($path, $bytes);
        $document = Document::query()->create([
            'owner_user_id' => $owner->id, 'documentable_type' => 'listing', 'documentable_id' => $listing->id, 'kind' => $type->documentKind(), 'title' => $title, 'disk' => 'local', 'path' => $path, 'mime' => 'application/pdf',
            'size_bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'encrypted' => false, 'sensitivity' => 'confidential', 'status' => 'accepted', 'version' => 1, 'scan_result' => ScanResult::Clean, 'scanned_at' => now(),
        ]);
        $listing->listingDocuments()->create(['document_id' => $document->id, 'type' => $type, 'access' => $access, 'allow_download' => $access === 'members', 'is_current' => true]);
    }

    /** A small valid PDF, one line per page. @param array<int, string> $lines */
    public static function simplePdf(array $lines): string
    {
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
        $kids = [];
        $n = 4;
        foreach ($lines as $line) {
            $stream = 'BT /F1 34 Tf 60 300 Td ('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line).') Tj ET';
            $objects[$n] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 960 540] /Resources << /Font << /F1 3 0 R >> >> /Contents '.($n + 1).' 0 R >>';
            $objects[$n + 1] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
            $kids[] = $n.' 0 R';
            $n += 2;
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
    }

    private function requests(ListingRequestService $requests, ListingAvailability $availability, User $affiliate, User $partner): void
    {
        $startups = Listing::query()->published()->ofType(ListingType::Startup)->with('opportunity.owner')->orderBy('id')->limit(3)->get();
        if ($startups->count() < 3 || $affiliate->id === null || ListingRequest::query()->exists()) {
            return;
        }
        $consents = ['consent_confidentiality' => true, 'consent_identity' => true];
        $accepted = $requests->create($startups[0], $affiliate, ListingRequestType::Deck, $consents + ['note' => 'أهتم بقطاع الصحة وأبحث عن جولة مناسبة هذا العام.']);
        $requests->accept($accepted, $startups[0]->opportunity->owner, ['access_days' => 14]);
        $requests->create($startups[1], $affiliate, ListingRequestType::Deck, $consents);
        $slots = collect($availability->slots($startups[0]))->flatMap(fn (array $d): array => $d['slots'])->take(3)->values()->all();
        if ($slots !== []) {
            $requests->create($startups[0], $partner, ListingRequestType::Pitch, $consents + ['format' => 'video', 'slots' => $slots, 'topics' => ['business_model', 'impact']]);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function startups(): array
    {
        return [
            [],
            ['name_ar' => 'مسار التعلّم', 'name_en' => 'Masar Learning', 'tagline_ar' => 'دعم دراسي مخصص لطلاب المدارس في القرى', 'tagline_en' => 'Personal study support for pupils in villages', 'sector' => 'education', 'region' => 'asir', 'city' => 'أبها', 'stage' => 'seed', 'founded' => 2023, 'team' => 11, 'round' => 'seed', 'amount' => 2_500_000, 'committed' => 400_000, 'ticket' => 100_000, 'rounds' => [[2024, 'pre_seed', 600_000]], 'revenue' => [180_000, 520_000], 'customers' => [400, 1_900], 'areas' => ['education_access'], 'indicator' => ['طلاب تحسنت نتائجهم', 'Pupils with better results', 0, 5_000, 1_900, 'طالب', 'pupils']],
            ['name_ar' => 'تدوير', 'name_en' => 'Tadweer Loop', 'tagline_ar' => 'جمع النفايات المنزلية وفرزها مع الجمعيات المحلية', 'tagline_en' => 'Household waste collection and sorting with local associations', 'sector' => 'circular_economy', 'region' => 'eastern', 'city' => 'الدمام', 'stage' => 'expansion', 'founded' => 2019, 'team' => 62, 'raising' => false, 'rounds' => [[2020, 'seed', 1_200_000], [2022, 'series_a', 7_500_000], [(int) now()->year, 'series_b', 21_000_000]], 'revenue' => [3_200_000, 6_900_000, 12_400_000], 'customers' => [12_000, 31_000, 58_000], 'areas' => ['climate', 'jobs'], 'indicator' => ['أطنان أُعيد تدويرها', 'Tonnes recycled', 2_000, 40_000, 23_500, 'طن', 'tonnes']],
            ['name_ar' => 'تمكين للتوظيف', 'name_en' => 'Tamkeen Jobs', 'tagline_ar' => 'توظيف ذوي الإعاقة في وظائف مرنة', 'tagline_en' => 'Flexible jobs for people with disabilities', 'sector' => 'employment', 'region' => 'riyadh', 'city' => 'الرياض', 'stage' => 'growth', 'founded' => 2020, 'team' => 31, 'round' => 'series_a', 'amount' => 9_000_000, 'committed' => 6_300_000, 'ticket' => 500_000, 'rounds' => [[2021, 'seed', 1_900_000, false]], 'revenue' => [900_000, 2_100_000, 4_800_000], 'customers' => [60, 140, 290], 'areas' => ['jobs', 'inclusion'], 'indicator' => ['موظفون أكملوا 12 شهرًا', 'People employed for 12 months', 0, 3_000, 1_240, 'موظف', 'people']],
            ['name_ar' => 'حصاد الواحة', 'name_en' => 'Oasis Harvest', 'tagline_ar' => 'بيع مباشر لمنتجات المزارع الصغيرة', 'tagline_en' => 'Direct sales for small farms', 'sector' => 'food_security', 'region' => 'madinah', 'city' => 'المدينة المنورة', 'stage' => 'seed', 'founded' => 2022, 'team' => 17, 'round' => 'seed', 'amount' => 3_200_000, 'committed' => 1_000_000, 'ticket' => 150_000, 'rounds' => [[2023, 'pre_seed', 750_000]], 'revenue' => [310_000, 980_000], 'customers' => [80, 240], 'areas' => ['poverty', 'jobs'], 'indicator' => ['مزارعون زاد دخلهم', 'Farmers with higher income', 0, 900, 240, 'مزارع', 'farmers']],
            ['name_ar' => 'حِرفة', 'name_en' => 'Hirfa', 'tagline_ar' => 'سوق إلكتروني للحرفيات السعوديات', 'tagline_en' => 'An online market for Saudi craftswomen', 'sector' => 'culture_heritage', 'region' => 'makkah', 'city' => 'الطائف', 'stage' => 'growth', 'founded' => 2020, 'team' => 19, 'raising' => false, 'rounds' => [[2021, 'seed', 1_100_000], [2024, 'bridge', 1_300_000]], 'revenue' => [700_000, 1_450_000, 2_300_000], 'customers' => [350, 800, 1_450], 'areas' => ['jobs', 'inclusion'], 'indicator' => ['حرفيات لهن دخل منتظم', 'Craftswomen with regular income', 0, 2_500, 1_450, 'حرفية', 'craftswomen']],
        ];
    }

    /** @return array<int, array{0: ListingCategory, 1: array<string, mixed>, 2: array<string, mixed>}> */
    private function opportunities(): array
    {
        return [
            [ListingCategory::RealEstate, [], []],
            [ListingCategory::RealEstate, ['name_ar' => 'مركز مجتمعي متعدد الخدمات', 'name_en' => 'Multi-service community centre', 'tagline_ar' => 'عيادة وحضانة ومساحة عمل تحت سقف واحد', 'tagline_en' => 'A clinic, a nursery and a workspace in one building', 'region' => 'makkah', 'city' => 'جدة', 'amount' => 9_500_000, 'committed' => 8_800_000, 'ticket' => 250_000, 'days' => 10, 'return' => [5, 7], 'indicator' => ['مستفيدون من خدمات المركز سنويًا', 'People served yearly', 0, 20_000, 4_000, 'مستفيد', 'people']], []],
            [ListingCategory::Waqf, ['name_ar' => 'تطوير أرض وقفية تجارية', 'name_en' => 'Commercial waqf land development', 'tagline_ar' => 'معارض ومكاتب يعود ريعها إلى تعليم الأيتام', 'tagline_en' => 'Shops and offices whose income pays for the education of orphans', 'value_ar' => 'كل مليون ريال يموّل تعليم 14 يتيمًا كل عام.', 'value_en' => 'Every SAR 1 million pays for the education of 14 orphans a year.', 'entity' => 'waqf', 'entity_ar' => 'وقف البر (افتراضي)', 'entity_en' => 'Al Birr Waqf', 'region' => 'madinah', 'city' => 'المدينة المنورة', 'amount' => 32_000_000, 'committed' => 9_000_000, 'ticket' => 2_000_000, 'return' => [7, 9], 'tenor' => 240, 'indicator' => ['أيتام يتلقون تعليمًا ممولًا', 'Orphans in funded education', 60, 450, 130, 'يتيم', 'orphans']], []],
            [ListingCategory::Waqf, ['name_ar' => 'محفظة أوقاف صحية', 'name_en' => 'Health waqf portfolio', 'tagline_ar' => 'أصول مدرة تموّل علاج المحتاجين', 'tagline_en' => 'Income assets that pay for treatment', 'entity' => 'waqf', 'entity_ar' => 'وقف العافية (افتراضي)', 'entity_en' => 'Al Afiya Waqf', 'region' => 'riyadh', 'amount' => 50_000_000, 'committed' => 12_000_000, 'ticket' => 5_000_000, 'return' => [6, 8], 'indicator' => ['مرضى عولجوا', 'Patients treated', 0, 3_000, 700, 'مريض', 'patients']], ['audience' => Listing::AUDIENCE_PARTNERS]],
            [ListingCategory::HeritageTourism, ['name_ar' => 'ترميم قرية تراثية وتشغيلها', 'name_en' => 'Heritage village restoration', 'tagline_ar' => 'نُزُل ومتحف ومسار حرفي يديره أهل القرية', 'tagline_en' => 'An inn, a museum and a craft trail run by the villagers', 'entity' => 'company', 'entity_ar' => 'شركة تراث الجبل (افتراضي)', 'entity_en' => 'Mountain Heritage Co.', 'region' => 'asir', 'city' => 'رجال ألمع', 'amount' => 14_000_000, 'committed' => 3_500_000, 'ticket' => 500_000, 'return' => [8, 11], 'areas' => ['jobs'], 'indicator' => ['وظائف لأهل القرية', 'Jobs for villagers', 12, 85, 31, 'وظيفة', 'jobs']], []],
            [ListingCategory::Professional, ['name_ar' => 'معهد الطاقة المتجددة المهني', 'name_en' => 'Renewable energy institute', 'tagline_ar' => 'تأهيل 600 فني سنويًا بعقود توظيف مسبقة', 'tagline_en' => '600 technicians trained a year with jobs agreed in advance', 'entity' => 'company', 'entity_ar' => 'شركة مهارات الطاقة (افتراضي)', 'entity_en' => 'Energy Skills Co.', 'region' => 'eastern', 'city' => 'الجبيل', 'amount' => 11_000_000, 'committed' => 2_200_000, 'ticket' => 300_000, 'return' => [9, 12], 'areas' => ['jobs', 'education_access'], 'indicator' => ['خريجون موظفون خلال 6 أشهر', 'Graduates employed within 6 months', 0, 1_800, 410, 'خريج', 'graduates']], []],
            [ListingCategory::Professional, ['name_ar' => 'أكاديمية الضيافة', 'name_en' => 'Hospitality academy', 'tagline_ar' => 'تدريب مهني للشباب في الفنادق', 'tagline_en' => 'Vocational training for young people in hotels', 'entity' => 'association', 'entity_ar' => 'جمعية مهن (افتراضي)', 'entity_en' => 'Mihan Association', 'region' => 'makkah', 'city' => 'مكة المكرمة', 'amount' => 4_000_000, 'committed' => 4_000_000, 'ticket' => 200_000, 'return' => [4, 6], 'indicator' => ['متدربون حصلوا على وظيفة', 'Trainees in a job', 0, 700, 700, 'متدرب', 'trainees']], ['deal_status' => 'funded']],
        ];
    }
}
