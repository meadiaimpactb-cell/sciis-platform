<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Directory;

use App\Enums\ListingCategory;
use App\Enums\ListingRequestStatus;
use App\Enums\ListingType;
use App\Enums\OpportunityStatus;
use App\Http\Controllers\Api\V1\Directory\Concerns\OwnsListing;
use App\Http\Controllers\Api\V1\Entrepreneur\Concerns\BuildsChecklist;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingRequest;
use App\Models\ListingView;
use App\Models\Opportunity;
use App\Services\AuditLogger;
use App\Services\Listings\ListingAvailability;
use App\Services\Listings\ListingContent;
use App\Services\Listings\ListingEditor;
use App\Services\Listings\ListingEditorPresenter;
use App\Services\Listings\ListingInsights;
use App\Services\Listings\ListingPresenter;
use App\Services\Listings\ListingRequestPresenter;
use App\Services\Listings\ListingRequestService;
use App\Services\Listings\ListingViewer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** ENT — workspace of a startup or an opportunity owner: one profile per application. */
class WorkspaceController extends Controller
{
    use BuildsChecklist, OwnsListing;

    public function __construct(
        private readonly ListingEditor $editor,
        private readonly ListingEditorPresenter $presenter,
        private readonly AuditLogger $audit,
    ) {}

    /** GET /me/listings — profiles of the account, and applications that have none yet. */
    public function index(Request $request): JsonResponse
    {
        $applications = Opportunity::query()->ofAccount($request->user())->with('listing.opportunity')->latest('id')->limit(100)->get();

        return $this->ok([
            'listings' => $applications->pluck('listing')->filter()->map(fn (Listing $l): array => $this->presenter->summary($l))->values()->all(),
            'applications' => $applications->whereNull('listing')->map(fn (Opportunity $o): array => [
                'id' => $o->uuid, 'name' => $o->name, 'reference_no' => $o->reference_no, 'status' => $o->status->value, 'status_label' => $o->status->label(),
            ])->values()->all(),
        ]);
    }

    /** POST /me/listings {type, category?, name?, application_id?} — opens the application (when new) and its profile draft. */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isEntrepreneur(), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(ListingType::values())],
            'category' => ['nullable', 'required_if:type,opportunity', Rule::in(ListingCategory::values())],
            'application_id' => ['nullable', 'uuid'],
            'name' => ['required_without:application_id', 'nullable', 'string', 'min:2', 'max:190'],
        ]);

        $listing = DB::transaction(function () use ($data, $user): Listing {
            if (isset($data['application_id'])) {
                $application = Opportunity::query()->ofAccount($user)->where('uuid', $data['application_id'])->firstOrFail();
                abort_unless($application->isOwnedBy($user), 403);
            } else {
                $this->authorize('create', Opportunity::class);
                $application = Opportunity::query()->create(['name' => $data['name'], 'owner_user_id' => $user->id, 'organization_id' => $user->organization_id, 'status' => OpportunityStatus::Draft]);
                $this->audit->log('opportunity.created', $application, null, ['name' => $application->name], $user);
            }
            $type = ListingType::from($data['type']);
            if ($user->workspace === null) {
                $user->forceFill(['workspace' => $type->workspace()])->save();
            }

            return $this->editor->createFor($application, $type, ListingCategory::tryFrom((string) ($data['category'] ?? '')), $user);
        });

        return $this->ok($this->presenter->editor($listing->refresh()), 201);
    }

    /** GET /me/listings/{listing} */
    public function show(Request $request, Listing $listing): JsonResponse
    {
        $this->reads($request, $listing);

        return $this->ok($this->presenter->editor($listing, $listing->opportunity->isOwnedBy($request->user())));
    }

    /** PUT /me/listings/{listing}/sections/{section} — autosave. */
    public function saveSection(Request $request, Listing $listing, string $section, ListingContent $content): JsonResponse
    {
        $this->writes($request, $listing);
        $category = $section === 'basics' ? null : ListingCategory::tryFrom((string) ($this->editor->working($listing)['basics']['category'] ?? ''));
        $rules = $content->rules($listing, $section, $category);
        abort_if($rules === [], 404);
        $listing = $this->editor->saveSection($listing, $section, $request->validate($rules), $request->user());

        return $this->ok($this->presenter->editor($listing->refresh()));
    }

    /** PUT /me/listings/{listing}/visibility {levels: {key: level}} — applies at once, never more open than the council allows. */
    public function saveVisibility(Request $request, Listing $listing): JsonResponse
    {
        $this->writes($request, $listing);
        $levels = $request->validate(['levels' => ['required', 'array']])['levels'];

        return $this->ok($this->presenter->editor($this->editor->saveVisibility($listing, $levels, $request->user())->refresh()));
    }

    /** POST /me/listings/{listing}/submit {consent: true} */
    public function submit(Request $request, Listing $listing): JsonResponse
    {
        $this->writes($request, $listing);
        $consent = (bool) ($request->validate(['consent' => ['nullable', 'boolean']])['consent'] ?? false);
        $listing = $this->editor->submit($listing, $request->user(), $consent);

        return response()->json(['data' => $this->presenter->editor($listing->refresh()), 'message' => __('listings.messages.submitted')]);
    }

    /** POST /me/listings/{listing}/close-round */
    public function closeRound(Request $request, Listing $listing): JsonResponse
    {
        $this->writes($request, $listing);

        return response()->json(['data' => $this->presenter->editor($this->editor->closeRound($listing, $request->user())->refresh()), 'message' => __('listings.messages.round_closed')]);
    }

    /** POST /me/listings/{listing}/confirm-data */
    public function confirmData(Request $request, Listing $listing): JsonResponse
    {
        $this->writes($request, $listing);

        return $this->ok($this->presenter->editor($this->editor->confirmData($listing, $request->user())->refresh()));
    }

    /** POST /me/listings/{listing}/images — logo, cover or a team photo; the returned path goes into the section. */
    public function image(Request $request, Listing $listing): JsonResponse
    {
        $this->writes($request, $listing);

        return $this->ok(self::storeImage($request, $listing), 201);
    }

    /** @return array{path: string, url: string} */
    public static function storeImage(Request $request, Listing $listing): array
    {
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000']]);
        $file = $request->file('image');
        $path = 'listings/'.$listing->uuid.'/'.Str::lower(Str::random(24)).'.'.($file->guessExtension() ?: 'jpg');
        Storage::disk('public')->put($path, (string) file_get_contents($file->getRealPath()));

        return ['path' => $path, 'url' => Storage::disk('public')->url($path)];
    }

    /** GET /me/listings/{listing}/preview?as=visitor|affiliate|partner — the pending version, as that role will see it. */
    public function preview(Request $request, Listing $listing, ListingPresenter $presenter): JsonResponse
    {
        $this->reads($request, $listing);

        return $this->ok(self::previewPayload($listing, $request->string('as')->toString(), $this->editor, $presenter));
    }

    /** @return array<string, mixed> */
    public static function previewPayload(Listing $listing, string $as, ListingEditor $editor, ListingPresenter $presenter): array
    {
        $doc = $editor->working($listing);
        // Never saved: the published profile keeps its version while the pending one is being looked at.
        $copy = clone $listing;
        $copy->content = $doc;
        $editor->project($copy, $doc);
        $copy->unsetRelation('sector')->unsetRelation('region');
        $copy->load(['sector', 'region', 'updates', 'listingDocuments.document', 'opportunity']);
        $viewer = ListingViewer::as(in_array($as, [ListingViewer::AFFILIATE, ListingViewer::PARTNER], true) ? $as : ListingViewer::VISITOR);
        $tabs = $listing->type === ListingType::Startup ? ['funding', 'results', 'ask', 'impact', 'team', 'news', 'documents', 'contact'] : [];

        return $presenter->profile($copy, $viewer) + [
            'preview' => ['as' => $viewer->tier(), 'tabs' => collect($tabs)->mapWithKeys(fn (string $t): array => [$t => $presenter->tab($copy, $viewer, $t)])->all()],
            'actions' => ['enabled' => false, 'is_owner' => true, 'items' => []], 'similar' => [], 'match' => null, 'my_requests' => [], 'consents' => null,
        ];
    }

    /** GET /me/listings/{listing}/insights?days=7|30|90 */
    public function insights(Request $request, Listing $listing, ListingInsights $insights): JsonResponse
    {
        return $this->ok($insights->report($this->reads($request, $listing), $request->integer('days', 30)));
    }

    /** GET /me/listings/{listing}/availability */
    public function availability(Request $request, Listing $listing, ListingAvailability $availability): JsonResponse
    {
        return $this->ok($this->availabilityPayload($this->reads($request, $listing), $availability));
    }

    /** PUT /me/listings/{listing}/availability */
    public function saveAvailability(Request $request, Listing $listing, ListingAvailability $availability): JsonResponse
    {
        $this->writes($request, $listing);
        $data = $request->validate([
            'days' => ['present', 'array', 'max:21'], 'days.*.weekday' => ['required', 'integer', 'between:0,6'],
            'days.*.from' => ['required', 'date_format:H:i'], 'days.*.to' => ['required', 'date_format:H:i', 'after:days.*.from'],
            'formats' => ['required', 'array', 'min:1'], 'formats.*' => ['in:video,in_person'],
            'address' => ['nullable', 'string', 'max:300', Rule::requiredIf(in_array('in_person', (array) $request->input('formats'), true))],
            'meeting_url' => ['nullable', 'url:https', 'max:500'],
        ]);
        $listing->forceFill(['availability' => $data])->save();
        $this->audit->log('listing.availability_changed', $listing, null, ['days' => count($data['days'])], $request->user());

        return $this->ok($this->availabilityPayload($listing, $availability));
    }

    /** GET /me/listings/{listing}/dashboard */
    public function dashboard(Request $request, Listing $listing, ListingRequestPresenter $requests, ListingRequestService $service, ListingAvailability $availability, ListingInsights $insights): JsonResponse
    {
        $this->reads($request, $listing);
        $scope = ListingRequest::query()->where('listing_id', $listing->id);
        $service->settle(null, clone $scope);
        $scope->visibleToCompany();

        $waiting = (clone $scope)->where('status', ListingRequestStatus::AwaitingStartup->value)->with(ListingRequestPresenter::WITH)->orderBy('expires_at')->get();
        $next = (clone $scope)->where('status', ListingRequestStatus::Scheduled->value)->where('ends_at', '>=', now())->with(ListingRequestPresenter::WITH)->orderBy('starts_at')->first();
        $month = now()->startOfMonth();
        $views = fn ($from, $to): int => ListingView::query()->where('listing_id', $listing->id)->whereBetween('viewed_on', [$from->toDateString(), $to->toDateString()])->count();
        $checklist = $this->buildChecklist($listing->opportunity);

        return $this->ok([
            'listing' => $this->presenter->summary($listing),
            'application' => ['checklist' => $checklist, 'is_editable' => $listing->opportunity->status->in([OpportunityStatus::Draft, OpportunityStatus::NeedsCompletion])],
            'requests' => ['waiting' => $waiting->count(), 'items' => $waiting->take(4)->map(fn (ListingRequest $r): array => $requests->item($r, 'company'))->values()->all()],
            'next_meeting' => $next !== null ? $requests->item($next, 'company') : null,
            'views' => ['this_month' => $views($month, now()), 'last_month' => $views($month->copy()->subMonth(), $month->copy()->subDay())],
            'response' => $insights->responseSpeed((clone $scope)->get(['id', 'type', 'status', 'created_at', 'responded_at', 'expires_at'])),
            'tasks' => $this->tasks($listing, $checklist, $waiting->count(), (clone $scope), $service, $availability),
        ]);
    }

    /** What the company should do next, most urgent first. @return array<int, array{key: string, label: string, to: string, count: ?int}> */
    private function tasks(Listing $listing, array $checklist, int $waiting, $scope, ListingRequestService $service, ListingAvailability $availability): array
    {
        $base = '/app/'.$listing->type->workspace();
        $state = $this->editor->reviewState($listing);
        $editable = $listing->opportunity->status->in([OpportunityStatus::Draft, OpportunityStatus::NeedsCompletion]);
        $feedback = (clone $scope)->where('type', 'pitch')->whereIn('status', [ListingRequestStatus::Scheduled->value, ListingRequestStatus::Completed->value])
            ->where('ends_at', '<', now())->whereDoesntHave('feedback', fn ($q) => $q->where('party', 'company'))->count();
        $missing = count((new ListingContent)->completeness($listing->type, $this->editor->working($listing))['missing']);

        $rows = [
            ['answer_requests', $waiting > 0, $base.'/requests', $waiting],
            ['complete_application', $editable, '/app/entrepreneur/opportunities/'.$listing->opportunity->uuid, count($checklist['missing'] ?? [])],
            ['changes_requested', $state === 'changes_requested', $base.'/profile', null],
            ['complete_profile', $missing > 0, $base.'/profile', $missing],
            ['submit_profile', $missing === 0 && $state === 'draft' && $this->editor->isEligible($listing), $base.'/profile', null],
            ['upload_deck', $service->currentDeck($listing) === null, $base.'/documents', null],
            ['publish_availability', $availability->of($listing)['is_default'], $base.'/meetings', null],
            ['give_feedback', $feedback > 0, $base.'/meetings', $feedback],
            ['refresh_data', $listing->isPublished() && $listing->isStale(), $base.'/profile', null],
        ];

        return array_values(array_map(
            fn (array $r): array => ['key' => $r[0], 'label' => __('listings.tasks.'.$r[0]), 'to' => $r[2], 'count' => $r[3]],
            array_filter($rows, fn (array $r): bool => $r[1]),
        ));
    }

    /** @return array<string, mixed> */
    private function availabilityPayload(Listing $listing, ListingAvailability $availability): array
    {
        return $availability->of($listing) + ['timezone' => ListingAvailability::TZ, 'slot_minutes' => (int) setting('requests.slot_minutes', 30), 'next_slots' => array_slice($availability->slots($listing), 0, 5)];
    }
}
