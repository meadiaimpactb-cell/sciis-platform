<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\DealStatus;
use App\Enums\EntityType;
use App\Enums\ListingCategory;
use App\Enums\ListingInstrument;
use App\Enums\ListingStage;
use App\Enums\ListingType;
use App\Enums\RoundType;
use App\Models\Listing;
use App\Models\TaxonomyTerm;
use App\Support\TicketBand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** DIR — directory queries: who sees which listings, filters, sorting, facets and the hub counters. */
class ListingDirectory
{
    public const SORTS = ['newest', 'closing', 'ticket', 'score', 'name', 'founded', 'raised', 'amount', 'last_round'];

    public function __construct(private readonly ListingMatcher $matcher, private readonly DirectoryFilters $filters) {}

    /** Published listings this viewer may see at all. Partners-only and early-access items do not exist for the others. */
    public function visible(ListingType $type, ListingViewer $viewer): Builder
    {
        return Listing::query()->published()->ofType($type)
            ->when(! $viewer->isPartner(), fn (Builder $q) => $q
                ->where('audience', Listing::AUDIENCE_ALL)
                ->where(fn (Builder $w) => $w->whereNull('early_access_until')->orWhere('early_access_until', '<=', now())));
    }

    public function filtered(ListingType $type, ListingViewer $viewer, Request $request): Builder
    {
        $member = $viewer->isMember();
        $startup = $type === ListingType::Startup;
        $query = $this->visible($type, $viewer)->with(['sector', 'region']);
        $list = fn (string $key): array => array_values(array_filter(array_map('trim', explode(',', $request->string($key)->toString()))));

        // With the public directory off a name is members' data too: searching or sorting by it would give it away.
        $namesHidden = $startup && ! $member && ! (bool) setting('directory.startups_public', true);
        $search = $namesHidden ? '' : trim($request->string('q')->toString());
        if ($search !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], mb_strtolower($search)).'%';
            $query->where('search_text', 'like', $like);
        }

        foreach (['category', 'stage', 'entity_type'] as $column) {
            if (($values = $list($column)) !== []) {
                $query->whereIn($column, array_map(fn (string $v): string => str_replace('-', '_', $v), $values));
            }
        }
        foreach (['sector' => 'sector', 'region' => 'region'] as $param => $relation) {
            if (($values = $list($param)) !== []) {
                $query->whereHas($relation, fn (Builder $t) => $t->whereIn('key', $values));
            }
        }
        if (($areas = $list('impact_area')) !== []) {
            $query->where(function (Builder $q) use ($areas): void {
                foreach ($areas as $area) {
                    $q->orWhereJsonContains('impact_areas', $area);
                }
            });
        }
        if ($request->boolean('raising')) {
            $query->where('is_raising', true);
        }
        if (($from = $request->integer('founded_from')) > 0) {
            $query->where('founded_year', '>=', $from);
        }
        if (($to = $request->integer('founded_to')) > 0) {
            $query->where('founded_year', '<=', $to);
        }
        if (($score = $request->float('score_gte')) > 0) {
            $query->where('score', '>=', $score);
        }
        if (($statuses = $list('status')) !== []) {
            $this->whereDealStatus($query, $statuses);
        }

        // Amounts are members' data: a visitor may filter opportunities by ticket band, and by nothing finer.
        if ($member) {
            foreach (['instrument', 'round_type'] as $column) {
                if (($values = $list($column)) !== []) {
                    $query->whereIn($column, $values);
                }
            }
            foreach (['min_ticket' => 'min_ticket', 'amount' => 'amount_sought'] as $param => $column) {
                if ($request->filled($param.'_gte')) {
                    $query->where($column, '>=', $request->float($param.'_gte'));
                }
                if ($request->filled($param.'_lte')) {
                    $query->where($column, '<=', $request->float($param.'_lte'));
                }
            }
            if ($request->filled('return_gte')) {
                $query->whereRaw('COALESCE(expected_return_max, expected_return_min) >= ?', [$request->float('return_gte')]);
            }
        } elseif (! $startup && $request->filled('min_ticket_lte')) {
            $query->where('min_ticket', '<=', TicketBand::snap($request->float('min_ticket_lte')));
        }

        if ($request->boolean('matches') && $viewer->user?->investorProfile !== null) {
            $criteria = $this->matcher->criteria($viewer->user->investorProfile);
            $query->whereIn('id', $this->matcher->rank($this->visible($type, $viewer)->with(['sector', 'region'])->get(), $criteria)->map(fn (array $r): int => $r['listing']->id)->all());
        }

        return $this->sorted($query, $namesHidden && $request->string('sort')->toString() === 'name' ? 'newest' : $request->string('sort')->toString(), $request->string('dir')->toString(), $member);
    }

    private function sorted(Builder $query, string $sort, string $dir, bool $member): Builder
    {
        $moneySorts = ['ticket', 'raised', 'amount', 'last_round'];
        if (! $member && in_array($sort, $moneySorts, true)) {
            $sort = 'newest';
        }
        $desc = $dir === 'desc';
        $nullsLast = fn (string $column, bool $descending): Builder => $query->orderByRaw("CASE WHEN {$column} IS NULL THEN 1 ELSE 0 END")->orderBy($column, $descending ? 'desc' : 'asc');

        match ($sort) {
            'closing' => $nullsLast('closes_on', $desc),
            'ticket' => $nullsLast('min_ticket', $desc),
            'score' => $nullsLast('score', $dir !== 'asc'),
            'name' => $query->orderBy('name_ar', $desc ? 'desc' : 'asc'),
            'founded' => $nullsLast('founded_year', $dir !== 'asc'),
            'raised' => $nullsLast('total_raised', $dir !== 'asc'),
            'amount' => $nullsLast('amount_sought', $dir !== 'asc'),
            'last_round' => $nullsLast('last_round_on', $dir !== 'asc'),
            default => $query->liveFirst(),
        };

        return $query->orderByDesc('published_at')->orderByDesc('id');
    }

    /** @param array<int, string> $statuses */
    private function whereDealStatus(Builder $query, array $statuses): void
    {
        $soon = today()->addDays((int) setting('directory.closing_soon_days', 14));
        $query->where(function (Builder $q) use ($statuses, $soon): void {
            foreach ($statuses as $status) {
                match (DealStatus::tryFrom($status)) {
                    DealStatus::Open => $q->orWhere(fn (Builder $w) => $w->openDeals()),
                    DealStatus::ClosingSoon => $q->orWhere(fn (Builder $w) => $w->openDeals()->whereNotNull('closes_on')->whereDate('closes_on', '<=', $soon)),
                    DealStatus::ComingSoon, DealStatus::Negotiating, DealStatus::Paused, DealStatus::Funded, DealStatus::Cancelled => $q->orWhere('deal_status', $status),
                    DealStatus::Closed => $q->orWhere(fn (Builder $w) => $w->where('deal_status', DealStatus::Closed->value)
                        ->orWhere(fn (Builder $x) => $x->where('deal_status', DealStatus::Open->value)->whereDate('closes_on', '<', today()))),
                    null => null,
                };
            }
        });
    }

    /** Hub header of /opportunities: three counters and the four category tiles. @return array<string, mixed> */
    public function opportunitySummary(ListingViewer $viewer): array
    {
        $open = $this->visible(ListingType::Opportunity, $viewer)->openDeals()->get(['id', 'category', 'min_ticket', 'amount_sought', 'opportunity_id']);
        $all = $this->visible(ListingType::Opportunity, $viewer)->with('opportunity:id,owner_user_id,organization_id')->get(['id', 'opportunity_id']);

        return [
            'open_count' => $open->count(),
            'total_sought' => (float) $open->sum('amount_sought'),
            'entities_count' => $all->map(fn (Listing $l): string => ($l->opportunity?->organization_id ? 'o'.$l->opportunity->organization_id : 'u'.$l->opportunity?->owner_user_id))->unique()->count(),
            'categories' => array_map(function (ListingCategory $c) use ($open): array {
                $rows = $open->filter(fn (Listing $l): bool => $l->category === $c);

                return [
                    'key' => $c->value, 'slug' => $c->slug(), 'label' => $c->label(),
                    'open_count' => $rows->count(),
                    'lowest_ticket' => $rows->whereNotNull('min_ticket')->min('min_ticket'),
                    'total_sought' => (float) $rows->sum('amount_sought'),
                ];
            }, ListingCategory::cases()),
        ];
    }

    /** Counters of /startups. @return array<string, mixed> */
    public function startupSummary(ListingViewer $viewer): array
    {
        $base = $this->visible(ListingType::Startup, $viewer);

        return [
            'listed_count' => (clone $base)->count(),
            'raising_count' => (clone $base)->where('is_raising', true)->count(),
            'total_raised' => (float) (clone $base)->sum('total_raised'),
        ];
    }

    /** Filter options with the number of listings behind each. @return array<string, mixed> */
    public function facets(ListingType $type, ListingViewer $viewer, ?ListingCategory $category = null): array
    {
        $rows = $this->visible($type, $viewer)->when($category !== null, fn (Builder $q) => $q->where('category', $category->value))->with(['sector', 'region'])->get();
        $terms = fn (string $relation): array => $rows->pluck($relation)->filter()->groupBy('key')
            ->map(fn (Collection $g): array => ['key' => $g->first()->key, 'label' => $g->first()->label(), 'count' => $g->count(), 'sort' => $g->first()->sort])
            ->sortBy('sort')->values()->map(fn (array $r): array => collect($r)->except('sort')->all())->all();
        $enums = fn (string $column, array $cases): array => collect($cases)
            ->map(fn (\BackedEnum $c): array => ['key' => $c->value, 'label' => $c->label(), 'count' => $rows->filter(fn (Listing $l): bool => $l->{$column} === $c)->count()])
            ->filter(fn (array $r): bool => $r['count'] > 0)->values()->all();
        $causes = TaxonomyTerm::query()->group('causes')->active()->ordered()->get();
        $member = $viewer->isMember();

        $facets = [
            'total' => $rows->count(),
            'sectors' => $terms('sector'),
            'regions' => $terms('region'),
            'stages' => $enums('stage', ListingStage::cases()),
            'categories' => $enums('category', ListingCategory::cases()),
            'entity_types' => $enums('entity_type', EntityType::cases()),
            'impact_areas' => $causes->map(fn (TaxonomyTerm $t): array => ['key' => $t->key, 'label' => $t->label(), 'count' => $rows->filter(fn (Listing $l): bool => in_array($t->key, (array) $l->impact_areas, true))->count()])
                ->filter(fn (array $r): bool => $r['count'] > 0)->values()->all(),
            'statuses' => $type === ListingType::Opportunity ? collect(DealStatus::cases())
                ->map(fn (DealStatus $s): array => ['key' => $s->value, 'label' => $s->label(), 'count' => $rows->filter(fn (Listing $l): bool => $l->effectiveDealStatus() === $s)->count()])->filter(fn (array $r): bool => $r['count'] > 0)->values()->all() : [],
            'instruments' => $member ? $enums('instrument', ListingInstrument::cases()) : [],
            'round_types' => $member ? $enums('round_type', RoundType::cases()) : [],
            'founded' => ['min' => $rows->min('founded_year'), 'max' => $rows->max('founded_year')],
            'ticket_bounds' => TicketBand::BOUNDS,
            'money_filters' => $member,
            'can_match' => $viewer->user?->isInvestor() ?? false,
        ];

        return $facets + ['layout' => $this->filters->layout($type, $facets, $member)];
    }

    /** Three close neighbours: same category, or same sector then stage. @return Collection<int, Listing> */
    public function similar(Listing $listing, ListingViewer $viewer, int $limit = 3): Collection
    {
        $query = $this->visible($listing->type, $viewer)->with(['sector', 'region'])->whereKeyNot($listing->id);
        if ($listing->type === ListingType::Opportunity) {
            return $query->where('category', $listing->category?->value)->orderByDesc('published_at')->limit($limit)->get();
        }

        return $query->where(fn (Builder $q) => $q->where('sector_id', $listing->sector_id)->orWhere('stage', $listing->stage?->value))
            ->orderByRaw('CASE WHEN sector_id = ? AND stage = ? THEN 0 WHEN sector_id = ? THEN 1 ELSE 2 END', [$listing->sector_id, $listing->stage?->value, $listing->sector_id])
            ->orderByDesc('published_at')->limit($limit)->get();
    }
}
