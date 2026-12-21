<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\FocusArea;
use App\Enums\InvestorKind;
use App\Enums\ListingRequestStatus as S;
use App\Enums\ListingRequestType;
use App\Enums\MembershipTier;
use App\Models\DocumentShare;
use App\Models\ListingRequest;
use App\Models\ListingRequestEvent;
use App\Models\ListingRequestFeedback;
use App\Models\TaxonomyTerm;
use App\Models\User;
use App\Services\SettingsService;

/** REQ — a request as one side sees it. The company gets the anonymous summary until `identity_revealed_at` is set. */
class ListingRequestPresenter
{
    /** @var array<string, array<string, string>> */
    private array $labels = [];

    public function __construct(private readonly ListingPresenter $listings, private readonly SettingsService $settings) {}

    public const WITH = ['listing.sector', 'listing.opportunity.owner', 'investor.investorProfile', 'investor.organization', 'declineReason', 'events', 'feedback', 'share.document', 'interest.opportunity', 'followUpOf'];

    /** @return array<string, mixed> */
    public function item(ListingRequest $r, string $side): array
    {
        $listing = $r->listing;
        $council = $side === 'council';
        $revealed = $r->identityRevealed();
        $hours = $this->settings->int('requests.reschedule_hours', 24);
        $changeable = $r->status === S::Scheduled && $r->starts_at !== null && now()->addHours($hours)->lte($r->starts_at);
        $ended = $r->starts_at !== null && $r->starts_at->isPast();
        // the council reads both outcomes: the company's in `mine`, the investor's in `theirs`
        $mine = $r->feedback->firstWhere('party', $council ? 'company' : $side);
        $other = $side === 'investor' ? 'company' : 'investor';
        $meetingDone = $r->type === ListingRequestType::Pitch && $ended && $r->status->in([S::Scheduled, S::Completed]);

        return [
            'id' => $r->uuid,
            'type' => $r->type->value,
            'type_label' => $r->type->labelFor($listing->type),
            'status' => $r->status->value,
            'status_label' => $r->status->label(),
            'tone' => $r->status->tone(),
            'is_open' => $r->status->isOpen(),
            'is_priority' => $r->is_priority,
            'created_at' => $r->created_at?->toIso8601String(),
            'updated_at' => $r->updated_at?->toIso8601String(),
            'expires_at' => $r->expires_at?->toIso8601String(),
            'responded_at' => $r->responded_at?->toIso8601String(),
            'next' => $this->next($r, $side),
            'listing' => [
                'id' => $listing->uuid, 'type' => $listing->type->value, 'name' => $listing->displayName(), 'path' => $listing->isPublished() ? $listing->path() : null,
                'logo_url' => $this->listings->fileUrl($listing->logo_path), 'sector' => $listing->sector?->label(),
            ],
            'note' => $r->note,
            'ticket_amount' => $r->ticket_amount,
            'format' => $r->format !== null ? ['key' => $r->format, 'label' => __('listings.formats.'.$r->format)] : null,
            'topics' => array_map(fn (string $t): array => ['key' => $t, 'label' => __('listings.topics.'.$t)], (array) $r->topics),
            'slots' => (array) $r->slots,
            'proposed_start' => $r->proposed_start?->toIso8601String(),
            'awaiting_party' => $r->awaiting_party,
            'meeting' => $r->starts_at !== null ? [
                'starts_at' => $r->starts_at->toIso8601String(), 'ends_at' => $r->ends_at?->toIso8601String(), 'url' => $r->status->in([S::Scheduled, S::Completed]) ? $r->meeting_url : null,
                'location' => $r->location, 'pitch_minutes' => $this->settings->int('requests.pitch_minutes', 10),
            ] : null,
            'decline' => $r->status->in([S::Declined, S::Rejected]) ? ['reason' => $r->declineReason?->label(), 'note' => $r->decline_note] : null,
            'investor' => $side === 'investor' ? null : [
                'summary' => $this->summary((array) $r->investor_summary),
                'identity' => $revealed || $council ? $this->identity($r->investor) : null,
            ],
            'company_contact' => $side === 'investor' && $revealed ? $this->companyContact($r) : null,
            'deck' => $this->deck($r->share, $side),
            'opportunity_file' => $side === 'investor' && $r->interest !== null && $r->status === S::Accepted ? ['path' => '/app/opportunities/'.$r->interest->opportunity?->uuid] : null,
            'feedback' => [
                'mine' => $mine !== null ? $this->feedback($mine, true) : null,
                // The other side's outcome is shared by choice, or once both are interested.
                'theirs' => ($f = $r->feedback->firstWhere('party', $other)) !== null && ($f->share_outcome || $r->connected_at !== null || $council) ? $this->feedback($f, false) : null,
            ],
            'connected_at' => $r->connected_at?->toIso8601String(),
            'follow_up_of' => $r->followUpOf?->uuid,
            'timeline' => $this->timeline($r, $side),
            'can' => [
                'cancel' => $side === 'investor' ? $r->status->in([S::Submitted, S::InReview, S::AwaitingStartup, S::Accepted]) || $changeable : $side === 'company' && $changeable,
                'accept' => $side === 'company' && $r->status === S::AwaitingStartup && $r->awaiting_party !== 'investor',
                'decline' => $side === 'company' && $r->status === S::AwaitingStartup,
                'propose' => $r->type === ListingRequestType::Pitch && ! $council && (($r->status === S::AwaitingStartup && $r->awaiting_party === $side) || ($changeable && $r->proposed_start === null)),
                'confirm' => ! $council && $r->proposed_start !== null && $r->awaiting_party === $side && $r->status->in([S::AwaitingStartup, S::Scheduled]),
                'feedback' => ! $council && $meetingDone && $mine === null,
                'no_show' => ! $council && $meetingDone && $r->feedback->isEmpty() && $r->starts_at?->gt(now()->subDays(7)),
                'follow_up' => $side === 'investor' && $r->connected_at !== null,
                'review' => $council && $r->status === S::InReview,
            ],
        ];
    }

    /** @return array{key: string, label: string} */
    private function next(ListingRequest $r, string $side): array
    {
        $key = match (true) {
            $r->status === S::InReview, $r->status === S::Submitted => 'awaiting_council',
            $r->proposed_start !== null && $r->awaiting_party === 'investor' => 'awaiting_investor',
            $r->status === S::AwaitingStartup, $r->proposed_start !== null => 'awaiting_company',
            $r->status === S::Scheduled => 'attend',
            $r->status === S::Accepted && $r->type === ListingRequestType::Deck && $side === 'investor' => 'open_deck',
            $r->status === S::Accepted && $r->type === ListingRequestType::Interest && $side === 'investor' => 'open_file',
            $r->status === S::Completed && $r->type === ListingRequestType::Pitch && $side !== 'council' && $r->feedback->firstWhere('party', $side) === null => 'give_feedback',
            default => 'none',
        };
        $days = $this->settings->int('requests.rerequest_days', 90);
        if ($r->status === S::Declined && $side === 'investor' && $r->responded_at !== null && $days > 0 && ($until = $r->responded_at->copy()->addDays($days))->isFuture()) {
            return ['key' => 'rerequest_after', 'label' => __('listings.next.rerequest_after', ['date' => $until->toDateString()])];
        }

        return ['key' => $key, 'label' => __('listings.next.'.$key)];
    }

    /** Labels of the stored anonymous card. @param array<string, mixed> $s @return array<string, mixed> */
    public function summary(array $s): array
    {
        $tier = MembershipTier::tryFrom((string) ($s['tier'] ?? ''));
        $kind = InvestorKind::tryFrom((string) ($s['kind'] ?? ''));

        return [
            'tier' => $tier !== null ? ['key' => $tier->value, 'label' => $tier->label()] : null,
            'kind' => $kind?->label(),
            'focus' => array_values(array_filter(array_map(fn ($f): ?string => FocusArea::tryFrom((string) $f)?->label(), (array) ($s['focus'] ?? [])))),
            'sectors' => $this->terms('sectors', (array) ($s['sectors'] ?? [])),
            'regions' => $this->terms('regions', (array) ($s['regions'] ?? [])),
            'ticket' => $s['ticket'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function identity(User $investor): array
    {
        $profile = $investor->investorProfile;

        return [
            'name' => $investor->name, 'email' => $investor->email, 'phone' => $investor->phone,
            'organization' => $investor->organization?->name, 'job_title' => $profile?->job_title, 'city' => $profile?->city, 'linkedin' => $profile?->linkedin_url,
        ];
    }

    /** @return array<string, mixed> */
    private function companyContact(ListingRequest $r): array
    {
        $c = (array) (((array) $r->listing->content)['contact'] ?? []);
        $owner = $r->listing->opportunity->owner;

        return ['name' => $c['founder_name'] ?? $owner?->name, 'email' => $c['founder_email'] ?? $owner?->email, 'phone' => $c['founder_phone'] ?? $owner?->phone];
    }

    /** The company sees that and when its deck was opened, and totals only. @return array<string, mixed>|null */
    public function deck(?DocumentShare $share, string $side): ?array
    {
        if ($share === null) {
            return null;
        }
        $views = (array) $share->page_views;

        return [
            'id' => $share->uuid, 'title' => $share->document?->title, 'active' => $share->isActive(), 'expires_at' => $share->expires_at->toIso8601String(),
            'revoked' => $share->revoked_at !== null, 'allow_download' => $share->allow_download,
            'first_opened_at' => $share->first_opened_at?->toIso8601String(),
        ] + ($side === 'investor' ? [] : ['last_opened_at' => $share->last_opened_at?->toIso8601String(), 'open_count' => $share->open_count, 'pages_viewed' => count($views), 'page_views_total' => (int) array_sum($views)]);
    }

    /** @return array<string, mixed> */
    private function feedback(ListingRequestFeedback $f, bool $own): array
    {
        $out = ['outcome' => ['key' => $f->outcome->value, 'label' => $f->outcome->label()], 'next_step' => $f->next_step, 'created_at' => $f->created_at?->toIso8601String()];

        return $own ? $out + ['private_note' => $f->private_note, 'share_outcome' => $f->share_outcome] : $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function timeline(ListingRequest $r, string $side): array
    {
        return $r->events
            // The company's history starts when the request reached it; consents belong to the investor and the council.
            ->reject(fn (ListingRequestEvent $e): bool => $side === 'company' && in_array($e->event, ['submitted', 'in_review', 'consent'], true))
            ->map(fn (ListingRequestEvent $e): array => [
                'event' => $e->event,
                'label' => __('listings.events.'.$e->event),
                'actor' => $e->actor_role !== null ? __('listings.actors.'.$e->actor_role) : null,
                'note' => $e->note,
                'at' => $e->created_at?->toIso8601String(),
                'start' => $e->data['start'] ?? null,
                'consent' => isset($e->data['type']) ? ['label' => __('enums.consent_type.'.$e->data['type']), 'version' => $e->data['version'] ?? null] : null,
            ])->values()->all();
    }

    /** @param array<int, mixed> $keys @return array<int, string> */
    private function terms(string $group, array $keys): array
    {
        $locale = app()->getLocale();
        $this->labels[$group.$locale] ??= TaxonomyTerm::query()->group($group)->get()->mapWithKeys(fn (TaxonomyTerm $t): array => [$t->key => $t->label()])->all();

        return array_values(array_filter(array_map(fn ($k): ?string => $this->labels[$group.$locale][(string) $k] ?? null, $keys)));
    }
}
