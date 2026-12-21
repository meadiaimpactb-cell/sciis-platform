<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\FocusArea;
use App\Enums\ListingRequestStatus;
use App\Enums\ListingRequestType;
use App\Models\Listing;
use App\Models\ListingRequest;
use App\Models\ListingView;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** ENT — anonymous figures of a profile. A group smaller than MIN_GROUP is not shown, so nobody can be singled out. */
class ListingInsights
{
    public const MIN_GROUP = 3;

    /** One view per viewer per day. The owner and the council are not counted. */
    public function recordView(Listing $listing, ListingViewer $viewer, Request $request): void
    {
        if ($viewer->role === ListingViewer::STAFF || ($viewer->user !== null && $listing->opportunity->isOwnedBy($viewer->user))) {
            return;
        }
        $identity = $viewer->user !== null ? 'u'.$viewer->user->id : $request->ip().'|'.$request->userAgent();
        ListingView::query()->insertOrIgnore([
            'listing_id' => $listing->id,
            'viewed_on' => today()->toDateString(),
            'viewer_key' => hash_hmac('sha256', $identity.'|'.today()->toDateString(), (string) config('app.key')),
            'tier' => $viewer->tier(),
            'interests' => json_encode($viewer->isMember() ? array_values((array) ($viewer->user?->investorProfile?->focus_areas ?? [])) : []),
        ]);
    }

    /** @return array<string, mixed> */
    public function report(Listing $listing, int $days = 30): array
    {
        $days = in_array($days, [7, 30, 90], true) ? $days : 30;
        $from = today()->subDays($days - 1);
        $views = ListingView::query()->where('listing_id', $listing->id)->where('viewed_on', '>=', $from->toDateString())->get(['viewed_on', 'tier', 'interests']);
        $requests = ListingRequest::query()->visibleToCompany()->where('listing_id', $listing->id)->get(['id', 'type', 'status', 'created_at', 'responded_at', 'expires_at']);
        $recent = $requests->filter(fn (ListingRequest $r): bool => $r->created_at->gte($from));
        $marks = $listing->bookmarks()->get(['kind', 'created_at']);

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $from->copy()->addDays($i)->toDateString();
            $series[$date] = ['date' => $date, 'views' => 0, 'requests' => 0];
        }
        foreach ($views as $v) {
            $series[$v->viewed_on->toDateString()]['views']++;
        }
        foreach ($recent as $r) {
            $series[$r->created_at->toDateString()]['requests']++;
        }

        return [
            'days' => $days,
            'totals' => [
                'views' => $views->count(),
                'saves' => $marks->where('kind', 'save')->count(),
                'follows' => $marks->where('kind', 'follow')->count(),
                'requests' => $recent->count(),
            ],
            'series' => array_values($series),
            'by_type' => array_map(fn (ListingRequestType $t): array => ['key' => $t->value, 'label' => $t->label(), 'count' => $recent->where('type', $t)->count()], ListingRequestType::cases()),
            'by_tier' => $this->groups($views->groupBy('tier')->map->count(), fn (string $k): string => __('listings.tiers.'.$k)),
            'by_focus' => $this->groups($views->flatMap(fn (ListingView $v): array => (array) $v->interests)->countBy(), fn (string $k): string => FocusArea::tryFrom($k)?->label() ?? $k),
            'min_group' => self::MIN_GROUP,
            'response' => $this->responseSpeed($requests),
        ];
    }

    /** Median hours to answer and share answered within the window. @param Collection<int, ListingRequest> $requests @return array{median_hours: ?float, answered_rate: ?int, waiting: int} */
    public function responseSpeed(Collection $requests): array
    {
        $answered = $requests->filter(fn (ListingRequest $r): bool => $r->responded_at !== null);
        $hours = $answered->map(fn (ListingRequest $r): float => round($r->created_at->diffInMinutes($r->responded_at) / 60, 1))->sort()->values();
        $closed = $answered->count() + $requests->where('status', ListingRequestStatus::Expired)->count();

        return [
            'median_hours' => $hours->isEmpty() ? null : (float) $hours->median(),
            'answered_rate' => $closed > 0 ? (int) round(100 * $answered->count() / $closed) : null,
            'waiting' => $requests->where('status', ListingRequestStatus::AwaitingStartup)->count(),
        ];
    }

    /** @param Collection<string, int> $counts @return array<int, array{key: string, label: string, count: ?int}> */
    private function groups(Collection $counts, \Closure $label): array
    {
        return $counts->sortDesc()->map(fn (int $n, string $k): array => ['key' => $k, 'label' => $label($k), 'count' => $n >= self::MIN_GROUP ? $n : null])->values()->all();
    }
}
