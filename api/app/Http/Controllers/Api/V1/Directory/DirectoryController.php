<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Directory;

use App\Enums\ListingCategory;
use App\Enums\ListingType;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingRequest;
use App\Models\ListingSubscription;
use App\Services\Listings\ListingAvailability;
use App\Services\Listings\ListingDirectory;
use App\Services\Listings\ListingInsights;
use App\Services\Listings\ListingPresenter;
use App\Services\Listings\ListingRequestPresenter;
use App\Services\Listings\ListingRequestService;
use App\Services\Listings\ListingViewer;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DIR — public read side of /startups and /opportunities. Authentication is optional: the same address answers a visitor
 * and a member, and what each may see is decided field by field in ListingPresenter.
 */
class DirectoryController extends Controller
{
    public const TABS = ['overview', 'funding', 'results', 'ask', 'impact', 'team', 'news', 'documents', 'contact', 'fact_sheet', 'financials', 'entity', 'risks', 'location'];

    public function __construct(
        private readonly ListingDirectory $directory,
        private readonly ListingPresenter $presenter,
        private readonly SettingsService $settings,
    ) {}

    /** GET /directory/{kind} — filters, sorting and paging are all in the query string. */
    public function index(Request $request, string $kind): JsonResponse
    {
        $type = $this->type($kind);
        $viewer = ListingViewer::fromRequest($request);
        $page = $this->directory->filtered($type, $viewer, $request)->paginate($this->perPage($request));

        return response()->json([
            'data' => $this->presenter->cards($page->items(), $viewer),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'viewer' => $viewer->tier()],
        ]);
    }

    /** GET /directory/{kind}/summary — counters of the hub header, category tiles and strips. */
    public function summary(Request $request, string $kind): JsonResponse
    {
        $type = $this->type($kind);
        $viewer = ListingViewer::fromRequest($request);
        $base = $this->directory->visible($type, $viewer)->with(['sector', 'region']);

        if ($type === ListingType::Opportunity) {
            $new = (clone $base)->openDeals()->where('published_at', '>=', now()->subDays(30))->orderByDesc('published_at')->limit(6)->get();

            return $this->ok($this->directory->opportunitySummary($viewer) + [
                'new_this_month' => $this->presenter->cards($new, $viewer),
                'viewer' => $viewer->tier(),
                'subscribed' => $viewer->user !== null ? ListingSubscription::query()->where('user_id', $viewer->user->id)->where('type', $type->value)->pluck('category')->all() : [],
            ]);
        }
        $funded = (clone $base)->whereNotNull('last_round_on')->where('last_round_on', '>=', today()->subMonths(18))->orderByDesc('last_round_on')->limit(6)->get();
        $new = (clone $base)->orderByDesc('published_at')->limit(6)->get();

        return $this->ok($this->directory->startupSummary($viewer) + [
            'recently_funded' => $this->presenter->cards($funded, $viewer),
            'new_listings' => $this->presenter->cards($new, $viewer),
            'viewer' => $viewer->tier(),
        ]);
    }

    /** GET /directory/{kind}/facets */
    public function facets(Request $request, string $kind): JsonResponse
    {
        $category = ListingCategory::fromSlug($request->string('category')->toString());

        return $this->ok($this->directory->facets($this->type($kind), ListingViewer::fromRequest($request), $category));
    }

    /** GET /directory/home — featured cards of the home page. */
    public function home(Request $request): JsonResponse
    {
        $viewer = ListingViewer::fromRequest($request);
        $pick = fn (ListingType $type, string $module): array => $this->settings->bool('modules.'.$module, true)
            ? $this->presenter->cards($this->directory->visible($type, $viewer)->with(['sector', 'region'])
                ->when($type === ListingType::Opportunity, fn ($q) => $q->upcomingOrOpen()->liveFirst())
                ->orderByRaw('CASE WHEN score IS NULL THEN 1 ELSE 0 END')->orderByDesc('score')->orderByDesc('published_at')->limit($type === ListingType::Opportunity ? 4 : 3)->get(), $viewer)
            : [];

        return $this->ok([
            'opportunities' => $pick(ListingType::Opportunity, 'opportunities'),
            'startups' => $pick(ListingType::Startup, 'startups'),
            'summary' => $this->directory->opportunitySummary($viewer),
            'startup_summary' => $this->directory->startupSummary($viewer),
            'viewer' => $viewer->tier(),
        ]);
    }

    /** GET /directory/{kind}/{slug} — header, action panel and overview (opportunities: every section, one page). */
    public function show(Request $request, string $kind, string $slug, ListingRequestService $requests, ListingRequestPresenter $requestPresenter): JsonResponse
    {
        $viewer = ListingViewer::fromRequest($request);
        $listing = $this->find($kind, $slug, $viewer);
        $listing->load(['sector', 'region', 'updates', 'listingDocuments.document', 'opportunity.owner', 'opportunity.organization']);

        $data = $this->presenter->profile($listing, $viewer) + [
            'actions' => $requests->actions($listing, $viewer),
            'similar' => $this->presenter->cards($this->directory->similar($listing, $viewer), $viewer),
            'match' => $viewer->user?->isInvestor() ? $this->presenter->match($listing, $viewer) : null,
            'my_requests' => [],
            'consents' => null,
        ];
        if ($viewer->user !== null && $viewer->isMember() && $viewer->role !== ListingViewer::STAFF) {
            $mine = ListingRequest::query()->with(ListingRequestPresenter::WITH)->where('listing_id', $listing->id)->where('investor_user_id', $viewer->user->id)->latest('id')->limit(20)->get();
            $data['my_requests'] = $mine->map(fn (ListingRequest $r): array => $requestPresenter->item($r, 'investor'))->all();
            $data['consents'] = $requests->neededConsents($listing, $viewer->user);
        }

        return $this->ok($data);
    }

    /** GET /directory/{kind}/{slug}/tabs/{tab} */
    public function tab(Request $request, string $kind, string $slug, string $tab): JsonResponse
    {
        $viewer = ListingViewer::fromRequest($request);
        $listing = $this->find($kind, $slug, $viewer);
        $listing->load(['sector', 'region', 'opportunity.owner']);

        return $this->ok($this->presenter->tab($listing, $viewer, $tab));
    }

    /** POST /directory/{kind}/{slug}/view — sent by the page itself, so prerendering never counts. */
    public function view(Request $request, string $kind, string $slug, ListingInsights $insights): JsonResponse
    {
        $viewer = ListingViewer::fromRequest($request);
        $insights->recordView($this->find($kind, $slug, $viewer), $viewer, $request);

        return response()->json(null, 204);
    }

    /** GET /directory/{kind}/{slug}/slots — free meeting times (members). */
    public function slots(Request $request, string $kind, string $slug, ListingAvailability $availability): JsonResponse
    {
        $viewer = ListingViewer::fromRequest($request);
        abort_unless($viewer->isMember(), 403, __('listings.errors.members_only'));
        $listing = $this->find($kind, $slug, $viewer);
        $a = $availability->of($listing);

        return $this->ok([
            'days' => $availability->slots($listing), 'formats' => $a['formats'], 'is_default' => $a['is_default'], 'timezone' => ListingAvailability::TZ,
            'slot_minutes' => $this->settings->int('requests.slot_minutes', 30), 'pitch_minutes' => $this->settings->int('requests.pitch_minutes', 10),
        ]);
    }

    private function type(string $kind): ListingType
    {
        $type = $kind === 'startups' ? ListingType::Startup : ListingType::Opportunity;
        abort_unless($this->settings->bool('modules.'.$kind, true), 404);

        return $type;
    }

    /** A listing the viewer may not see answers exactly like one that does not exist. */
    private function find(string $kind, string $slug, ListingViewer $viewer): Listing
    {
        $type = $this->type($kind);
        abort_if($type === ListingType::Startup && ! $viewer->isMember() && ! $this->settings->bool('directory.startups_public', true), 404);

        return $this->directory->visible($type, $viewer)->where('slug', $slug)->firstOrFail();
    }
}
