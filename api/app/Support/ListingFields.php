<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ListingCategory;
use App\Enums\ListingType;
use App\Services\SettingsService;

/**
 * DIR — catalogue of a directory profile: its sections, the visibility key of every restricted block (with the default
 * and the most open level the council allows) and the fact-sheet fields of each opportunity category.
 *
 * Levels, from the most open: public → members → request.
 */
final class ListingFields
{
    public const PUBLIC = 'public';

    public const MEMBERS = 'members';

    public const REQUEST = 'request';

    public const LEVELS = [self::PUBLIC, self::MEMBERS, self::REQUEST];

    /** Sections the owner edits (one per public tab). */
    public const SECTIONS = [
        'startup' => ['basics', 'overview', 'ask', 'funding', 'results', 'impact', 'team', 'contact'],
        'opportunity' => ['basics', 'overview', 'ask', 'fact_sheet', 'financials', 'impact', 'entity', 'risks', 'location', 'contact'],
    ];

    /** Sections whose numbers carry a «متحقق منه / مصرّح به» tag set by the council. */
    public const VERIFIABLE = [
        'startup' => ['ask', 'funding', 'results', 'impact', 'team'],
        'opportunity' => ['ask', 'fact_sheet', 'financials', 'impact', 'entity'],
    ];

    /** @var array<string, array<string, array{0: string, 1: string}>> key → [default, most open level allowed] */
    private const VISIBILITY = [
        'startup' => [
            'overview.about' => [self::PUBLIC, self::PUBLIC],
            'overview.problem' => [self::PUBLIC, self::PUBLIC],
            'overview.business_model' => [self::PUBLIC, self::PUBLIC],
            'overview.milestones' => [self::PUBLIC, self::PUBLIC],
            'ask.round' => [self::MEMBERS, self::MEMBERS],
            'ask.valuation' => [self::REQUEST, self::MEMBERS],
            'ask.use_of_funds' => [self::MEMBERS, self::MEMBERS],
            'ask.committed_investors' => [self::MEMBERS, self::MEMBERS],
            'funding.rounds' => [self::MEMBERS, self::MEMBERS],
            'funding.investors' => [self::MEMBERS, self::MEMBERS],
            'funding.grants' => [self::MEMBERS, self::MEMBERS],
            'funding.cap_table' => [self::REQUEST, self::MEMBERS],
            'results.revenue' => [self::MEMBERS, self::MEMBERS],
            'results.customers' => [self::MEMBERS, self::MEMBERS],
            'results.margin' => [self::MEMBERS, self::MEMBERS],
            'results.burn' => [self::REQUEST, self::MEMBERS],
            'impact.indicators' => [self::PUBLIC, self::PUBLIC],
            'team.members' => [self::PUBLIC, self::PUBLIC],
            'team.headcount' => [self::PUBLIC, self::PUBLIC],
            'team.jobs' => [self::PUBLIC, self::PUBLIC],
            'contact.phone' => [self::PUBLIC, self::PUBLIC],
            'contact.address' => [self::PUBLIC, self::PUBLIC],
            'contact.founder' => [self::REQUEST, self::REQUEST],
        ],
        'opportunity' => [
            'overview.about' => [self::MEMBERS, self::MEMBERS],
            'overview.problem' => [self::MEMBERS, self::MEMBERS],
            'ask.round' => [self::MEMBERS, self::MEMBERS],
            'ask.use_of_funds' => [self::MEMBERS, self::MEMBERS],
            'fact_sheet' => [self::MEMBERS, self::MEMBERS],
            'financials' => [self::MEMBERS, self::MEMBERS],
            'impact.indicators' => [self::MEMBERS, self::PUBLIC],
            'entity' => [self::MEMBERS, self::MEMBERS],
            'risks' => [self::MEMBERS, self::MEMBERS],
            'location' => [self::MEMBERS, self::MEMBERS],
            'contact.phone' => [self::MEMBERS, self::MEMBERS],
            'contact.address' => [self::MEMBERS, self::MEMBERS],
            'contact.founder' => [self::REQUEST, self::REQUEST],
        ],
    ];

    /**
     * Fact sheet of each category: key → input kind. `choice:<a>|<b>` lists the allowed keys; labels live in
     * lang/{ar,en}/listings.php (`facts.<key>`, `choices.<key>.<value>`).
     */
    public const FACT_SHEETS = [
        'real_estate' => [
            'asset_type' => 'text', 'district' => 'text', 'land_area' => 'area', 'built_area' => 'area',
            'development_stage' => 'choice:land|design|construction|operating', 'deed_status' => 'choice:electronic|paper|in_progress',
            'occupancy' => 'percent', 'rental_yield' => 'percent', 'social_use' => 'choice:affordable_housing|community_facility|care|education',
            'beneficiaries_count' => 'number', 'operator' => 'text',
        ],
        'waqf' => [
            'waqf_name' => 'text', 'nazir' => 'text', 'registration_ref' => 'text', 'asset_type' => 'text', 'masarif' => 'text',
            'partnership_form' => 'choice:long_lease|bot|musharaka|development_partnership', 'term_years' => 'number',
            'sharia_review' => 'choice:approved|in_review|not_started', 'waqf_share' => 'percent',
        ],
        'heritage_tourism' => [
            'site' => 'text', 'heritage_class' => 'text', 'licences' => 'text', 'visitors_current' => 'number', 'visitors_expected' => 'number',
            'seasonality' => 'text', 'conservation_plan' => 'text', 'local_jobs' => 'number', 'community_partners' => 'text',
        ],
        'professional' => [
            'programme_type' => 'text', 'accreditation' => 'text', 'yearly_trainees' => 'number', 'completion_rate' => 'percent',
            'employment_rate' => 'percent', 'employer_partners' => 'text', 'cost_per_beneficiary' => 'money', 'cities' => 'text',
        ],
    ];

    /** @return array<int, string> */
    public static function sections(ListingType $type): array
    {
        return self::SECTIONS[$type->value];
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function visibilityKeys(ListingType $type): array
    {
        return self::VISIBILITY[$type->value];
    }

    /** Most open level the council allows for a key (setting `directory.visibility_limits` narrows the built-in one). */
    public static function limit(ListingType $type, string $key): string
    {
        $builtIn = self::VISIBILITY[$type->value][$key][1] ?? self::MEMBERS;
        $limits = app(SettingsService::class)->array('directory.visibility_limits');
        $custom = $limits[$type->value.'.'.$key] ?? null;

        return is_string($custom) && in_array($custom, self::LEVELS, true) ? self::stricter($builtIn, $custom) : $builtIn;
    }

    /**
     * Level in force for a key: the company's choice, never more open than the council's limit.
     *
     * @param  array<string, string>|null  $chosen
     */
    public static function level(ListingType $type, string $key, ?array $chosen): string
    {
        $default = self::VISIBILITY[$type->value][$key][0] ?? self::MEMBERS;
        $level = $chosen[$key] ?? $default;

        return self::stricter(in_array($level, self::LEVELS, true) ? $level : $default, self::limit($type, $key));
    }

    /**
     * Keeps the known keys only, each clamped to the council's limit.
     *
     * @param  array<string, mixed>  $chosen
     * @return array<string, string>
     */
    public static function normalizeVisibility(ListingType $type, array $chosen): array
    {
        $out = [];
        foreach (array_keys(self::VISIBILITY[$type->value]) as $key) {
            if (isset($chosen[$key]) && is_string($chosen[$key]) && in_array($chosen[$key], self::LEVELS, true)) {
                $out[$key] = self::level($type, $key, [$key => $chosen[$key]]);
            }
        }

        return $out;
    }

    /** Editor catalogue: every key with its level in force, the limit and the levels the owner may pick. @return array<int, array<string, mixed>> */
    public static function visibilityCatalogue(ListingType $type, ?array $chosen): array
    {
        $rows = [];
        foreach (array_keys(self::VISIBILITY[$type->value]) as $key) {
            $limit = self::limit($type, $key);
            $rows[] = [
                'key' => $key,
                'section' => explode('.', $key)[0],
                'label' => __('listings.visibility.'.str_replace('.', '_', $key)),
                'level' => self::level($type, $key, $chosen),
                'limit' => $limit,
                'options' => array_values(array_filter(self::LEVELS, fn (string $l): bool => self::rank($l) >= self::rank($limit))),
            ];
        }

        return $rows;
    }

    /** @return array<string, array{kind: string, choices: array<int, string>}> */
    public static function factSheet(?ListingCategory $category): array
    {
        $out = [];
        foreach (self::FACT_SHEETS[$category?->value] ?? [] as $key => $spec) {
            [$kind, $choices] = array_pad(explode(':', $spec, 2), 2, '');
            $out[$key] = ['kind' => $kind, 'choices' => $choices === '' ? [] : explode('|', $choices)];
        }

        return $out;
    }

    private static function rank(string $level): int
    {
        return (int) array_search($level, self::LEVELS, true);
    }

    private static function stricter(string $a, string $b): string
    {
        return self::rank($a) >= self::rank($b) ? $a : $b;
    }
}
