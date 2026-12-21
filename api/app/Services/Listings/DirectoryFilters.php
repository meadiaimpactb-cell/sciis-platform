<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\EntityType;
use App\Enums\ListingCategory;
use App\Enums\ListingInstrument;
use App\Enums\ListingStage;
use App\Enums\ListingType;
use App\Enums\RoundType;
use App\Models\TaxonomyTerm;
use App\Services\SettingsService;

/**
 * DIR — how the council arranges the filters of each directory: which open the page as the quick search («أبحث عن…»), which
 * stay in the bar under it, which are hidden, and in what order. Stored in settings; anything missing falls back to DEFAULTS.
 */
final class DirectoryFilters
{
    public const PLACES = ['quick', 'bar', 'hidden'];

    /** The quick search stays one readable sentence. */
    public const MAX_QUICK = 5;

    /** Every filter with its place until the council changes it — the quick ones follow the council's matching criteria. */
    public const DEFAULTS = [
        'opportunities' => [
            'category' => 'quick', 'region' => 'quick', 'stage' => 'quick', 'instrument' => 'quick', 'min_ticket_lte' => 'quick',
            'amount_lte' => 'bar', 'entity_type' => 'bar', 'return_gte' => 'bar', 'impact_area' => 'bar', 'status' => 'bar', 'matches' => 'bar',
        ],
        'startups' => [
            'sector' => 'quick', 'stage' => 'quick', 'region' => 'quick', 'round_type' => 'quick', 'min_ticket_lte' => 'quick',
            'raising' => 'bar', 'amount_lte' => 'bar', 'founded' => 'bar', 'impact_area' => 'bar', 'score_gte' => 'bar', 'matches' => 'bar',
        ],
    ];

    /** Switches, ranges and states cannot be read as part of a sentence: they live in the bar. */
    public const BAR_ONLY = ['raising', 'founded', 'matches', 'status'];

    /** Filters on amounts and terms: visitors never see them (ListingDirectory ignores them too). */
    private const MEMBERS = ['instrument', 'round_type', 'amount_lte', 'return_gte'];

    public function __construct(private readonly SettingsService $settings) {}

    /** @return array{quick_open: bool, items: list<array{key: string, place: string}>} */
    public function config(string $kind): array
    {
        $stored = $this->settings->array('directory.filters.'.$kind);
        $items = [];
        foreach ((array) ($stored['items'] ?? []) as $item) {
            if (isset(self::DEFAULTS[$kind][$item['key'] ?? '']) && in_array($item['place'] ?? '', self::PLACES, true)) {
                $items[$item['key']] = ['key' => $item['key'], 'place' => $item['place']];
            }
        }
        foreach (self::DEFAULTS[$kind] as $key => $place) { // a filter added to the platform after the council saved its order
            $items[$key] ??= ['key' => $key, 'place' => $stored === [] ? $place : 'bar'];
        }

        return ['quick_open' => (bool) ($stored['quick_open'] ?? true), 'items' => array_values($items)];
    }

    /**
     * The arrangement for one viewer. A quick filter offers what is listed; while nothing is, every option, so that a visitor
     * can still say what they look for.
     *
     * @param  array<string, mixed>  $facets
     * @return array{quick: list<array{key: string, options: list<array<string, mixed>>}>, bar: list<string>}
     */
    public function layout(ListingType $type, array $facets, bool $member): array
    {
        $kind = $type === ListingType::Opportunity ? 'opportunities' : 'startups';
        $config = $this->config($kind);
        $quick = $bar = [];
        foreach ($config['items'] as ['key' => $key, 'place' => $place]) {
            $closed = ! $member && (in_array($key, self::MEMBERS, true) || ($key === 'min_ticket_lte' && $kind === 'startups'));
            if ($place === 'hidden' || $closed) {
                continue;
            }
            if ($place === 'quick' && $config['quick_open']) {
                $quick[] = ['key' => $key, 'options' => $this->options($key, $facets)];
            } else {
                $bar[] = $key;
            }
        }

        return ['quick' => $quick, 'bar' => $bar];
    }

    /** @param array<string, mixed> $facets @return list<array<string, mixed>> */
    private function options(string $key, array $facets): array
    {
        $group = ['category' => 'categories', 'sector' => 'sectors', 'region' => 'regions', 'stage' => 'stages', 'instrument' => 'instruments', 'round_type' => 'round_types', 'entity_type' => 'entity_types', 'impact_area' => 'impact_areas'][$key] ?? null;
        if ($group === null) {
            return []; // amounts and scores: the page has their steps
        }
        if ($facets['total'] > 0) {
            return $facets[$group];
        }
        $enum = ['category' => ListingCategory::class, 'stage' => ListingStage::class, 'instrument' => ListingInstrument::class, 'round_type' => RoundType::class, 'entity_type' => EntityType::class][$key] ?? null;
        if ($enum !== null) {
            return array_map(fn (\BackedEnum $c): array => ['key' => $c->value, 'label' => $c->label(), 'count' => 0], $enum::cases());
        }

        return TaxonomyTerm::query()->group(['sector' => 'sectors', 'region' => 'regions', 'impact_area' => 'causes'][$key])->active()->ordered()->get()
            ->map(fn (TaxonomyTerm $t): array => ['key' => $t->key, 'label' => $t->label(), 'count' => 0])->all();
    }
}
