<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\DealStatus;
use App\Enums\EntityType;
use App\Enums\IndicatorFrequency;
use App\Enums\ListingCategory;
use App\Enums\ListingInstrument;
use App\Enums\ListingStage;
use App\Enums\ListingType;
use App\Enums\RoundType;
use App\Models\ImpactIndicator;
use App\Models\Listing;
use App\Models\Opportunity;
use App\Support\ListingFields;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * ENT — shape of a profile document: validation of each section (a draft may be incomplete), what must be filled before
 * it can be sent for review, and the first draft built from the application so the owner does not type it twice.
 */
class ListingContent
{
    /** @return array<string, mixed> Laravel rules of one section (keys relative to the section) */
    public function rules(Listing $listing, string $section, ?ListingCategory $category = null): array
    {
        $money = ['nullable', 'numeric', 'min:0', 'max:9999999999999'];
        $percent = ['nullable', 'numeric', 'min:0', 'max:100'];
        $date = ['nullable', 'date_format:Y-m-d'];
        $year = ['nullable', 'integer', 'min:1900', 'max:'.(now()->year + 1)];
        $url = ['nullable', 'url:http,https', 'max:500'];
        $bi = fn (string $key, int $max): array => [$key.'_ar' => ['nullable', 'string', "max:{$max}"], $key.'_en' => ['nullable', 'string', "max:{$max}"]];
        $geo = ['lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180']];
        $term = fn (string $group): array => ['nullable', 'string', Rule::exists('taxonomy_terms', 'key')->where('group', $group)];
        $image = ['nullable', 'string', 'max:255', 'starts_with:listings/'.$listing->uuid.'/'];
        $asOf = ['as_of' => [...$date, 'before_or_equal:today']];
        $startup = $listing->type === ListingType::Startup;

        return match ($section) {
            'basics' => $bi('name', 190) + $bi('tagline', 280) + [
                'region' => $term('regions'), 'stage' => ['nullable', Rule::in(ListingStage::values())], 'city' => ['nullable', 'string', 'max:100'],
                'website' => $url, 'linkedin' => $url, 'x' => $url, 'instagram' => $url, 'youtube' => $url,
                'logo' => $image, 'cover' => $image,
                'impact_areas' => ['nullable', 'array', 'max:6'], 'impact_areas.*' => $term('causes'),
                'sector' => $term('sectors'),
            ] + ($startup
                ? ['founded_year' => $year, 'team_size' => ['nullable', 'integer', 'min:1', 'max:1000000']]
                : ['category' => ['nullable', Rule::in(ListingCategory::values())], 'entity_type' => ['nullable', Rule::in(EntityType::values())]]),
            'overview' => $bi('about', 3000) + $bi('problem', 2000) + $bi('solution', 2000)
                + ($startup ? $bi('business_model', 2000) + [
                    'milestones' => ['nullable', 'array', 'max:30'], 'milestones.*.date' => $date,
                    'milestones.*.title_ar' => ['required', 'string', 'max:190'], 'milestones.*.title_en' => ['nullable', 'string', 'max:190'],
                ] : $bi('added_value', 220)),
            'ask' => [
                'is_raising' => ['nullable', 'boolean'],
                'round_type' => ['nullable', Rule::in(RoundType::values())], 'instrument' => ['nullable', Rule::in(ListingInstrument::values())],
                'amount_sought' => $money, 'amount_committed' => $money, 'min_ticket' => $money, 'max_ticket' => [...$money, 'gte:min_ticket'],
                'expected_return_min' => $percent, 'expected_return_max' => $percent, 'tenor_months' => ['nullable', 'integer', 'min:1', 'max:600'],
                'closes_on' => $date, 'valuation' => $money, 'valuation_kind' => ['nullable', 'in:pre_money,post_money,cap'],
                'use_of_funds' => ['nullable', 'array', 'max:5'], 'use_of_funds.*.item_ar' => ['required', 'string', 'max:120'], 'use_of_funds.*.item_en' => ['nullable', 'string', 'max:120'], 'use_of_funds.*.percent' => ['required', 'numeric', 'min:0', 'max:100'],
                'committed_investors' => ['nullable', 'array', 'max:30'], 'committed_investors.*.name' => ['required', 'string', 'max:150'], 'committed_investors.*.consent' => ['nullable', 'boolean'],
                'timeline' => ['nullable', 'array', 'max:12'], 'timeline.*.date' => $date, 'timeline.*.title_ar' => ['required', 'string', 'max:190'], 'timeline.*.title_en' => ['nullable', 'string', 'max:190'],
            ] + $bi('investor_gets', 1000) + $asOf,
            'funding' => [
                'rounds' => ['nullable', 'array', 'max:30'], 'rounds.*.date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'rounds.*.round_type' => ['required', Rule::in(RoundType::values())],
                'rounds.*.amount' => $money, 'rounds.*.instrument' => ['nullable', Rule::in(ListingInstrument::values())],
                'rounds.*.lead_investor' => ['nullable', 'string', 'max:150'], 'rounds.*.investors' => ['nullable', 'array', 'max:30'], 'rounds.*.investors.*' => ['string', 'max:150'],
                'rounds.*.investors_consent' => ['nullable', 'boolean'], 'rounds.*.source_url' => $url,
                'grants' => ['nullable', 'array', 'max:30'], 'grants.*.name_ar' => ['required', 'string', 'max:190'], 'grants.*.name_en' => ['nullable', 'string', 'max:190'],
                'grants.*.source' => ['nullable', 'string', 'max:190'], 'grants.*.amount' => $money, 'grants.*.year' => $year,
                'cap_table' => ['nullable', 'array', 'max:15'], 'cap_table.*.holder_ar' => ['required', 'string', 'max:120'], 'cap_table.*.holder_en' => ['nullable', 'string', 'max:120'], 'cap_table.*.percent' => ['required', 'numeric', 'min:0', 'max:100'],
            ] + $asOf,
            'results' => [
                'years' => ['nullable', 'array', 'max:15'], 'years.*.year' => ['required', 'integer', 'min:1990', 'max:'.(now()->year + 1), 'distinct'],
                'years.*.revenue' => $money, 'years.*.gross_margin' => ['nullable', 'numeric', 'between:-100,100'], 'years.*.customers' => ['nullable', 'integer', 'min:0'], 'years.*.beneficiaries' => ['nullable', 'integer', 'min:0'],
                'years.*.burn' => $money, 'years.*.runway_months' => ['nullable', 'integer', 'min:0', 'max:240'], 'years.*.note' => ['nullable', 'string', 'max:190'],
            ] + $asOf,
            'impact' => [
                'indicators' => ['nullable', 'array', 'max:12'],
                'indicators.*.title_ar' => ['required', 'string', 'max:190'], 'indicators.*.title_en' => ['nullable', 'string', 'max:190'],
                'indicators.*.unit_ar' => ['nullable', 'string', 'max:60'], 'indicators.*.unit_en' => ['nullable', 'string', 'max:60'],
                'indicators.*.baseline' => ['nullable', 'numeric'], 'indicators.*.target' => ['nullable', 'numeric'], 'indicators.*.current' => ['nullable', 'numeric'],
                'indicators.*.source_ar' => ['nullable', 'string', 'max:190'], 'indicators.*.source_en' => ['nullable', 'string', 'max:190'],
                'indicators.*.frequency' => ['nullable', Rule::in(IndicatorFrequency::values())], 'indicators.*.last_reading_on' => [...$date, 'before_or_equal:today'],
                'sdgs' => ['nullable', 'array', 'max:17'], 'sdgs.*' => $term('sdgs'),
                'vision_tags' => ['nullable', 'array', 'max:8'], 'vision_tags.*' => ['string', Rule::in(array_keys((array) trans('listings.vision_tags', [], 'ar')))],
            ] + $bi('beneficiaries', 1000) + $asOf,
            'team' => [
                'members' => ['nullable', 'array', 'max:30'], 'members.*.group' => ['required', 'in:founder,board,advisor'], 'members.*.name' => ['required', 'string', 'max:120'],
                'members.*.role_ar' => ['nullable', 'string', 'max:120'], 'members.*.role_en' => ['nullable', 'string', 'max:120'], 'members.*.bio_ar' => ['nullable', 'string', 'max:600'], 'members.*.bio_en' => ['nullable', 'string', 'max:600'],
                'members.*.photo' => $image, 'members.*.linkedin' => $url,
                'headcount' => ['nullable', 'array', 'max:15'], 'headcount.*.year' => ['required', 'integer', 'min:1990', 'max:'.(now()->year + 1), 'distinct'], 'headcount.*.count' => ['required', 'integer', 'min:0', 'max:1000000'],
                'jobs' => ['nullable', 'array', 'max:20'], 'jobs.*.title_ar' => ['required', 'string', 'max:190'], 'jobs.*.title_en' => ['nullable', 'string', 'max:190'], 'jobs.*.url' => $url,
            ] + $asOf,
            'contact' => [
                'public_email' => ['nullable', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:30'],
                'founder_name' => ['nullable', 'string', 'max:120'], 'founder_email' => ['nullable', 'email', 'max:190'], 'founder_phone' => ['nullable', 'string', 'max:30'],
            ] + $bi('address', 300) + $geo,
            'fact_sheet' => $this->factSheetRules($category ?? $listing->category, $money, $percent) + $asOf,
            'financials' => $bi('structure', 2000) + $bi('return_profile', 2000) + $bi('cash_flow', 2000) + $bi('exit', 2000) + [
                'assumptions' => ['nullable', 'array', 'max:15'], 'assumptions.*.label_ar' => ['required', 'string', 'max:150'], 'assumptions.*.label_en' => ['nullable', 'string', 'max:150'], 'assumptions.*.value' => ['nullable', 'string', 'max:150'],
            ] + $asOf,
            'entity' => $bi('name', 190) + $bi('about', 2000) + $bi('governance', 1500) + [
                'license_no' => ['nullable', 'string', 'max:60'], 'registration' => ['nullable', 'string', 'max:60'],
                'past_projects' => ['nullable', 'array', 'max:15'], 'past_projects.*.title_ar' => ['required', 'string', 'max:190'], 'past_projects.*.title_en' => ['nullable', 'string', 'max:190'], 'past_projects.*.year' => $year,
            ] + $asOf,
            'risks' => [
                'items' => ['nullable', 'array', 'max:12'], 'items.*.risk_ar' => ['required', 'string', 'max:400'], 'items.*.risk_en' => ['nullable', 'string', 'max:400'],
                'items.*.mitigation_ar' => ['nullable', 'string', 'max:600'], 'items.*.mitigation_en' => ['nullable', 'string', 'max:600'],
            ],
            'location' => $bi('address', 300) + $geo,
            default => [],
        };
    }

    /** @param array<int, string> $money @param array<int, string> $percent @return array<string, mixed> */
    private function factSheetRules(?ListingCategory $category, array $money, array $percent): array
    {
        $rules = [];
        foreach (ListingFields::factSheet($category) as $key => $spec) {
            if ($spec['kind'] === 'text') {
                $rules[$key.'_ar'] = ['nullable', 'string', 'max:400'];
                $rules[$key.'_en'] = ['nullable', 'string', 'max:400'];

                continue;
            }
            $rules[$key] = match ($spec['kind']) {
                'percent' => $percent,
                'choice' => ['nullable', Rule::in($spec['choices'])],
                default => $money,
            };
        }

        return $rules;
    }

    // ---------------------------------------------------------------- completeness

    /**
     * What is still missing before the profile can be reviewed.
     *
     * @param  array<string, mixed>  $doc
     * @return array{percent: int, missing: array<int, array{key: string, section: string, label: string}>}
     */
    public function completeness(ListingType $type, array $doc): array
    {
        $checks = $this->checks($type, $doc);
        $missing = [];
        foreach ($checks as $key => [$section, $ok]) {
            if (! $ok) {
                $missing[] = ['key' => $key, 'section' => $section, 'label' => __('listings.required.'.$key)];
            }
        }

        return ['percent' => (int) round(100 * (count($checks) - count($missing)) / max(1, count($checks))), 'missing' => $missing];
    }

    /** An opportunity announced as «قريبًا» needs its identity only; the terms are completed before it opens. */
    public const ANNOUNCE_NEEDS = ['name', 'tagline', 'region', 'category'];

    /**
     * The same list for a given status of the opportunity.
     *
     * @param  array<string, mixed>  $doc
     * @return array<int, array{key: string, section: string, label: string}>
     */
    public function missingFor(ListingType $type, array $doc, DealStatus $status): array
    {
        $missing = $this->completeness($type, $doc)['missing'];

        return $type === ListingType::Opportunity && $status === DealStatus::ComingSoon
            ? array_values(array_filter($missing, fn (array $m): bool => in_array($m['key'], self::ANNOUNCE_NEEDS, true)))
            : $missing;
    }

    /** @param array<string, mixed> $doc @return array<string, array{0: string, 1: bool}> */
    private function checks(ListingType $type, array $doc): array
    {
        $v = fn (string $path): mixed => data_get($doc, $path);
        $has = fn (string ...$paths): bool => collect($paths)->every(fn (string $p): bool => filled($v($p)));
        $startup = $type === ListingType::Startup;
        $raising = ! $startup || (bool) $v('ask.is_raising');
        $use = collect((array) $v('ask.use_of_funds'));

        $checks = [
            'name' => ['basics', $has('basics.name_ar')],
            'tagline' => ['basics', $has('basics.tagline_ar')],
            'region' => ['basics', $has('basics.region')],
            'city' => ['basics', $has('basics.city')],
        ];
        $checks += $startup ? [
            'sector' => ['basics', $has('basics.sector')],
            'stage' => ['basics', $has('basics.stage')],
            'founded_year' => ['basics', $has('basics.founded_year')],
            'about' => ['overview', $has('overview.about_ar')],
            'problem' => ['overview', $has('overview.problem_ar', 'overview.solution_ar')],
            'business_model' => ['overview', $has('overview.business_model_ar')],
        ] : [
            'category' => ['basics', $has('basics.category')],
            'entity_type' => ['basics', $has('basics.entity_type')],
            'about' => ['overview', $has('overview.about_ar')],
            'added_value' => ['overview', $has('overview.added_value_ar')],
        ];
        if ($raising) {
            $checks['ask_terms'] = ['ask', $has('ask.amount_sought', 'ask.min_ticket', 'ask.instrument', 'ask.closes_on')];
            $checks['use_of_funds'] = ['ask', $use->count() >= 3 && abs((float) $use->sum(fn ($r): float => (float) ($r['percent'] ?? 0)) - 100.0) < 0.5];
        }
        $checks['indicator'] = ['impact', collect((array) $v('impact.indicators'))->contains(fn ($i): bool => filled($i['title_ar'] ?? null) && filled($i['baseline'] ?? null) && filled($i['target'] ?? null))];
        if ($startup) {
            $checks['founder'] = ['team', collect((array) $v('team.members'))->contains(fn ($m): bool => ($m['group'] ?? null) === 'founder' && filled($m['name'] ?? null))];
            $checks['public_email'] = ['contact', $has('contact.public_email')];

            return $checks;
        }

        $facts = ListingFields::factSheet(ListingCategory::tryFrom((string) $v('basics.category')));
        $filled = collect($facts)->filter(fn (array $s, string $k): bool => filled($v('fact_sheet.'.$k)) || filled($v('fact_sheet.'.$k.'_ar')))->count();

        return $checks + [
            'fact_sheet' => ['fact_sheet', $facts !== [] && $filled >= (int) ceil(count($facts) / 2)],
            'financials' => ['financials', $has('financials.structure_ar', 'financials.return_profile_ar')],
            'entity_name' => ['entity', $has('entity.name_ar')],
            'risk' => ['risks', collect((array) $v('risks.items'))->contains(fn ($r): bool => filled($r['risk_ar'] ?? null) && filled($r['mitigation_ar'] ?? null))],
        ];
    }

    // ---------------------------------------------------------------- first draft

    /** Draft pre-filled from the application. @return array<string, mixed> */
    public function seed(Opportunity $opportunity, ListingType $type, ?ListingCategory $category = null): array
    {
        $opportunity->loadMissing(['sector', 'regions', 'organization.region', 'owner', 'indicators.values', 'sdgs', 'investmentTypes']);
        $org = $opportunity->organization;
        $socials = (array) ($opportunity->social_links ?? []);
        $founders = collect((array) ($opportunity->founders ?? []))->filter(fn ($f): bool => is_array($f) && filled($f['name'] ?? null));
        $clean = fn (array $a): array => array_filter($a, fn ($x): bool => $x !== null && $x !== '' && $x !== []);
        $region = $opportunity->regions->first() ?? $org?->region;

        $doc = [
            'basics' => $clean([
                'name_ar' => $opportunity->name, 'name_en' => $opportunity->name_en,
                'tagline_ar' => $opportunity->short_description !== null ? Str::limit(trim((string) $opportunity->short_description), 270) : null,
                'tagline_en' => $opportunity->short_description_en !== null ? Str::limit(trim((string) $opportunity->short_description_en), 270) : null,
                'sector' => $opportunity->sector?->key, 'region' => $region?->key, 'city' => $org?->city,
                'stage' => ListingStage::fromProjectStage($opportunity->stage)?->value,
                'website' => $opportunity->website ?? $org?->website,
                'linkedin' => $socials['linkedin'] ?? null, 'x' => $socials['x'] ?? $socials['twitter'] ?? null, 'instagram' => $socials['instagram'] ?? null, 'youtube' => $socials['youtube'] ?? null,
            ]),
            'overview' => $clean([
                'about_ar' => $opportunity->short_description, 'about_en' => $opportunity->short_description_en,
                'problem_ar' => $opportunity->problem_statement, 'solution_ar' => $opportunity->solution,
            ]),
            'ask' => $clean([
                'amount_sought' => $opportunity->funding_amount !== null ? (float) $opportunity->funding_amount : null,
                'instrument' => $this->instrumentOf($opportunity->investmentTypes->first()?->key),
                'use_of_funds' => collect((array) ($opportunity->use_of_funds ?? []))->filter(fn ($r): bool => is_array($r) && filled($r['item'] ?? null))->take(5)
                    ->map(fn (array $r): array => ['item_ar' => Str::limit((string) $r['item'], 115), 'percent' => (float) ($r['percent'] ?? 0)])->values()->all(),
            ]),
            'impact' => $clean([
                'indicators' => $opportunity->indicators->sortByDesc('is_primary')->take(12)->map(fn (ImpactIndicator $i): array => $clean([
                    'title_ar' => $i->name, 'unit_ar' => $i->unit, 'baseline' => $i->baseline !== null ? (float) $i->baseline : null, 'target' => $i->target !== null ? (float) $i->target : null,
                    'current' => ($last = $i->values->sortByDesc('id')->first()) !== null ? (float) $last->value : null, 'source_ar' => $i->data_source, 'frequency' => $i->frequency?->value,
                ]))->values()->all(),
                'beneficiaries_ar' => $opportunity->beneficiaries_desc,
                'sdgs' => $opportunity->sdgs->pluck('key')->all(),
            ]),
            'contact' => $clean(['public_email' => null, 'founder_name' => $opportunity->owner?->name, 'founder_email' => $opportunity->owner?->email, 'founder_phone' => $opportunity->owner?->phone]),
        ];

        if ($type === ListingType::Startup) {
            $doc['basics'] += $clean(['founded_year' => $org?->foundedYear(), 'team_size' => $opportunity->team_size ?? $org?->employees_count]);
            $doc['overview'] += $clean(['business_model_ar' => $opportunity->revenue_model_desc]);
            $doc['ask']['is_raising'] = $opportunity->funding_amount !== null;
            $doc['team'] = ['members' => $founders->map(fn (array $f): array => $clean(['group' => 'founder', 'name' => $f['name'], 'role_ar' => $f['role'] ?? null, 'linkedin' => $f['linkedin_url'] ?? null]))->values()->all()];

            return $doc;
        }

        $doc['basics'] += $clean(['category' => $category?->value, 'entity_type' => match ($org?->legal_form?->value) {
            null => null, 'nonprofit' => EntityType::Association->value, default => EntityType::Company->value,
        }]);
        $doc['ask']['is_raising'] = true;
        $doc['entity'] = $clean(['name_ar' => $org?->name, 'license_no' => $org?->license_number, 'registration' => $org?->cr_number]);
        $doc['risks'] = filled($opportunity->operational_risks) ? ['items' => [['risk_ar' => Str::limit((string) $opportunity->operational_risks, 395)]]] : [];

        return array_filter($doc, fn (array $s): bool => $s !== []);
    }

    private function instrumentOf(?string $investmentType): ?string
    {
        return match ($investmentType) {
            'equity' => ListingInstrument::Equity->value,
            'convertible' => ListingInstrument::ConvertibleLoan->value,
            'debt' => ListingInstrument::Murabaha->value,
            'revenue_share' => ListingInstrument::RevenueShare->value,
            default => null,
        };
    }
}
