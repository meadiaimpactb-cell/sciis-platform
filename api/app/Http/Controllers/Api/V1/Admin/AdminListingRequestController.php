<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\MembershipTier;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Resources\MembershipResource;
use App\Models\ListingRequest;
use App\Models\MemberIntroduction;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\IntroductionNotification;
use App\Services\AuditLogger;
use App\Services\Listings\ListingRequestPresenter;
use App\Services\Listings\ListingRequestService;
use App\Services\NotificationService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ADM — the coordinator's desk (requests and introductions) and the tier of each member. */
class AdminListingRequestController extends Controller
{
    public function __construct(private readonly ListingRequestService $requests, private readonly ListingRequestPresenter $presenter, private readonly AuditLogger $audit) {}

    /** GET /admin/listing-requests?status=&type=&connected=1&q= */
    public function index(Request $request): JsonResponse
    {
        $this->allow($request);
        $this->requests->settle();
        $status = $request->string('status')->toString();
        $page = ListingRequest::query()->with(ListingRequestPresenter::WITH)
            ->when($status === 'open', fn ($q) => $q->open())
            ->when(! in_array($status, ['', 'open'], true), fn ($q) => $q->whereIn('status', explode(',', $status)))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->toString()))
            ->when($request->boolean('connected'), fn ($q) => $q->whereNotNull('connected_at'))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('listing', fn ($l) => $l->where('name_ar', 'like', '%'.$request->string('q')->toString().'%')->orWhere('name_en', 'like', '%'.$request->string('q')->toString().'%'))
                ->orWhereHas('investor', fn ($u) => $u->where('name', 'like', '%'.$request->string('q')->toString().'%'))))
            ->orderByRaw("CASE WHEN status = 'in_review' THEN 0 ELSE 1 END")->orderByDesc('is_priority')->latest('id')
            ->paginate($this->perPage($request));

        return response()->json([
            'data' => array_map(fn (ListingRequest $r): array => $this->presenter->item($r, 'council'), $page->items()),
            'meta' => [
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
                'counts' => ['in_review' => ListingRequest::query()->where('status', 'in_review')->count(), 'open' => ListingRequest::query()->open()->count(), 'connected' => ListingRequest::query()->whereNotNull('connected_at')->count(), 'introductions' => MemberIntroduction::query()->where('status', 'requested')->count()],
            ],
        ]);
    }

    /** GET /admin/listing-requests/{request} */
    public function show(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $this->allow($request);

        return $this->item($listingRequest);
    }

    /** POST /admin/listing-requests/{request}/approve */
    public function approve(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $this->allow($request);

        return $this->item($this->requests->approveReview($listingRequest, $request->user()));
    }

    /** POST /admin/listing-requests/{request}/reject {reason} */
    public function reject(Request $request, ListingRequest $listingRequest): JsonResponse
    {
        $this->allow($request);

        return $this->item($this->requests->rejectReview($listingRequest, $request->user(), $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']])['reason']));
    }

    /** GET /admin/introductions?status= */
    public function introductions(Request $request): JsonResponse
    {
        $this->allow($request);
        $contact = fn (?User $u): ?array => $u !== null ? ['name' => $u->name, 'email' => $u->email, 'phone' => $u->phone] : null;
        $page = MemberIntroduction::query()->with(['requester', 'target'])->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))->latest('id')->paginate($this->perPage($request));

        return response()->json([
            'data' => array_map(fn (MemberIntroduction $i): array => ['id' => $i->uuid, 'requester' => $contact($i->requester), 'target' => $contact($i->target), 'note' => $i->note, 'status' => $i->status, 'status_label' => __('notifications.introduction.statuses.'.$i->status), 'council_note' => $i->council_note, 'created_at' => $i->created_at?->toIso8601String()], $page->items()),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** PATCH /admin/introductions/{introduction} {status, council_note?} */
    public function updateIntroduction(Request $request, MemberIntroduction $introduction, NotificationService $notifications): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate(['status' => ['required', 'in:arranged,declined'], 'council_note' => ['nullable', 'string', 'max:1000']]);
        $introduction->fill($data + ['handled_by' => $request->user()->id])->save();
        $this->audit->log('introduction.'.$data['status'], $introduction, null, $data, $request->user());
        $notifications->send($introduction->requester, new IntroductionNotification($introduction, 'updated'));

        return $this->ok(['id' => $introduction->uuid, 'status' => $introduction->status]);
    }

    /** PATCH /admin/memberships/{membership}/tier */
    public function tier(Request $request, Membership $membership, SettingsService $settings): JsonResponse
    {
        abort_unless($request->user()->can('memberships.approve'), 403);
        $data = $request->validate([
            'tier' => ['sometimes', 'required', Rule::in(MembershipTier::values())], 'is_founding_partner' => ['sometimes', 'boolean'],
            'relationship_manager_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where('type', 'staff')],
            'renews_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'sponsored_by_user_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id', 'different:user_id'],
        ]);
        $tier = isset($data['tier']) ? MembershipTier::from($data['tier']) : $membership->effectiveTier();
        $founding = (bool) ($data['is_founding_partner'] ?? $membership->is_founding_partner);
        if ($tier !== MembershipTier::Partner) {
            $data['is_founding_partner'] = $founding = false;
        }
        if ($founding && ! $membership->is_founding_partner && Membership::query()->where('is_founding_partner', true)->count() >= $settings->int('membership.founding_seats', 7)) {
            throw new DomainException(__('listings.errors.tier_partner_full'), 'founding_seats_full', 422, ['is_founding_partner' => [__('listings.errors.tier_partner_full')]]);
        }
        $before = $membership->only(['tier', 'is_founding_partner', 'relationship_manager_id', 'renews_on', 'sponsored_by_user_id']);
        $membership->fill($data)->save();
        $this->audit->log('membership.tier_changed', $membership, $before, $data, $request->user());

        return $this->ok((new MembershipResource($membership->refresh()->load(['user', 'reviewer', 'approver'])))->resolve($request));
    }

    private function allow(Request $request): void
    {
        abort_unless($request->user()->can('nominations.manage'), 403);
    }

    private function item(ListingRequest $listingRequest): JsonResponse
    {
        return $this->ok($this->presenter->item($listingRequest->refresh()->load(ListingRequestPresenter::WITH), 'council'));
    }
}
