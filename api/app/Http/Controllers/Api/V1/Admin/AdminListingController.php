<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\DealStatus;
use App\Enums\ListingCategory;
use App\Enums\ListingStatus;
use App\Enums\ListingType;
use App\Enums\OpportunityStatus;
use App\Http\Controllers\Api\V1\Directory\WorkspaceController;
use App\Http\Controllers\Api\V1\Directory\WorkspaceFileController;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingDocument;
use App\Models\ListingUpdate;
use App\Models\Opportunity;
use App\Services\Listings\ListingContent;
use App\Services\Listings\ListingEditor;
use App\Services\Listings\ListingEditorPresenter;
use App\Services\Listings\ListingPresenter;
use App\Support\ListingFields;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ADM — the council's side of the directory: review, verify, publish, and the news items of the companies. */
class AdminListingController extends Controller
{
    public function __construct(private readonly ListingEditor $editor, private readonly ListingEditorPresenter $presenter) {}

    /** GET /admin/listings?type=&state=in_review|draft|published|unlisted|stale&q= */
    public function index(Request $request): JsonResponse
    {
        $this->allow($request);
        $review = fn ($q) => $q->whereNotNull('submitted_at')->whereNotNull('draft');
        $state = $request->string('state')->toString();
        $stale = now()->subDays((int) setting('directory.stale_after_days', 120));
        $page = Listing::query()->with(['opportunity.owner', 'sector'])
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->toString()))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->string('category')->toString()))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name_ar', 'like', '%'.$request->string('q')->toString().'%')->orWhere('name_en', 'like', '%'.$request->string('q')->toString().'%')))
            ->when(in_array($request->string('deal')->toString(), DealStatus::choices(), true), fn ($q) => $q->where('type', ListingType::Opportunity->value)->where('deal_status', $request->string('deal')->toString()))
            ->when($state === 'in_review', $review)
            ->when($state === 'published', fn ($q) => $q->published())
            ->when($state === 'draft', fn ($q) => $q->whereIn('status', [ListingStatus::Draft->value, ListingStatus::ChangesRequested->value]))
            ->when($state === 'unlisted', fn ($q) => $q->where('status', ListingStatus::Unlisted->value))
            ->when($state === 'stale', fn ($q) => $q->published()->where('data_updated_at', '<', $stale))
            ->orderByRaw('CASE WHEN submitted_at IS NULL THEN 1 ELSE 0 END')->latest('submitted_at')->latest('updated_at')
            ->paginate($this->perPage($request));

        return response()->json([
            'data' => array_map(fn (Listing $l): array => $this->presenter->summary($l) + ['owner' => $l->opportunity->owner?->name, 'sector' => $l->sector?->label(), 'audience' => $l->audience, 'score' => $l->score, 'deal_choice' => $l->type === ListingType::Opportunity ? $l->deal_status->value : null], $page->items()),
            'meta' => [
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
                'counts' => ['in_review' => $review(Listing::query())->count(), 'published' => Listing::query()->published()->count(), 'updates' => ListingUpdate::query()->where('status', 'pending')->count(), 'stale' => Listing::query()->published()->where('data_updated_at', '<', $stale)->count()],
            ],
        ]);
    }

    /** GET /admin/listings/candidates — evaluated applications that have no directory profile yet. */
    public function candidates(Request $request): JsonResponse
    {
        $this->allow($request);
        $rows = Opportunity::query()->with('owner')->whereDoesntHave('listing')->whereNotIn('status', [OpportunityStatus::Draft->value])
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$request->string('q')->toString().'%'))->latest('id')->limit(50)->get();

        return response()->json(['data' => $rows->map(fn (Opportunity $o): array => ['id' => $o->uuid, 'name' => $o->name, 'reference_no' => $o->reference_no, 'status_label' => $o->status->label(), 'owner' => $o->owner?->name])->all()]);
    }

    /** POST /admin/listings {application_id, type, category?, deal_status?, opens_on?} */
    public function store(Request $request): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate(['application_id' => ['required', 'uuid'], 'type' => ['required', Rule::in(ListingType::values())], 'category' => ['nullable', 'required_if:type,opportunity', Rule::in(ListingCategory::values())]] + $this->dealRules());
        $application = Opportunity::query()->where('uuid', $data['application_id'])->firstOrFail();
        $listing = $this->editor->createFor($application, ListingType::from($data['type']), ListingCategory::tryFrom((string) ($data['category'] ?? '')), $request->user());
        // the status chosen while adding; nothing is public before the file is published
        if ($listing->wasRecentlyCreated && $listing->type === ListingType::Opportunity && isset($data['deal_status'])) {
            $listing->forceFill(['deal_status' => $data['deal_status'], 'opens_on' => $data['deal_status'] === DealStatus::ComingSoon->value ? ($data['opens_on'] ?? null) : null])->save();
        }

        return $this->ok($this->payload($listing->refresh()), 201);
    }

    /** GET /admin/listings/{listing} */
    public function show(Request $request, Listing $listing): JsonResponse
    {
        $this->allow($request);

        return $this->ok($this->payload($listing));
    }

    /** GET /admin/listings/{listing}/preview?as= */
    public function preview(Request $request, Listing $listing, ListingPresenter $presenter): JsonResponse
    {
        $this->allow($request);

        return $this->ok(WorkspaceController::previewPayload($listing, $request->string('as')->toString(), $this->editor, $presenter));
    }

    /** PUT /admin/listings/{listing}/sections/{section} — correction made by the council, published with the next publication. */
    public function saveSection(Request $request, Listing $listing, string $section, ListingContent $content): JsonResponse
    {
        $this->allow($request);
        $submitted = $listing->submitted_at;
        $rules = $content->rules($listing, $section, $section === 'basics' ? null : ListingCategory::tryFrom((string) ($this->editor->working($listing)['basics']['category'] ?? '')));
        abort_if($rules === [], 404);
        $listing = $this->editor->saveSection($listing, $section, $request->validate($rules), $request->user());
        // A correction by the reviewer does not take the file out of the review queue.
        if ($submitted !== null) {
            $listing->forceFill(['submitted_at' => $submitted, 'status' => $listing->isPublished() ? ListingStatus::Published : ListingStatus::InReview])->save();
        }

        return $this->ok($this->payload($listing->refresh()));
    }

    /** POST /admin/listings/{listing}/images — a logo, cover or photo replaced by the council. */
    public function image(Request $request, Listing $listing): JsonResponse
    {
        $this->allow($request);

        return $this->ok(WorkspaceController::storeImage($request, $listing), 201);
    }

    /** POST /admin/listings/{listing}/publish */
    public function publish(Request $request, Listing $listing): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate($this->controlRules($listing) + ['early_access' => ['nullable', 'boolean']]);
        $listing = $this->editor->publish($listing, $request->user(), array_filter($data, fn ($v, string $k): bool => $v !== null || $k === 'opens_on', ARRAY_FILTER_USE_BOTH));

        return response()->json(['data' => $this->payload($listing->refresh()), 'message' => __('listings.messages.published')]);
    }

    /** POST /admin/listings/{listing}/request-changes {note} */
    public function requestChanges(Request $request, Listing $listing): JsonResponse
    {
        $this->allow($request);
        $listing = $this->editor->requestChanges($listing, $request->user(), $request->validate(['note' => ['required', 'string', 'min:5', 'max:2000']])['note']);

        return response()->json(['data' => $this->payload($listing->refresh()), 'message' => __('listings.messages.returned')]);
    }

    /** PATCH /admin/listings/{listing} — audience, deal status, verification ticks, evaluation summary, listed or not. */
    public function update(Request $request, Listing $listing): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate($this->controlRules($listing) + ['listed' => ['sometimes', 'boolean'], 'early_access_until' => ['sometimes', 'nullable', 'date']]);

        return $this->ok($this->payload($this->editor->updateControls($listing, $request->user(), $data)->refresh()));
    }

    /** GET /admin/listing-updates?status=pending */
    public function updates(Request $request): JsonResponse
    {
        $this->allow($request);
        $page = ListingUpdate::query()->with('listing')->where('status', $request->string('status')->toString() ?: 'pending')->latest('id')->paginate($this->perPage($request));

        return response()->json([
            'data' => array_map(fn (ListingUpdate $u): array => $this->presenter->update($u) + ['listing' => ['id' => $u->listing->uuid, 'name' => $u->listing->displayName()]], $page->items()),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** POST /admin/listings/{listing}/updates — item added by the council itself, published at once. */
    public function storeUpdate(Request $request, Listing $listing): JsonResponse
    {
        $this->allow($request);

        return $this->ok($this->presenter->update($this->editor->addUpdate($listing, $request->user(), $request->validate(WorkspaceFileController::updateRules()))), 201);
    }

    /** POST /admin/listing-updates/{update}/review {status, review_note?, to_media_centre?} */
    public function reviewUpdate(Request $request, ListingUpdate $update): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate(['status' => ['required', 'in:published,rejected'], 'review_note' => ['nullable', 'required_if:status,rejected', 'string', 'max:1000'], 'to_media_centre' => ['nullable', 'boolean']]);

        return $this->ok($this->presenter->update($this->editor->reviewUpdate($update, $request->user(), $data)->refresh()));
    }

    private function allow(Request $request): void
    {
        abort_unless($request->user()->can('teasers.approve'), 403);
    }

    /** @return array<string, array<int, mixed>> */
    private function controlRules(Listing $listing): array
    {
        return [
            'verified' => ['sometimes', 'array'], 'verified.*' => [Rule::in(ListingFields::VERIFIABLE[$listing->type->value])],
            'audience' => ['sometimes', Rule::in([Listing::AUDIENCE_ALL, Listing::AUDIENCE_PARTNERS])],
            'evaluation_summary_ar' => ['sometimes', 'nullable', 'string', 'max:2000'], 'evaluation_summary_en' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ] + $this->dealRules();
    }

    /** @return array<string, array<int, mixed>> */
    private function dealRules(): array
    {
        return ['deal_status' => ['sometimes', Rule::in(DealStatus::choices())], 'opens_on' => ['sometimes', 'nullable', 'date_format:Y-m-d']];
    }

    /** @return array<string, mixed> */
    private function payload(Listing $listing): array
    {
        $owner = $listing->opportunity->owner;

        return $this->presenter->editor($listing) + [
            'published_document' => $listing->content !== null ? (object) $listing->content : null,
            'owner' => $owner !== null ? ['id' => $owner->id, 'name' => $owner->name, 'email' => $owner->email, 'phone' => $owner->phone] : null,
            'owner_approved_at' => $listing->owner_approved_at?->toIso8601String(),
            'controls' => [
                'audience' => $listing->audience, 'deal_status' => $listing->deal_status->value, 'opens_on' => $listing->opens_on?->toDateString(), 'verified' => array_keys((array) $listing->verifications), 'listed' => $listing->status === ListingStatus::Published,
                'early_access_until' => $listing->early_access_until?->toIso8601String(), 'evaluation_summary_ar' => $listing->evaluation_summary_ar, 'evaluation_summary_en' => $listing->evaluation_summary_en,
            ],
            'evaluation' => ['score' => $listing->score, 'readiness' => $listing->score_readiness, 'feasibility' => $listing->score_feasibility, 'impact' => $listing->score_impact, 'on' => $listing->evaluated_on?->toDateString()],
            'documents' => $listing->listingDocuments()->with('document')->latest('id')->get()->filter(fn (ListingDocument $d): bool => $d->document !== null)->map(fn (ListingDocument $d): array => $this->presenter->document($d))->values()->all(),
            'updates' => $listing->updates()->latest('id')->limit(50)->get()->map(fn (ListingUpdate $u): array => $this->presenter->update($u))->all(),
            'requests_total' => $listing->requests()->count(), 'requests_open' => $listing->requests()->open()->count(),
        ];
    }
}
