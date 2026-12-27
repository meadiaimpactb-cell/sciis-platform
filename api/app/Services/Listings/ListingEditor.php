<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\ConsentType;
use App\Enums\DealStatus;
use App\Enums\ListingCategory;
use App\Enums\ListingStatus;
use App\Enums\ListingType;
use App\Enums\OpportunityStatus;
use App\Exceptions\DomainException;
use App\Models\Listing;
use App\Models\ListingUpdate;
use App\Models\NewsPost;
use App\Models\Opportunity;
use App\Models\TaxonomyTerm;
use App\Models\User;
use App\Notifications\ListingNotification;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\SettingsService;
use App\Support\ListingFields;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ENT / ADM — life of a directory profile: draft → review → published. Edits of a published profile wait in `draft`
 * while the published version stays online; what the council did not check is shown as «مصرّح به».
 */
class ListingEditor
{
    public function __construct(
        private readonly ListingContent $content,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
        private readonly SettingsService $settings,
        private readonly ConsentRecorder $consents,
    ) {}

    // ---------------------------------------------------------------- owner

    /** Creates the listing of an application, with its first draft built from the answers already given. */
    public function createFor(Opportunity $opportunity, ListingType $type, ?ListingCategory $category = null, ?User $actor = null): Listing
    {
        $existing = Listing::query()->withTrashed()->where('opportunity_id', $opportunity->id)->first();
        if ($existing !== null) {
            return $existing;
        }
        $draft = $this->content->seed($opportunity, $type, $category);

        $listing = Listing::query()->create([
            'opportunity_id' => $opportunity->id,
            'type' => $type,
            'category' => $type === ListingType::Opportunity ? $category : null,
            'slug' => 'd-'.Str::lower(Str::random(16)), // replaced on first publication
            'name_ar' => Str::limit((string) ($draft['basics']['name_ar'] ?? $opportunity->name), 185),
            'name_en' => $draft['basics']['name_en'] ?? null,
            'draft' => $draft,
        ]);
        $this->audit->log('listing.created', $listing, null, ['type' => $type->value], $actor);

        return $listing;
    }

    /** The document being edited: the pending draft, or a copy of the published one. @return array<string, mixed> */
    public function working(Listing $listing): array
    {
        return (array) ($listing->draft ?? $listing->content ?? []);
    }

    /** none = nothing pending; draft = being edited; in_review = with the council; changes_requested = returned. */
    public function reviewState(Listing $listing): string
    {
        if ($listing->submitted_at !== null && $listing->draft !== null) {
            return 'in_review';
        }
        if ($listing->review_note !== null && $listing->draft !== null) {
            return 'changes_requested';
        }

        return $listing->draft !== null ? 'draft' : 'none';
    }

    /**
     * Autosave of one section. Editing while the council reviews takes the profile back to a draft.
     *
     * @param  array<string, mixed>  $data  validated section
     */
    public function saveSection(Listing $listing, string $section, array $data, User $actor): Listing
    {
        $doc = $this->working($listing);
        if ($section === 'basics' && $listing->isPublished() && $listing->type === ListingType::Opportunity
            && isset($data['category']) && $data['category'] !== $listing->category?->value) {
            throw new DomainException(__('listings.errors.category_fixed'), 'category_fixed', 422, ['category' => [__('listings.errors.category_fixed')]]);
        }
        // The fact sheet belongs to the category: changing the category starts a new one.
        if ($section === 'basics' && ($data['category'] ?? null) !== ($doc['basics']['category'] ?? null)) {
            unset($doc['fact_sheet']);
        }

        $doc[$section] = $this->compact($data);
        $listing->draft = $doc;
        $listing->submitted_at = null;
        if (! $listing->isPublished()) {
            $listing->name_ar = Str::limit((string) ($doc['basics']['name_ar'] ?? $listing->name_ar), 185);
            $listing->name_en = $doc['basics']['name_en'] ?? null;
            $listing->category = ListingCategory::tryFrom((string) ($doc['basics']['category'] ?? '')) ?? $listing->category;
            if ($listing->status === ListingStatus::InReview) {
                $listing->status = ListingStatus::Draft;
            }
        }
        $listing->save();

        return $listing;
    }

    /** @param array<string, mixed> $levels */
    public function saveVisibility(Listing $listing, array $levels, User $actor): Listing
    {
        $before = $listing->visibility;
        $listing->visibility = ListingFields::normalizeVisibility($listing->type, $levels);
        $listing->save();
        $this->audit->log('listing.visibility_changed', $listing, ['visibility' => $before], ['visibility' => $listing->visibility], $actor);

        return $listing;
    }

    /** Owner → council. The owner has to accept the publication of exactly this version. */
    public function submit(Listing $listing, User $owner, bool $consent): Listing
    {
        if ($listing->draft === null) {
            throw new DomainException(__('listings.errors.nothing_pending'), 'nothing_pending', 422);
        }
        if (! $consent) {
            throw new DomainException(__('listings.errors.consent_publish'), 'consent_required', 422, ['consent' => [__('listings.errors.consent_publish')]]);
        }
        $state = $this->content->completeness($listing->type, (array) $listing->draft);
        if ($state['missing'] !== []) {
            throw new DomainException(__('listings.errors.incomplete'), 'listing_incomplete', 422, ['missing' => array_column($state['missing'], 'label')]);
        }
        $this->assertEligible($listing);

        DB::transaction(function () use ($listing, $owner): void {
            $listing->fill([
                'submitted_at' => now(), 'owner_approved_at' => now(), 'review_note' => null,
                'status' => $listing->isPublished() ? ListingStatus::Published : ListingStatus::InReview,
            ])->save();
            $this->consents->record($owner, ConsentType::ProfilePublication, (string) $this->settings->get('legal.terms_version', '1.0'), $listing);
            $this->audit->log('listing.submitted', $listing, null, null, $owner);
        });
        $this->notifications->sendToMany($this->reviewers(), new ListingNotification($listing, 'submitted'));

        return $listing;
    }

    /** Closing the round is immediate; opening one goes through the review like any other number. */
    public function closeRound(Listing $listing, User $actor): Listing
    {
        foreach (['content', 'draft'] as $column) {
            if ($listing->{$column} !== null) {
                $doc = (array) $listing->{$column};
                $doc['ask']['is_raising'] = false;
                $listing->{$column} = $doc;
            }
        }
        $listing->is_raising = false;
        if ($listing->type === ListingType::Opportunity) {
            $listing->deal_status = DealStatus::Closed;
        }
        $listing->data_updated_at = now();
        $listing->save();
        $this->audit->log('listing.round_closed', $listing, null, null, $actor);

        return $listing;
    }

    /** The published terms are still right: renews the «آخر تحديث» date without an edit. */
    public function confirmData(Listing $listing, User $actor): Listing
    {
        $listing->forceFill(['data_updated_at' => now(), 'stale_reminded_at' => null])->save();
        $this->audit->log('listing.data_confirmed', $listing, null, null, $actor);

        return $listing;
    }

    // ---------------------------------------------------------------- council

    /** Sections whose pending version differs from the published one. @return array<int, string> */
    public function changedSections(Listing $listing): array
    {
        if ($listing->draft === null) {
            return [];
        }
        $old = (array) $listing->content;
        $new = (array) $listing->draft;

        return array_values(array_filter(ListingFields::sections($listing->type), fn (string $s): bool => ($old[$s] ?? []) != ($new[$s] ?? [])));
    }

    /**
     * Publishes the pending version. A changed section keeps its «متحقق منه» tag only when the reviewer ticks it again.
     *
     * @param  array{verified?: array<int, string>, audience?: string, deal_status?: string, evaluation_summary_ar?: ?string, evaluation_summary_en?: ?string, early_access?: bool, opens_on?: ?string}  $options
     */
    public function publish(Listing $listing, User $staff, array $options = []): Listing
    {
        $deal = DealStatus::tryFrom((string) ($options['deal_status'] ?? '')) ?? $listing->deal_status;
        $this->assertEligible($listing, $deal);
        $first = $listing->published_at === null;
        $before = (array) $listing->content;
        $changed = $this->changedSections($listing);
        $doc = $this->working($listing);
        if ($this->content->missingFor($listing->type, $doc, $deal) !== []) {
            throw new DomainException(__('listings.errors.incomplete'), 'listing_incomplete', 422);
        }
        $wasSoon = ! $first && $listing->deal_status === DealStatus::ComingSoon;

        DB::transaction(function () use ($listing, $staff, $options, $changed, $doc, $first): void {
            $listing->content = $doc;
            $listing->draft = null;
            $this->project($listing, $doc);
            if ($first) {
                $listing->slug = $this->uniqueSlug($listing);
                $listing->published_at = now();
                $days = $listing->type === ListingType::Opportunity ? $this->settings->int('directory.early_access_days', 3) : 0;
                $listing->early_access_until = $days > 0 && ($options['early_access'] ?? true) ? now()->addDays($days) : null;
            }
            $listing->verifications = $this->verified($listing, $changed, (array) ($options['verified'] ?? []), $staff);
            $listing->fill([
                'status' => ListingStatus::Published, 'submitted_at' => null, 'review_note' => null, 'published_by' => $staff->id,
                'audience' => $options['audience'] ?? $listing->audience,
                'evaluation_summary_ar' => $options['evaluation_summary_ar'] ?? $listing->evaluation_summary_ar,
                'evaluation_summary_en' => $options['evaluation_summary_en'] ?? $listing->evaluation_summary_en,
                'data_updated_at' => $changed !== [] || $first ? now() : $listing->data_updated_at,
                'stale_reminded_at' => null,
            ]);
            if (isset($options['deal_status'])) {
                $listing->deal_status = DealStatus::from($options['deal_status']);
            } elseif ($listing->type === ListingType::Opportunity && in_array('ask', $changed, true) && $listing->deal_status === DealStatus::Closed) {
                $listing->deal_status = DealStatus::Open; // reopened by the owner, checked by the council
            }
            if (array_key_exists('opens_on', $options)) {
                $listing->opens_on = $options['opens_on'];
            }
            $this->keepOpeningDay($listing);
            $this->syncEvaluation($listing);
            $listing->save();
            $this->audit->log('listing.published', $listing, null, ['sections' => $changed, 'audience' => $listing->audience], $staff);
        });

        $this->notifications->send($listing->opportunity->owner, new ListingNotification($listing, 'published'));
        app(ListingAlerts::class)->published($listing, $first, $before);
        if ($wasSoon && $listing->deal_status === DealStatus::Open) {
            app(ListingAlerts::class)->opened($listing);
        }

        return $listing;
    }

    public function requestChanges(Listing $listing, User $staff, string $note): Listing
    {
        if ($this->reviewState($listing) !== 'in_review') {
            throw new DomainException(__('listings.errors.nothing_pending'), 'nothing_pending', 422);
        }
        $listing->fill(['submitted_at' => null, 'review_note' => $note, 'status' => $listing->isPublished() ? ListingStatus::Published : ListingStatus::ChangesRequested])->save();
        $this->audit->log('listing.changes_requested', $listing, null, ['note' => $note], $staff);
        $this->notifications->send($listing->opportunity->owner, new ListingNotification($listing, 'changes_requested', $note));

        return $listing;
    }

    /**
     * Council controls of a published entry: audience, deal status, verification ticks, evaluation summary, listed or not.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateControls(Listing $listing, User $staff, array $data): Listing
    {
        $before = $listing->only(['audience', 'deal_status', 'opens_on', 'verifications', 'status', 'early_access_until']);
        $was = $listing->deal_status;
        foreach (['audience', 'evaluation_summary_ar', 'evaluation_summary_en'] as $field) {
            if (array_key_exists($field, $data)) {
                $listing->{$field} = $data[$field];
            }
        }
        if (isset($data['deal_status'])) {
            $listing->deal_status = DealStatus::from($data['deal_status']);
            if ($listing->published_at !== null && $listing->deal_status !== $was) {
                $this->assertReady($listing);
            }
        }
        if (array_key_exists('opens_on', $data)) {
            $listing->opens_on = $data['opens_on'];
        }
        $this->keepOpeningDay($listing);
        if (array_key_exists('verified', $data)) {
            $listing->verifications = $this->verified($listing, ListingFields::VERIFIABLE[$listing->type->value], (array) $data['verified'], $staff, keepDates: true);
        }
        if (array_key_exists('early_access_until', $data)) {
            $listing->early_access_until = $data['early_access_until'];
        }
        if (array_key_exists('listed', $data) && $listing->published_at !== null) {
            $listing->status = $data['listed'] ? ListingStatus::Published : ListingStatus::Unlisted;
        }
        $this->syncEvaluation($listing);
        $listing->save();
        $this->audit->log('listing.controls_changed', $listing, $before, $listing->only(['audience', 'deal_status', 'opens_on', 'verifications', 'status', 'early_access_until']), $staff);
        if ($was === DealStatus::ComingSoon && $listing->deal_status === DealStatus::Open) {
            app(ListingAlerts::class)->opened($listing);
        }

        return $listing;
    }

    /** «قريبًا» whose opening day has come: opens by itself when its file is complete and approved, else it waits. */
    public function openDue(): int
    {
        $opened = 0;
        Listing::query()->published()->ofType(ListingType::Opportunity)->where('deal_status', DealStatus::ComingSoon->value)
            ->whereDate('opens_on', '<=', now('Asia/Riyadh')->toDateString())->with(['sector', 'region', 'opportunity'])->get()
            ->each(function (Listing $listing) use (&$opened): void {
                if (! $this->isReadyToOpen($listing)) {
                    return;
                }
                $listing->deal_status = DealStatus::Open;
                $listing->opens_on = null;
                $listing->save();
                $this->audit->log('listing.controls_changed', $listing, ['deal_status' => DealStatus::ComingSoon->value], ['deal_status' => DealStatus::Open->value], null);
                app(ListingAlerts::class)->opened($listing);
                $opened++;
            });

        return $opened;
    }

    /** The published version has everything an open opportunity needs, and its application passed the evaluation. */
    public function isReadyToOpen(Listing $listing): bool
    {
        return $this->isEligible($listing) && $this->content->completeness($listing->type, (array) $listing->content)['missing'] === [];
    }

    // ---------------------------------------------------------------- updates (news tab)

    /** @param array<string, mixed> $data */
    public function addUpdate(Listing $listing, User $actor, array $data): ListingUpdate
    {
        $review = $this->settings->bool('directory.updates_require_review', true) && ! $actor->isStaff();
        $update = $listing->updates()->create($data + ['created_by' => $actor->id, 'status' => $review ? 'pending' : 'published']);
        $this->audit->log('listing.update_added', $update, null, ['title' => $update->title_ar, 'status' => $update->status], $actor);
        if ($review) {
            $this->notifications->sendToMany($this->reviewers(), new ListingNotification($listing, 'update_submitted'));
        } else {
            app(ListingAlerts::class)->changed($listing, 'update', 'update:'.$update->id);
        }

        return $update;
    }

    /** @param array{status: string, review_note?: ?string, to_media_centre?: bool} $data */
    public function reviewUpdate(ListingUpdate $update, User $staff, array $data): ListingUpdate
    {
        $was = $update->status;
        $update->fill(['status' => $data['status'], 'review_note' => $data['review_note'] ?? null, 'reviewed_by' => $staff->id]);

        // «أرسل إلى المركز الإعلامي» → an unpublished article the media team finishes in the content area.
        if ($update->status === 'published' && ! empty($data['to_media_centre']) && $update->news_post_id === null) {
            $post = NewsPost::query()->create([
                'slug' => $this->uniqueNewsSlug($update), 'title_ar' => $update->title_ar, 'title_en' => $update->title_en ?? $update->title_ar,
                'body_ar' => $update->body_ar ?? '', 'body_en' => $update->body_en ?? $update->body_ar ?? '', 'listing_id' => $update->listing_id, 'is_published' => false,
            ]);
            $update->news_post_id = $post->id;
        }
        $update->save();
        $this->audit->log('listing.update_reviewed', $update, ['status' => $was], ['status' => $update->status], $staff);
        if ($update->status === 'published' && $was !== 'published') {
            app(ListingAlerts::class)->changed($update->listing, 'update', 'update:'.$update->id);
        }

        return $update;
    }

    // ---------------------------------------------------------------- projection

    /** Copies what the directory filters and sorts on out of the document. @param array<string, mixed> $doc */
    public function project(Listing $listing, array $doc): void
    {
        $b = (array) ($doc['basics'] ?? []);
        $ask = (array) ($doc['ask'] ?? []);
        $startup = $listing->type === ListingType::Startup;
        $term = fn (string $group, ?string $key): ?TaxonomyTerm => $key !== null ? TaxonomyTerm::query()->group($group)->where('key', $key)->first() : null;
        $sector = $term('sectors', $b['sector'] ?? null);
        $region = $term('regions', $b['region'] ?? null);
        $raising = ! $startup || ! empty($ask['is_raising']);
        $rounds = collect((array) ($doc['funding']['rounds'] ?? []))->sortByDesc('date')->values();
        $num = fn (string $k): ?float => $raising && isset($ask[$k]) && $ask[$k] !== '' ? (float) $ask[$k] : null;

        $listing->fill([
            'name_ar' => $b['name_ar'] ?? $listing->name_ar, 'name_en' => $b['name_en'] ?? null,
            'tagline_ar' => $b['tagline_ar'] ?? null, 'tagline_en' => $b['tagline_en'] ?? null,
            'logo_path' => $b['logo'] ?? null, 'cover_path' => $b['cover'] ?? null,
            'sector_id' => $sector?->id, 'region_id' => $region?->id, 'stage' => $b['stage'] ?? null, 'city' => $b['city'] ?? null,
            'category' => $startup ? null : ($b['category'] ?? $listing->category), 'entity_type' => $startup ? null : ($b['entity_type'] ?? null),
            'founded_year' => $startup ? ($b['founded_year'] ?? null) : null, 'team_size' => $startup ? ($b['team_size'] ?? null) : null,
            'impact_areas' => array_values((array) ($b['impact_areas'] ?? [])),
            'is_raising' => $startup && $raising,
            'round_type' => $raising ? ($ask['round_type'] ?? null) : null, 'instrument' => $raising ? ($ask['instrument'] ?? null) : null,
            'amount_sought' => $num('amount_sought'), 'amount_committed' => $num('amount_committed'), 'min_ticket' => $num('min_ticket'), 'max_ticket' => $num('max_ticket'),
            'expected_return_min' => $num('expected_return_min'), 'expected_return_max' => $num('expected_return_max'),
            'tenor_months' => $raising && isset($ask['tenor_months']) ? (int) $ask['tenor_months'] : null, 'closes_on' => $raising ? ($ask['closes_on'] ?? null) : null,
            'total_raised' => $rounds->isEmpty() ? null : (float) $rounds->sum(fn (array $r): float => (float) ($r['amount'] ?? 0)),
            'last_round_on' => $rounds->first()['date'] ?? null, 'last_round_type' => $rounds->first()['round_type'] ?? null,
            'last_round_amount' => isset($rounds->first()['amount']) ? (float) $rounds->first()['amount'] : null,
        ]);
        // The entity behind an opportunity is hidden from visitors, so its name is never searchable.
        $listing->search_text = mb_strtolower(implode(' ', array_filter([
            $listing->name_ar, $listing->name_en, $listing->tagline_ar, $listing->tagline_en, $listing->city,
            $sector?->label_ar, $sector?->label_en, $region?->label_ar, $region?->label_en, $listing->category?->label(),
            $startup ? ($doc['overview']['about_ar'] ?? null) : null, $startup ? ($doc['overview']['about_en'] ?? null) : null,
        ])));
    }

    /** Average of the submitted evaluations, copied to the badge (never editable by the owner). */
    public function syncEvaluation(Listing $listing): void
    {
        $evaluations = $listing->opportunity->evaluationAssignments()->with('evaluation')->get()->pluck('evaluation')->filter();
        if ($evaluations->isEmpty()) {
            return;
        }
        $axis = function (string $key) use ($evaluations): ?float {
            $values = $evaluations->map(fn ($e) => $e->axis_totals[$key]['weighted'] ?? null)->filter(fn ($v): bool => $v !== null);

            return $values->isEmpty() ? null : round((float) $values->avg(), 2);
        };
        $listing->fill([
            'score' => round((float) $evaluations->avg(fn ($e): float => (float) $e->overall), 2),
            'score_readiness' => $axis('readiness'), 'score_feasibility' => $axis('feasibility'), 'score_impact' => $axis('impact'),
            'evaluated_on' => $listing->opportunity->evaluation_approved_at?->toDateString() ?? $evaluations->max('submitted_at'),
        ]);
    }

    // ---------------------------------------------------------------- helpers

    public function isEligible(Listing $listing): bool
    {
        $status = $listing->opportunity->status;

        return $status === OpportunityStatus::Eligible || $status->isConnectedOrLater();
    }

    /** The council may announce «قريبًا» while the evaluation is still running, never for a refused or withdrawn application. */
    public function canAnnounce(Listing $listing): bool
    {
        return $listing->type === ListingType::Opportunity
            && ! in_array($listing->opportunity->status, [OpportunityStatus::Draft, OpportunityStatus::NotEligible, OpportunityStatus::Withdrawn, OpportunityStatus::Closed], true);
    }

    /** The opening day means something only while the opportunity is «قريبًا». */
    private function keepOpeningDay(Listing $listing): void
    {
        if ($listing->deal_status !== DealStatus::ComingSoon) {
            $listing->opens_on = null;
        }
    }

    /** A published opportunity opens for requests only with a complete, approved file. */
    private function assertReady(Listing $listing): void
    {
        if ($listing->deal_status !== DealStatus::Open) {
            return;
        }
        $this->assertEligible($listing);
        $missing = $this->content->completeness($listing->type, (array) $listing->content)['missing'];
        if ($missing !== []) {
            $message = __('listings.errors.open_incomplete', ['items' => implode('، ', array_column($missing, 'label'))]);
            throw new DomainException($message, 'listing_incomplete', 422, ['deal_status' => [$message]]);
        }
    }

    private function assertEligible(Listing $listing, ?DealStatus $deal = null): void
    {
        if ($deal === DealStatus::ComingSoon && $this->canAnnounce($listing)) {
            return;
        }
        if (! $this->isEligible($listing)) {
            throw new DomainException(__('listings.errors.not_eligible', ['status' => $listing->opportunity->status->label()]), 'listing_not_eligible', 422);
        }
    }

    /**
     * @param  array<int, string>  $changed
     * @param  array<int, string>  $ticked
     * @return array<string, array{at: string, by: int}>
     */
    private function verified(Listing $listing, array $changed, array $ticked, User $staff, bool $keepDates = false): array
    {
        $old = (array) $listing->verifications;
        $out = [];
        foreach (ListingFields::VERIFIABLE[$listing->type->value] as $section) {
            if (in_array($section, $ticked, true)) {
                $out[$section] = $keepDates && isset($old[$section]) ? $old[$section] : ['at' => today()->toDateString(), 'by' => $staff->id];
            } elseif (isset($old[$section]) && ! in_array($section, $changed, true)) {
                $out[$section] = $old[$section];
            }
        }

        return $out;
    }

    private function uniqueSlug(Listing $listing): string
    {
        $base = Str::limit(Str::slug((string) ($listing->name_en ?: $listing->name_ar)), 100, '') ?: $listing->type->value.'-'.$listing->id;
        $slug = $base;
        for ($i = 2; Listing::query()->withTrashed()->where('slug', $slug)->whereKeyNot($listing->id)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    private function uniqueNewsSlug(ListingUpdate $update): string
    {
        $base = Str::limit(Str::slug((string) ($update->title_en ?: $update->title_ar)), 90, '') ?: 'company-news';

        return $base.'-'.Str::lower(Str::random(5));
    }

    /** Removes blanks so "filled" and "changed" mean what they say. @param array<array-key, mixed> $data @return array<array-key, mixed> */
    private function compact(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = $this->compact($value);
                if ($value === [] && ! is_int($key)) {
                    continue;
                }
            }
            if ($value !== null && $value !== '') {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /** @return Collection<int, User> */
    public function reviewers(): Collection
    {
        return User::query()->staff()->active()->permission('teasers.approve')->get();
    }
}
