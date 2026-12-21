<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Directory;

use App\Exceptions\DomainException;
use App\Http\Controllers\Api\V1\Directory\Concerns\OwnsListing;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingRequest;
use App\Models\TaxonomyTerm;
use App\Services\Listings\ListingInsights;
use App\Services\Listings\ListingRequestPresenter;
use App\Services\Listings\ListingRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** REQ — the company's inbox. The investor stays anonymous until the company accepts. */
class WorkspaceRequestController extends Controller
{
    use OwnsListing;

    public function __construct(private readonly ListingRequestService $requests, private readonly ListingRequestPresenter $presenter) {}

    /** GET /me/listings/{listing}/requests?type=&status= */
    public function index(Request $request, Listing $listing, ListingInsights $insights): JsonResponse
    {
        $this->reads($request, $listing);
        $this->requests->settle(null, ListingRequest::query()->where('listing_id', $listing->id));
        $scope = ListingRequest::query()->visibleToCompany()->where('listing_id', $listing->id);
        $status = $request->string('status')->toString();

        $page = (clone $scope)->with(ListingRequestPresenter::WITH)
            ->when($request->filled('type'), fn ($q) => $q->whereIn('type', explode(',', $request->string('type')->toString())))
            ->when($status === 'open', fn ($q) => $q->open())
            ->when(! in_array($status, ['', 'open'], true), fn ($q) => $q->whereIn('status', explode(',', $status)))
            ->orderByRaw("CASE WHEN status = 'awaiting_startup' THEN 0 ELSE 1 END")->orderByDesc('is_priority')->latest('updated_at')->latest('id')
            ->paginate($this->perPage($request));
        $counts = (clone $scope)->where('status', 'awaiting_startup')->selectRaw('type, count(*) as n')->groupBy('type')->toBase()->pluck('n', 'type');

        return response()->json([
            'data' => array_map(fn (ListingRequest $r): array => $this->presenter->item($r, 'company'), $page->items()),
            'meta' => [
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'waiting' => $counts,
                'response' => $insights->responseSpeed((clone $scope)->get(['id', 'type', 'status', 'created_at', 'responded_at', 'expires_at'])),
                'decline_reasons' => TaxonomyTerm::query()->group('decline_reasons')->active()->orderBy('sort')->get()->map(fn (TaxonomyTerm $t): array => ['id' => $t->id, 'label' => $t->label()])->all(),
            ],
        ]);
    }

    /** GET /me/listing-requests/{request} */
    public function show(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $this->companyRequest($request, $listingRequest, false);
        $this->requests->settle($listingRequest);

        return $this->item($listingRequest);
    }

    /** POST …/{request}/accept {slot?, access_days?} */
    public function accept(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $data = $request->validate($this->acceptRules());

        return $this->item($this->requests->accept($this->companyRequest($request, $listingRequest), $request->user(), $data));
    }

    /** POST …/{request}/decline {reason_id?, note?} */
    public function decline(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $data = $request->validate($this->declineRules());

        return $this->item($this->requests->decline($this->companyRequest($request, $listingRequest), $request->user(), isset($data['reason_id']) ? (int) $data['reason_id'] : null, $data['note'] ?? null));
    }

    /** POST …/{request}/propose {start} */
    public function propose(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $start = $request->validate(['start' => ['required', 'date']])['start'];

        return $this->item($this->requests->propose($this->companyRequest($request, $listingRequest), $request->user(), 'company', $start));
    }

    /** POST …/{request}/confirm {accept} */
    public function confirm(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $this->companyRequest($request, $listingRequest);
        $accept = $request->validate(['accept' => ['required', 'boolean']])['accept'];

        return $this->item($accept ? $this->requests->confirmProposal($listingRequest, $request->user(), 'company') : $this->requests->refuseProposal($listingRequest, $request->user(), 'company'));
    }

    /** POST …/{request}/cancel — a scheduled meeting, inside the allowed window. */
    public function cancel(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;

        return $this->item($this->requests->cancel($this->companyRequest($request, $listingRequest), $request->user(), 'company', $note));
    }

    /** POST …/{request}/feedback */
    public function feedback(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        return $this->item($this->requests->feedback($this->companyRequest($request, $listingRequest), $request->user(), 'company', $request->validate(ListingRequestController::feedbackRules())));
    }

    /** POST …/{request}/no-show */
    public function noShow(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        return $this->item($this->requests->reportNoShow($this->companyRequest($request, $listingRequest), $request->user(), 'company'));
    }

    /** POST /me/listings/{listing}/requests/bulk {ids, action, reason_id?, access_days?} — each request answers for itself. */
    public function bulk(Request $request, Listing $listing): JsonResponse
    {
        $this->writes($request, $listing);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:50'], 'ids.*' => ['uuid'], 'action' => ['required', Rule::in(['accept', 'decline'])]] + $this->acceptRules() + $this->declineRules());
        $rows = ListingRequest::query()->visibleToCompany()->where('listing_id', $listing->id)->whereIn('uuid', $data['ids'])->get();
        $done = 0;
        $failed = [];
        foreach ($rows as $row) {
            try {
                $data['action'] === 'accept'
                    ? $this->requests->accept($row, $request->user(), ['access_days' => $data['access_days'] ?? null])
                    : $this->requests->decline($row, $request->user(), isset($data['reason_id']) ? (int) $data['reason_id'] : null, $data['note'] ?? null);
                $done++;
            } catch (DomainException $e) {
                $failed[] = ['id' => $row->uuid, 'message' => $e->getMessage()];
            }
        }

        return $this->ok(['done' => $done, 'failed' => $failed]);
    }

    /** @return array<string, array<int, mixed>> */
    private function acceptRules(): array
    {
        return ['slot' => ['nullable', 'date'], 'access_days' => ['nullable', 'integer', 'min:1', 'max:90']];
    }

    /** @return array<string, array<int, mixed>> */
    private function declineRules(): array
    {
        return ['reason_id' => ['nullable', 'integer', Rule::exists('taxonomy_terms', 'id')->where('group', 'decline_reasons')], 'note' => ['nullable', 'string', 'max:500']];
    }

    private function item(ListingRequest $listingRequest): JsonResponse
    {
        return $this->ok($this->presenter->item($listingRequest->refresh()->load(ListingRequestPresenter::WITH), 'company'));
    }
}
