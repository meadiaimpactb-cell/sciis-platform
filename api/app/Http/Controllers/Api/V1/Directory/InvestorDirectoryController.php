<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Directory;

use App\Enums\FocusArea;
use App\Enums\ListingCategory;
use App\Enums\ListingStage;
use App\Enums\ListingType;
use App\Http\Controllers\Controller;
use App\Models\InvestorNote;
use App\Models\Listing;
use App\Models\ListingAlert;
use App\Models\ListingBookmark;
use App\Models\ListingDismissal;
use App\Models\ListingSubscription;
use App\Models\TaxonomyTerm;
use App\Models\User;
use App\Services\Listings\ListingDirectory;
use App\Services\Listings\ListingMatcher;
use App\Services\Listings\ListingPresenter;
use App\Services\Listings\ListingViewer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** INV — what a signed-in user does with the directory: save, follow, dismiss, notes, matches, section alerts. */
class InvestorDirectoryController extends Controller
{
    public function __construct(
        private readonly ListingDirectory $directory,
        private readonly ListingPresenter $presenter,
        private readonly ListingMatcher $matcher,
    ) {}

    /** PUT /directory/listings/{listing}/bookmark {kind: save|follow} */
    public function bookmark(Request $request, Listing $listing): JsonResponse
    {
        $kind = $request->validate(['kind' => ['required', 'in:save,follow']])['kind'];
        $this->visible($request, $listing);
        ListingBookmark::query()->firstOrCreate(['user_id' => $request->user()->id, 'listing_id' => $listing->id, 'kind' => $kind]);

        return $this->ok(['kind' => $kind, 'active' => true]);
    }

    /** DELETE /directory/listings/{listing}/bookmark?kind= */
    public function unbookmark(Request $request, Listing $listing): JsonResponse
    {
        $kind = $request->validate(['kind' => ['required', 'in:save,follow']])['kind'];
        ListingBookmark::query()->where(['user_id' => $request->user()->id, 'listing_id' => $listing->id, 'kind' => $kind])->delete();

        return $this->ok(['kind' => $kind, 'active' => false]);
    }

    /** GET /investor/directory/saved — saved opportunities, followed companies and what changed since they were marked. */
    public function saved(Request $request): JsonResponse
    {
        $viewer = ListingViewer::forUser($request->user());
        $marks = ListingBookmark::query()->where('user_id', $request->user()->id)->latest('created_at')->get();
        $listings = $this->directory->visible(ListingType::Startup, $viewer)->with(['sector', 'region'])->whereIn('id', $marks->pluck('listing_id'))->get()
            ->concat($this->directory->visible(ListingType::Opportunity, $viewer)->with(['sector', 'region'])->whereIn('id', $marks->pluck('listing_id'))->get())->keyBy('id');
        $alerts = ListingAlert::query()->where('user_id', $request->user()->id)->whereNot('event', 'listed')->where('created_at', '>=', now()->subDays(60))->latest('created_at')->get()->groupBy('listing_id');

        $rows = fn (ListingType $type): array => $marks->unique('listing_id')->map(fn (ListingBookmark $m): ?Listing => $listings->get($m->listing_id))
            ->filter(fn (?Listing $l): bool => $l !== null && $l->type === $type)
            ->map(fn (Listing $l): array => $this->presenter->card($l, $viewer) + ['changes' => $this->changes($alerts->get($l->id))])->values()->all();

        return $this->ok(['opportunities' => $rows(ListingType::Opportunity), 'startups' => $rows(ListingType::Startup)]);
    }

    /** GET /investor/directory/matches — «مرشّح لك» with the reasons, best first. */
    public function matches(Request $request): JsonResponse
    {
        $user = $request->user();
        $viewer = ListingViewer::forUser($user);
        $profile = $user->investorProfile;
        if ($profile === null || ! $viewer->isMember()) {
            return $this->ok(['opportunities' => [], 'startups' => [], 'ready' => false]);
        }
        $criteria = $this->matcher->criteria($profile);
        $hidden = ListingDismissal::query()->where('user_id', $user->id)->pluck('listing_id');
        $rows = fn (ListingType $type): array => $this->matcher->rank(
            $this->directory->visible($type, $viewer)->when($type === ListingType::Opportunity, fn ($q) => $q->openDeals())->whereNotIn('id', $hidden)->with(['sector', 'region'])->get(), $criteria,
        )->take(60)->map(fn (array $r): array => $this->presenter->card($r['listing'], $viewer) + ['match_score' => $r['score'], 'match_reasons' => $r['reasons']])->all();

        return $this->ok(['opportunities' => $rows(ListingType::Opportunity), 'startups' => $rows(ListingType::Startup), 'ready' => true, 'dismissed' => $hidden->count()]);
    }

    /** POST /investor/directory/match-count — live count while the investment profile is being filled in. */
    public function matchCount(Request $request): JsonResponse
    {
        $data = $request->validate([
            'focus' => ['array', 'max:6'], 'focus.*' => [Rule::in(FocusArea::values())], 'stage' => ['nullable', Rule::in(ListingStage::values())],
            'amount' => ['nullable', 'numeric', 'min:0'], 'region_ids' => ['array'], 'region_ids.*' => ['integer'], 'investment_type_ids' => ['array'], 'investment_type_ids.*' => ['integer'],
        ]);
        $keys = fn (string $field, string $group): array => TaxonomyTerm::query()->group($group)->whereIn('id', $data[$field] ?? [])->pluck('key')->all();
        $criteria = [
            'focus' => $data['focus'] ?? [], 'sectors' => [], 'stages' => isset($data['stage']) ? [$data['stage']] : [], 'amount' => isset($data['amount']) ? (float) $data['amount'] : null,
            'regions' => $keys('region_ids', 'regions'), 'instruments' => $keys('investment_type_ids', 'investment_types'),
        ];
        // Counted over what every member may see, so the number never hints at partners-only opportunities.
        $viewer = ListingViewer::as(ListingViewer::AFFILIATE);
        $count = fn (ListingType $type): int => $this->matcher->rank($this->directory->visible($type, $viewer)->with(['sector', 'region'])->get(), $criteria)->count();

        return $this->ok(['opportunities' => $count(ListingType::Opportunity), 'startups' => $count(ListingType::Startup)]);
    }

    /** POST /directory/listings/{listing}/dismiss {reason} */
    public function dismiss(Request $request, Listing $listing): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', Rule::in(ListingDismissal::REASONS)]]);
        ListingDismissal::query()->updateOrCreate(['user_id' => $request->user()->id, 'listing_id' => $listing->id], $data);

        return $this->ok(['dismissed' => true]);
    }

    /** DELETE /directory/listings/{listing}/dismiss — undo */
    public function undismiss(Request $request, Listing $listing): JsonResponse
    {
        ListingDismissal::query()->where(['user_id' => $request->user()->id, 'listing_id' => $listing->id])->delete();

        return $this->ok(['dismissed' => false]);
    }

    /** DELETE /investor/directory/dismissed — bring every dismissed match back. */
    public function restoreDismissed(Request $request): JsonResponse
    {
        ListingDismissal::query()->where('user_id', $request->user()->id)->delete();

        return $this->ok(['dismissed' => 0]);
    }

    /** PUT /directory/subscriptions {type, category?, active} — «أبلغني عند إضافة فرصة» */
    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(ListingType::values())], 'category' => ['nullable', Rule::in(ListingCategory::values())], 'active' => ['required', 'boolean']]);
        $key = ['user_id' => $request->user()->id, 'type' => $data['type'], 'category' => $data['category'] ?? ''];
        $data['active'] ? ListingSubscription::query()->firstOrCreate($key) : ListingSubscription::query()->where($key)->delete();

        return $this->ok(['active' => (bool) $data['active']]);
    }

    /** GET /directory/listings/{listing}/note — private to its author. */
    public function note(Request $request, Listing $listing): JsonResponse
    {
        return $this->ok($this->noteRow($request->user(), $listing));
    }

    /** PUT /directory/listings/{listing}/note {body} — an empty body removes the note. */
    public function saveNote(Request $request, Listing $listing): JsonResponse
    {
        $this->visible($request, $listing);
        $body = trim((string) ($request->validate(['body' => ['nullable', 'string', 'max:5000']])['body'] ?? ''));
        $key = ['user_id' => $request->user()->id, 'opportunity_id' => $listing->opportunity_id];
        $note = InvestorNote::query()->where($key)->latest('id')->first();
        if ($body === '') {
            $note?->delete();
        } elseif ($note !== null) {
            $note->update(['body' => $body]);
        } else {
            InvestorNote::query()->create($key + ['body' => $body, 'tags' => []]);
        }

        return $this->ok($this->noteRow($request->user(), $listing));
    }

    /** @return array{body: string, updated_at: ?string} */
    private function noteRow(User $user, Listing $listing): array
    {
        $note = InvestorNote::query()->where('user_id', $user->id)->where('opportunity_id', $listing->opportunity_id)->latest('id')->first();

        return ['body' => (string) ($note?->body ?? ''), 'updated_at' => $note?->updated_at?->toIso8601String()];
    }

    /** @param Collection<int, ListingAlert>|null $alerts @return array<int, array{label: string, at: ?string}> */
    private function changes(?Collection $alerts): array
    {
        $names = ['round' => 'new_round', 'document' => 'new_document', 'impact' => 'impact_reading', 'update' => 'update'];

        return $alerts === null ? [] : $alerts->take(3)->map(fn (ListingAlert $a): array => [
            'label' => __('notifications.listing.changes.'.($names[explode(':', $a->event)[0]] ?? 'update')), 'at' => $a->created_at?->toIso8601String(),
        ])->values()->all();
    }

    private function visible(Request $request, Listing $listing): void
    {
        abort_unless($this->directory->visible($listing->type, ListingViewer::forUser($request->user()))->whereKey($listing->id)->exists(), 404);
    }
}
