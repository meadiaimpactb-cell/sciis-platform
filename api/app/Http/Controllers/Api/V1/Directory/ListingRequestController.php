<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Directory;

use App\Enums\FeedbackOutcome;
use App\Enums\ListingRequestType;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingRequest;
use App\Services\Listings\ListingRequestPresenter;
use App\Services\Listings\ListingRequestService;
use App\Services\Listings\ListingViewer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** REQ — the investor's side of the requests. */
class ListingRequestController extends Controller
{
    public function __construct(private readonly ListingRequestService $requests, private readonly ListingRequestPresenter $presenter) {}

    /** GET /investor/directory/requests?type=&status=open|closed|{status} */
    public function index(Request $request): JsonResponse
    {
        $mine = ListingRequest::query()->where('investor_user_id', $request->user()->id);
        $this->requests->settle(null, clone $mine);
        $viewer = ListingViewer::forUser($request->user());

        $query = (clone $mine)->with(ListingRequestPresenter::WITH)
            ->when($request->filled('type'), fn ($q) => $q->whereIn('type', explode(',', $request->string('type')->toString())))
            ->when($request->string('status')->toString() === 'open', fn ($q) => $q->open())
            ->when(! in_array($request->string('status')->toString(), ['', 'open'], true), fn ($q) => $q->whereIn('status', explode(',', $request->string('status')->toString())));
        $page = $query->latest('updated_at')->latest('id')->paginate($this->perPage($request));

        return response()->json([
            'data' => array_map(fn (ListingRequest $r): array => $this->presenter->item($r, 'investor'), $page->items()),
            'meta' => [
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'open_count' => (clone $mine)->open()->count(),
                'quotas' => ['deck' => $this->requests->quota($viewer, ListingRequestType::Deck), 'pitch' => $this->requests->quota($viewer, ListingRequestType::Pitch)],
            ],
        ]);
    }

    /** GET /investor/directory/requests/{request} */
    public function show(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $this->own($request, $listingRequest);
        $this->requests->settle($listingRequest);

        return $this->item($listingRequest);
    }

    /** POST /directory/listings/{listing}/requests */
    public function store(Request $request, Listing $listing): JsonResponse
    {
        $type = ListingRequestType::from($request->validate(['type' => ['required', Rule::in(ListingRequestType::values())]])['type']);
        $data = $request->validate($this->rules($type) + [
            'ticket_amount' => ['nullable', 'numeric', 'min:1', 'max:9999999999999'],
            'consent_confidentiality' => ['nullable', 'boolean'], 'consent_identity' => ['nullable', 'boolean'],
        ]);

        return $this->item($this->requests->create($listing, $request->user(), $type, $data), 201);
    }

    /** POST …/{request}/follow-up */
    public function followUp(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $this->own($request, $listingRequest);

        return $this->item($this->requests->followUp($listingRequest, $request->user(), $request->validate($this->rules(ListingRequestType::Pitch))), 201);
    }

    /** POST …/{request}/cancel */
    public function cancel(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $this->own($request, $listingRequest);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;

        return $this->item($this->requests->cancel($listingRequest, $request->user(), 'investor', $note));
    }

    /** POST …/{request}/propose {start} — answer to a counter-proposal, or a rescheduling. */
    public function propose(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $this->own($request, $listingRequest);

        return $this->item($this->requests->propose($listingRequest, $request->user(), 'investor', $request->validate(['start' => ['required', 'date']])['start']));
    }

    /** POST …/{request}/confirm {accept: bool} */
    public function confirm(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $this->own($request, $listingRequest);
        $accept = $request->validate(['accept' => ['required', 'boolean']])['accept'];

        return $this->item($accept ? $this->requests->confirmProposal($listingRequest, $request->user(), 'investor') : $this->requests->refuseProposal($listingRequest, $request->user(), 'investor'));
    }

    /** POST …/{request}/feedback */
    public function feedback(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $this->own($request, $listingRequest);

        return $this->item($this->requests->feedback($listingRequest, $request->user(), 'investor', $request->validate(self::feedbackRules())));
    }

    /** POST …/{request}/no-show */
    public function noShow(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $this->own($request, $listingRequest);

        return $this->item($this->requests->reportNoShow($listingRequest, $request->user(), 'investor'));
    }

    /** @return array<string, array<int, mixed>> */
    public static function feedbackRules(): array
    {
        return [
            'outcome' => ['required', Rule::in(FeedbackOutcome::values())], 'next_step' => ['nullable', 'string', 'max:500'],
            'private_note' => ['nullable', 'string', 'max:3000'], 'share_outcome' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(ListingRequestType $type): array
    {
        $rules = ['note' => ['nullable', 'string', 'max:300']];

        return $type !== ListingRequestType::Pitch ? $rules : $rules + [
            'format' => ['required', 'in:video,in_person'], 'slots' => ['required', 'array', 'min:1', 'max:3'], 'slots.*' => ['date', 'distinct'],
            'topics' => ['nullable', 'array', 'max:5'], 'topics.*' => [Rule::in(ListingRequestService::TOPICS)],
        ];
    }

    private function own(Request $request, ListingRequest $listingRequest): void
    {
        abort_unless($listingRequest->investor_user_id === $request->user()->id, 404);
    }

    private function item(ListingRequest $listingRequest, int $status = 200): JsonResponse
    {
        return $this->ok($this->presenter->item($listingRequest->refresh()->load(ListingRequestPresenter::WITH), 'investor'), $status);
    }
}
