<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Directory;

use App\Enums\ListingRequestStatus;
use App\Enums\ListingType;
use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Listing;
use App\Models\ListingBookmark;
use App\Models\ListingDismissal;
use App\Models\ListingRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\InvestorProfileService;
use App\Services\Listings\ListingDirectory;
use App\Services\Listings\ListingMatcher;
use App\Services\Listings\ListingPresenter;
use App\Services\Listings\ListingRequestPresenter;
use App\Services\Listings\ListingRequestService;
use App\Services\Listings\ListingViewer;
use App\Services\SettingsService;
use App\Support\WorkingDays;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** INV — home of the investor workspace, its impact page and the privacy settings. */
class InvestorHomeController extends Controller
{
    /** Keys an investor may hide from the anonymous summary a company gets. */
    private const PRIVACY = ['sectors', 'ticket', 'regions'];

    public function __construct(private readonly ListingDirectory $directory, private readonly ListingPresenter $presenter, private readonly SettingsService $settings) {}

    /** GET /investor/home — open to every investor; before approval only the membership tracker is filled in. */
    public function show(Request $request, ListingMatcher $matcher, ListingRequestService $requests, ListingRequestPresenter $requestPresenter): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isInvestor(), 403);
        $membership = $user->effectiveMembership();
        $profile = $user->investorProfile;
        $data = [
            'membership' => $this->membership($user),
            'profile' => ['percent' => $profile?->completion_percent ?? 0, 'required' => $this->settings->int('membership.min_completion', 80), 'missing' => $profile !== null ? InvestorProfileService::missingItems($profile) : []],
            'matches' => [], 'matches_total' => 0, 'requests' => [], 'requests_open' => 0, 'next_meeting' => null, 'saved' => 0, 'following' => 0, 'impact' => null, 'events' => [], 'manager' => null,
        ];
        if (! $user->isApprovedMember()) {
            return $this->ok($data);
        }

        $viewer = ListingViewer::forUser($user);
        $mine = ListingRequest::query()->where('investor_user_id', $user->id);
        $requests->settle(null, clone $mine);
        if ($profile !== null) {
            $pool = $this->directory->visible(ListingType::Opportunity, $viewer)->openDeals()->with(['sector', 'region'])->get()
                ->concat($this->directory->visible(ListingType::Startup, $viewer)->with(['sector', 'region'])->get());
            $hidden = ListingDismissal::query()->where('user_id', $user->id)->pluck('listing_id');
            $ranked = $matcher->rank($pool->reject(fn (Listing $l): bool => $hidden->contains($l->id)), $matcher->criteria($profile));
            $data['matches_total'] = $ranked->count();
            $data['matches'] = $ranked->take(4)->map(fn (array $r): array => $this->presenter->card($r['listing'], $viewer) + ['match_score' => $r['score'], 'match_reasons' => $r['reasons']])->values()->all();
        }
        $next = (clone $mine)->where('status', ListingRequestStatus::Scheduled->value)->where('ends_at', '>=', now())->with(ListingRequestPresenter::WITH)->orderBy('starts_at')->first();
        $marks = ListingBookmark::query()->where('user_id', $user->id)->pluck('kind')->countBy();
        $manager = $membership?->relationshipManager;

        return $this->ok([
            'requests' => (clone $mine)->open()->with(ListingRequestPresenter::WITH)->latest('updated_at')->limit(4)->get()->map(fn (ListingRequest $r): array => $requestPresenter->item($r, 'investor'))->all(),
            'requests_open' => (clone $mine)->open()->count(),
            'next_meeting' => $next !== null ? $requestPresenter->item($next, 'investor') : null,
            'saved' => (int) ($marks['save'] ?? 0), 'following' => (int) ($marks['follow'] ?? 0),
            'impact' => $this->impactTotals($user),
            'events' => Event::query()->published()->whereIn('audience', $viewer->isPartner() ? ['public', 'members', 'partners'] : ['public', 'members'])->where('starts_at', '>=', now())->orderBy('starts_at')->limit(3)->get()
                ->map(fn (Event $e): array => ['slug' => $e->slug, 'title' => $e->title(), 'starts_at' => $e->shows('date') ? $e->starts_at?->toIso8601String() : null, 'location' => $e->shows('location') ? $e->place() : null, 'audience' => $e->audience])->all(),
            'manager' => $manager !== null ? ['name' => $manager->name, 'email' => $manager->email, 'phone' => $manager->phone] : null,
        ] + $data);
    }

    /** GET /investor/impact — indicators of what the investor is connected to, as the companies publish them. */
    public function impact(Request $request): JsonResponse
    {
        $user = $request->user();
        $viewer = ListingViewer::forUser($user);
        $items = $this->linked($user)->map(function (Listing $l) use ($viewer): array {
            $impact = $this->presenter->impact($l, $viewer);

            return ['listing' => ['id' => $l->uuid, 'type' => $l->type->value, 'name' => $l->displayName(), 'path' => $l->isPublished() ? $l->path() : null, 'logo_url' => $this->presenter->fileUrl($l->logo_path)]] + $impact;
        })->values()->all();

        return $this->ok(['items' => $items, 'totals' => $this->impactTotals($user), 'year' => now()->year]);
    }

    /** GET /investor/directory/settings */
    public function settings(Request $request): JsonResponse
    {
        return $this->ok($this->settingsPayload($request->user()));
    }

    /** PUT /investor/directory/settings */
    public function updateSettings(Request $request, ListingRequestService $requests): JsonResponse
    {
        $data = $request->validate([
            'directory_opt_in' => ['sometimes', 'boolean'], 'directory_bio' => ['sometimes', 'nullable', 'string', 'max:500'],
            'request_privacy' => ['sometimes', 'array'], ...collect(self::PRIVACY)->mapWithKeys(fn (string $k): array => ['request_privacy.'.$k => ['boolean']])->all(),
        ]);
        $profile = $request->user()->investorProfile()->firstOrCreate([]);
        $profile->fill($data)->save();
        app(AuditLogger::class)->log('investor.directory_settings', $profile, null, $data, $request->user());

        return $this->ok($this->settingsPayload($request->user()->refresh()));
    }

    /** @return array<string, mixed> */
    private function settingsPayload(User $user): array
    {
        $profile = $user->investorProfile;
        $privacy = (array) ($profile?->request_privacy ?? []);

        return [
            'directory_opt_in' => (bool) $profile?->directory_opt_in, 'directory_bio' => $profile?->directory_bio,
            'request_privacy' => collect(self::PRIVACY)->mapWithKeys(fn (string $k): array => [$k => (bool) ($privacy[$k] ?? true)])->all(),
            // Exactly what a company reads before it accepts.
            'company_sees' => app(ListingRequestPresenter::class)->summary(app(ListingRequestService::class)->investorSummary($user, ListingViewer::forUser($user))),
        ];
    }

    /** @return array<string, mixed> */
    private function membership(User $user): array
    {
        $m = $user->effectiveMembership();
        $status = $m?->status ?? MembershipStatus::Registered;
        $days = $this->settings->int('sla.review_days', 5);

        return [
            'status' => $status->value, 'status_label' => $status->label(), 'approved' => $user->isApprovedMember(),
            'tier' => $user->isApprovedMember() ? $m?->effectiveTier()->value : null, 'tier_label' => $user->isApprovedMember() ? $m?->effectiveTier()->label() : null,
            'tier_requested' => $m?->tier_requested?->value, 'tier_requested_label' => $m?->tier_requested?->label(),
            'is_founding_partner' => (bool) $m?->is_founding_partner, 'renews_on' => $m?->renews_on?->toDateString(),
            'submitted_at' => $m?->submitted_at?->toIso8601String(), 'note' => $m?->completion_note,
            'expected_by' => $status === MembershipStatus::UnderReview && $m?->submitted_at !== null ? WorkingDays::add($m->submitted_at, max(1, $days))->toDateString() : null,
        ];
    }

    /** Listings whose founder and this investor reached a connection or an accepted interest. @return \Illuminate\Support\Collection<int, Listing> */
    private function linked(User $user): Collection
    {
        $ids = ListingRequest::query()->where('investor_user_id', $user->id)
            ->where(fn ($q) => $q->whereNotNull('connected_at')->orWhere(fn ($w) => $w->where('type', 'interest')->whereNotNull('identity_revealed_at')))->distinct()->pluck('listing_id');

        return Listing::query()->published()->with(['sector', 'region', 'opportunity'])->whereIn('id', $ids)->get();
    }

    /** @return array<string, int> */
    private function impactTotals(User $user): array
    {
        $listings = $this->linked($user);
        $indicators = $listings->flatMap(fn (Listing $l): array => (array) (((array) $l->content)['impact']['indicators'] ?? []));

        return [
            'projects' => $listings->count(), 'indicators' => $indicators->count(),
            'on_track' => $indicators->filter(fn (array $i): bool => self::progress($i) !== null && self::progress($i) >= 50)->count(),
            'connections' => ListingRequest::query()->where('investor_user_id', $user->id)->whereNotNull('connected_at')->distinct()->count('listing_id'),
        ];
    }

    /** @param array<string, mixed> $i */
    private static function progress(array $i): ?float
    {
        if (! isset($i['baseline'], $i['target'], $i['current']) || (float) $i['target'] === (float) $i['baseline']) {
            return null;
        }

        return 100 * ((float) $i['current'] - (float) $i['baseline']) / ((float) $i['target'] - (float) $i['baseline']);
    }
}
