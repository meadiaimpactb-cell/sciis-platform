<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\FocusArea;
use App\Enums\ListingStage;
use App\Enums\ListingType;
use App\Enums\ProjectStage;
use App\Models\InvestorProfile;
use App\Models\Listing;
use Illuminate\Support\Collection;

/**
 * INV — «مرشّح لك»: transparent rules only. A listing matches when its sector suits the profile plus one more
 * criterion, or when three criteria do; the reasons are returned so the investor sees why.
 */
class ListingMatcher
{
    public const REASONS = ['sector', 'stage', 'ticket', 'region', 'instrument'];

    private const WEIGHTS = ['sector' => 35, 'stage' => 20, 'ticket' => 20, 'region' => 15, 'instrument' => 10];

    /** @return array{score: int, matched: array<int, string>, is_match: bool, reasons: array<int, array{key: string, label: string}>} */
    public function assess(InvestorProfile $profile, Listing $listing): array
    {
        return $this->compare($this->criteria($profile), $listing);
    }

    /** Preferences of a saved profile. @return array{focus: array<int, string>, sectors: array<int, string>, stages: array<int, string>, amount: ?float, regions: array<int, string>, instruments: array<int, string>} */
    public function criteria(InvestorProfile $profile): array
    {
        $profile->loadMissing(['sectors', 'stages', 'regions', 'investmentTypes', 'investmentRange']);
        $stages = $profile->stage_preference !== null ? [$profile->stage_preference->value]
            : $profile->stages->map(fn ($t): ?string => ListingStage::fromProjectStage(ProjectStage::tryFrom($t->key))?->value)->filter()->unique()->values()->all();

        return [
            'focus' => array_values((array) ($profile->focus_areas ?? [])),
            'sectors' => $profile->sectors->pluck('key')->all(),
            'stages' => $stages,
            'amount' => $profile->annual_amount ?? (isset($profile->investmentRange?->meta['max']) ? (float) $profile->investmentRange->meta['max'] : ($profile->investmentRange !== null ? (float) PHP_INT_MAX : null)),
            'regions' => $profile->regions->pluck('key')->all(),
            'instruments' => $profile->investmentTypes->pluck('key')->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $c  criteria() shape
     * @return array{score: int, matched: array<int, string>, is_match: bool, reasons: array<int, array{key: string, label: string}>}
     */
    public function compare(array $c, Listing $listing): array
    {
        $listing->loadMissing(['sector', 'region']);
        $focus = $listing->type === ListingType::Opportunity ? $listing->category?->focus() : FocusArea::fromSector($listing->sector?->key);

        $hits = array_filter([
            'sector' => ($focus !== null && in_array($focus->value, $c['focus'], true)) || ($listing->sector !== null && in_array($listing->sector->key, $c['sectors'], true)),
            'stage' => $listing->stage !== null && in_array($listing->stage->value, $c['stages'], true),
            'ticket' => $c['amount'] !== null && $listing->min_ticket !== null && $listing->min_ticket <= $c['amount'],
            'region' => $listing->region !== null && in_array($listing->region->key, $c['regions'], true),
            'instrument' => $listing->instrument !== null && in_array($listing->instrument->investmentType(), $c['instruments'], true),
        ]);
        $matched = array_keys($hits);

        return [
            'score' => array_sum(array_map(fn (string $k): int => self::WEIGHTS[$k], $matched)),
            'matched' => $matched,
            'is_match' => (isset($hits['sector']) && count($matched) >= 2) || count($matched) >= 3,
            'reasons' => array_map(fn (string $k): array => ['key' => $k, 'label' => __('listings.match_reasons.'.$k)], $matched),
        ];
    }

    /**
     * Matching listings, best first.
     *
     * @param  Collection<int, Listing>  $listings
     * @param  array<string, mixed>  $criteria
     * @return Collection<int, array{listing: Listing, score: int, reasons: array<int, array{key: string, label: string}>}>
     */
    public function rank(Collection $listings, array $criteria): Collection
    {
        return $listings->map(fn (Listing $l): array => ['listing' => $l] + $this->compare($criteria, $l))
            ->filter(fn (array $r): bool => $r['is_match'])
            ->sortBy([['score', 'desc'], fn (array $a, array $b): int => $b['listing']->published_at <=> $a['listing']->published_at])
            ->values();
    }
}
