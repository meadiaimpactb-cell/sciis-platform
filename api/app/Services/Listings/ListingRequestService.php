<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\ConsentType;
use App\Enums\DealStatus;
use App\Enums\FeedbackOutcome;
use App\Enums\InterestStatus;
use App\Enums\ListingDocumentType;
use App\Enums\ListingRequestStatus as S;
use App\Enums\ListingRequestType;
use App\Enums\ListingType;
use App\Enums\MeetingParticipantRole;
use App\Enums\MeetingStatus;
use App\Enums\OwnerDecision;
use App\Exceptions\DomainException;
use App\Models\Consent;
use App\Models\DocumentShare;
use App\Models\FileAccessGrant;
use App\Models\Interest;
use App\Models\Listing;
use App\Models\ListingDocument;
use App\Models\ListingRequest;
use App\Models\ListingRequestFeedback;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\ListingRequestNotification;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\SettingsService;
use App\Support\TicketBand;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * REQ — deck, 10-minute pitch and interest requests. Dual consent: the company sees an anonymous summary until it
 * accepts, the investor sees the founder's contact only after that. Every step is a row of the request's timeline.
 */
class ListingRequestService
{
    public const TOPICS = ['business_model', 'financials', 'impact', 'team', 'terms'];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
        private readonly ConsentRecorder $consents,
        private readonly ListingAvailability $availability,
    ) {}

    // ---------------------------------------------------------------- creation

    /** @param array<string, mixed> $data note, ticket_amount, format, slots[], topics[], consent_confidentiality, consent_identity */
    public function create(Listing $listing, User $investor, ListingRequestType $type, array $data): ListingRequest
    {
        $viewer = ListingViewer::forUser($investor);
        $this->assertCanRequest($listing, $viewer, $type);
        $this->assertConsents($listing, $investor, $type, $data);
        $slots = $type === ListingRequestType::Pitch ? $this->validSlots($listing, (array) ($data['slots'] ?? []), true) : null;
        $review = $type === ListingRequestType::Pitch && $this->needsReview($viewer);

        $request = DB::transaction(function () use ($listing, $investor, $viewer, $type, $data, $slots, $review): ListingRequest {
            // Serialises two clicks of the same investor: the second one sees the first request.
            User::query()->whereKey($investor->id)->lockForUpdate()->first();
            $this->assertNoOpenRequest($listing, $investor, $type);
            $this->assertQuota($viewer, $type);

            $request = ListingRequest::query()->create([
                'type' => $type, 'listing_id' => $listing->id, 'investor_user_id' => $investor->id, 'status' => S::Submitted,
                'investor_tier' => $viewer->tier(), 'is_priority' => $viewer->isPartner(), 'investor_summary' => $this->investorSummary($investor, $viewer),
                'note' => $data['note'] ?? null,
                'ticket_amount' => $type === ListingRequestType::Interest ? ($data['ticket_amount'] ?? null) : null,
                'format' => $type === ListingRequestType::Pitch ? $data['format'] : null,
                'slots' => $slots, 'topics' => $type === ListingRequestType::Pitch ? array_values((array) ($data['topics'] ?? [])) : null,
            ]);
            $this->event($request, S::Submitted->value, 'investor', $investor);
            $this->recordConsents($request, $investor, $data);
            $this->move($request, $review ? S::InReview : S::AwaitingStartup, 'system');
            $this->audit->log('listing_request.created', $request, null, ['type' => $type->value, 'listing' => $listing->uuid], $investor);

            return $request;
        });

        $this->notify($request, 'investor', 'sent');
        if ($review) {
            $this->notifications->sendToMany($this->coordinators(), new ListingRequestNotification($request, 'review', 'council'));
        } else {
            $this->notify($request, 'company', 'submitted');
        }

        return $request;
    }

    /** A second meeting after both sides said they are interested: no quota and no council review. @param array<string, mixed> $data */
    public function followUp(ListingRequest $previous, User $investor, array $data): ListingRequest
    {
        if ($previous->connected_at === null || $previous->investor_user_id !== $investor->id) {
            throw $this->error('bad_state');
        }
        $listing = $previous->listing;
        $this->assertNoOpenRequest($listing, $investor, ListingRequestType::Pitch);
        $slots = $this->validSlots($listing, (array) ($data['slots'] ?? []), true);

        $request = DB::transaction(function () use ($previous, $listing, $investor, $data, $slots): ListingRequest {
            $request = ListingRequest::query()->create([
                'type' => ListingRequestType::Pitch, 'listing_id' => $listing->id, 'investor_user_id' => $investor->id, 'status' => S::Submitted,
                'investor_tier' => $previous->investor_tier, 'is_priority' => true, 'investor_summary' => $previous->investor_summary,
                'note' => $data['note'] ?? null, 'format' => $data['format'], 'slots' => $slots, 'topics' => array_values((array) ($data['topics'] ?? [])),
                'follow_up_of_id' => $previous->id, 'identity_revealed_at' => $previous->identity_revealed_at,
            ]);
            $this->event($request, S::Submitted->value, 'investor', $investor);
            $this->event($previous, 'follow_up', 'investor', $investor);
            $this->move($request, S::AwaitingStartup, 'system');

            return $request;
        });
        $this->notify($request, 'company', 'submitted');

        return $request;
    }

    // ---------------------------------------------------------------- council

    public function approveReview(ListingRequest $request, User $staff): ListingRequest
    {
        $this->assertStatus($request, S::InReview);
        $this->move($request, S::AwaitingStartup, 'council', $staff);
        $this->audit->log('listing_request.forwarded', $request, null, null, $staff);
        $this->notify($request, 'investor', 'forwarded');
        $this->notify($request, 'company', 'submitted');

        return $request;
    }

    public function rejectReview(ListingRequest $request, User $staff, string $reason): ListingRequest
    {
        $this->assertStatus($request, S::InReview);
        $request->decline_note = $reason;
        $this->move($request, S::Rejected, 'council', $staff, $reason);
        $this->audit->log('listing_request.rejected', $request, null, ['reason' => $reason], $staff);
        $this->notify($request, 'investor', 'rejected');

        return $request;
    }

    // ---------------------------------------------------------------- company

    /** @param array{slot?: ?string, access_days?: ?int} $data */
    public function accept(ListingRequest $request, User $owner, array $data = []): ListingRequest
    {
        $this->settle($request);
        $this->assertStatus($request, S::AwaitingStartup);

        if ($request->type === ListingRequestType::Pitch) {
            $slot = CarbonImmutable::parse((string) ($data['slot'] ?? ''));
            if (! collect((array) $request->slots)->contains(fn (string $s): bool => CarbonImmutable::parse($s)->equalTo($slot))) {
                throw $this->error('slots');
            }

            return $this->schedule($request, $slot, 'company', $owner);
        }

        $share = null;
        if ($request->type === ListingRequestType::Deck) {
            $file = $this->currentDeck($request->listing);
            if ($file === null) {
                throw $this->error('no_deck');
            }
            $share = $file;
        }

        DB::transaction(function () use ($request, $owner, $data, $share): void {
            $request->identity_revealed_at = now();
            $request->awaiting_party = null;
            if ($share !== null) {
                $days = $data['access_days'] ?? $share->access_days ?? $this->settings->int('requests.deck_access_days', 14);
                $ends = now()->addDays(max(1, (int) $days));
                DocumentShare::query()->create([
                    'listing_id' => $request->listing_id, 'listing_request_id' => $request->id, 'document_id' => $share->document_id,
                    'user_id' => $request->investor_user_id, 'allow_download' => $share->allow_download, 'expires_at' => $ends,
                ]);
                $request->expires_at = $ends;
            } else {
                $request->expires_at = null;
                $request->interest_id = $this->openInterest($request)->id;
            }
            $this->move($request, S::Accepted, 'company', $owner);
            $this->audit->log('listing_request.accepted', $request, null, ['type' => $request->type->value], $owner);
        });
        $this->notify($request, 'investor', 'accepted');

        return $request;
    }

    public function decline(ListingRequest $request, User $owner, ?int $reasonId, ?string $note): ListingRequest
    {
        $this->settle($request);
        $this->assertStatus($request, S::AwaitingStartup);
        $request->fill(['decline_reason_id' => $reasonId, 'decline_note' => $note, 'awaiting_party' => null]);
        $this->move($request, S::Declined, 'company', $owner);
        $this->audit->log('listing_request.declined', $request, null, ['reason_id' => $reasonId], $owner);
        $this->notify($request, 'investor', 'declined');

        return $request;
    }

    // ---------------------------------------------------------------- times (both sides)

    /** Another time, before acceptance or as a rescheduling. The other side has to confirm it. */
    public function propose(ListingRequest $request, User $actor, string $party, string $start): ListingRequest
    {
        $this->settle($request);
        $reschedule = $request->status === S::Scheduled;
        if ($request->type !== ListingRequestType::Pitch || ! $request->status->in([S::AwaitingStartup, S::Scheduled])) {
            throw $this->error('bad_state');
        }
        if ($reschedule) {
            $this->assertWindow($request);
        } elseif ($party === 'investor' && $request->awaiting_party !== 'investor') {
            throw $this->error('bad_state'); // the investor answers a counter-proposal, the first move is the company's
        } elseif ($party === 'company' && $request->awaiting_party === 'investor') {
            throw $this->error('bad_state');
        }
        $slot = CarbonImmutable::parse($start);
        if (! $this->availability->isFree($request->listing, $slot, $request->id)) {
            throw $this->error('slot_taken');
        }
        $other = $party === 'investor' ? 'company' : 'investor';
        $request->fill(['proposed_start' => $slot, 'awaiting_party' => $other]);
        if (! $reschedule) {
            $request->fill(['expires_at' => $this->replyDeadline(), 'expiry_reminded_at' => null]);
        }
        $request->save();
        $this->event($request, $reschedule ? 'reschedule_proposed' : 'slot_proposed', $party, $actor, null, ['start' => $slot->toIso8601String()]);
        $this->notify($request, $other, 'slot_proposed');

        return $request;
    }

    /** The side that was asked confirms the proposed time. */
    public function confirmProposal(ListingRequest $request, User $actor, string $party): ListingRequest
    {
        $this->settle($request);
        if ($request->proposed_start === null || $request->awaiting_party !== $party || ! $request->status->in([S::AwaitingStartup, S::Scheduled])) {
            throw $this->error('bad_state');
        }

        return $this->schedule($request, CarbonImmutable::parse($request->proposed_start), $party, $actor);
    }

    /** Keeps the confirmed time (a reschedule was asked for). */
    public function refuseProposal(ListingRequest $request, User $actor, string $party): ListingRequest
    {
        if ($request->status !== S::Scheduled || $request->proposed_start === null || $request->awaiting_party !== $party) {
            throw $this->error('bad_state');
        }
        $request->fill(['proposed_start' => null, 'awaiting_party' => null])->save();

        return $request;
    }

    public function cancel(ListingRequest $request, User $actor, string $party, ?string $note = null): ListingRequest
    {
        $this->settle($request);
        $allowed = $party === 'company' ? [S::Scheduled] : [S::Submitted, S::InReview, S::AwaitingStartup, S::Accepted, S::Scheduled];
        if (! $request->status->in($allowed)) {
            throw $this->error('bad_state');
        }
        if ($request->status === S::Scheduled) {
            $this->assertWindow($request);
        }
        $companyKnows = $request->status->in(S::visibleToCompany());

        DB::transaction(function () use ($request, $actor, $party, $note): void {
            $request->fill(['awaiting_party' => null, 'proposed_start' => null]);
            $this->move($request, S::Cancelled, $party, $actor, $note);
            $request->meeting?->update(['status' => MeetingStatus::Cancelled]);
            DocumentShare::query()->where('listing_request_id', $request->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        });
        $this->audit->log('listing_request.cancelled', $request, null, ['by' => $party], $actor);
        if ($party === 'company') {
            $this->notify($request, 'investor', 'cancelled');
        } elseif ($companyKnows) {
            $this->notify($request, 'company', 'cancelled');
        }

        return $request;
    }

    public function reportNoShow(ListingRequest $request, User $actor, string $party): ListingRequest
    {
        if (! $request->status->in([S::Scheduled, S::Completed]) || $request->starts_at === null || $request->starts_at->isFuture()
            || $request->feedback()->exists() || $request->starts_at->lt(now()->subDays(7))) {
            throw $this->error('bad_state');
        }
        $this->move($request, S::NoShow, $party, $actor);
        $this->audit->log('listing_request.no_show', $request, null, ['by' => $party], $actor);

        return $request;
    }

    // ---------------------------------------------------------------- feedback

    /** @param array{outcome: string, next_step?: ?string, private_note?: ?string, share_outcome?: bool} $data */
    public function feedback(ListingRequest $request, User $actor, string $party, array $data): ListingRequest
    {
        $this->settle($request);
        if ($request->type !== ListingRequestType::Pitch || $request->starts_at === null || ! $request->status->in([S::Scheduled, S::Completed])) {
            throw $this->error('bad_state');
        }
        if ($request->starts_at->isFuture()) {
            throw $this->error('feedback_early');
        }

        $connected = DB::transaction(function () use ($request, $actor, $party, $data): bool {
            if ($request->status === S::Scheduled) {
                $this->move($request, S::Completed, 'system');
                $request->meeting?->update(['status' => MeetingStatus::Held]);
            }
            ListingRequestFeedback::query()->updateOrCreate(['listing_request_id' => $request->id, 'party' => $party], [
                'user_id' => $actor->id, 'outcome' => $data['outcome'], 'next_step' => $data['next_step'] ?? null,
                'private_note' => $data['private_note'] ?? null, 'share_outcome' => (bool) ($data['share_outcome'] ?? false),
            ]);
            $this->event($request, 'feedback', $party, $actor);

            $both = $request->feedback()->get();
            if ($request->connected_at === null && $both->count() === 2 && $both->every(fn (ListingRequestFeedback $f): bool => $f->outcome === FeedbackOutcome::Interested)) {
                $request->forceFill(['connected_at' => now()])->save();
                $this->event($request, 'connected', 'system');

                return true;
            }

            return false;
        });

        if ($connected) {
            foreach (['investor', 'company'] as $side) {
                $this->notify($request, $side, 'connected');
            }
            $this->notifications->sendToMany($this->coordinators(), new ListingRequestNotification($request, 'connected', 'council'));
            $this->audit->log('listing_request.connected', $request, null, null, $actor);
        }

        return $request;
    }

    // ---------------------------------------------------------------- deck access

    public function revokeShare(DocumentShare $share, User $owner): void
    {
        if (! $share->isActive()) {
            throw $this->error('share_ended');
        }
        DB::transaction(function () use ($share, $owner): void {
            $share->forceFill(['revoked_at' => now()])->save();
            $request = $share->request;
            if ($request !== null) {
                $this->event($request, 'deck_revoked', 'company', $owner);
                if ($request->status === S::Accepted) {
                    $this->move($request, S::Completed, 'system');
                }
                $this->notify($request, 'investor', 'deck_revoked');
            }
        });
        $this->audit->log('document_share.revoked', $share, null, null, $owner);
    }

    public function renewShare(DocumentShare $share, User $owner, ?int $days = null): DocumentShare
    {
        $ends = now()->addDays(max(1, $days ?? $this->settings->int('requests.deck_access_days', 14)));
        $share->forceFill(['expires_at' => $ends, 'revoked_at' => null, 'ending_reminded_at' => null])->save();
        $request = $share->request;
        if ($request !== null) {
            if ($request->status === S::Completed) {
                $request->status = S::Accepted;
            }
            $request->expires_at = $ends;
            $request->save();
            $this->event($request, 'deck_renewed', 'company', $owner, null, ['until' => $ends->toIso8601String()]);
        }
        $this->audit->log('document_share.renewed', $share, null, ['until' => $ends->toIso8601String()], $owner);

        return $share;
    }

    /** One opening of the viewer: the company sees that and when the deck was opened. */
    public function openShare(DocumentShare $share, User $viewer): void
    {
        $first = $share->first_opened_at === null;
        $share->forceFill(['first_opened_at' => $share->first_opened_at ?? now(), 'last_opened_at' => now(), 'open_count' => $share->open_count + 1])->save();
        if ($first && $share->request !== null) {
            $this->event($share->request, 'deck_opened', 'investor', $viewer);
        }
        $this->audit->logThrottled('document_share.opened', $share, $viewer);
    }

    /** @param array<int, int> $pages pages seen since the last beacon */
    public function trackPages(DocumentShare $share, array $pages): void
    {
        $views = (array) $share->page_views;
        foreach ($pages as $page) {
            if ($page >= 1 && $page <= 500) {
                $views[(string) $page] = (int) ($views[(string) $page] ?? 0) + 1;
            }
        }
        $share->forceFill(['page_views' => $views])->save();
    }

    public function currentDeck(Listing $listing): ?ListingDocument
    {
        $order = $listing->type === ListingType::Startup ? [ListingDocumentType::Deck] : [ListingDocumentType::Memo, ListingDocumentType::Deck, ListingDocumentType::Summary];
        $files = $listing->listingDocuments()->where('is_current', true)->with('document')->latest('id')->get()
            ->filter(fn (ListingDocument $d): bool => $d->document !== null && $d->document->isDownloadable());
        foreach ($order as $type) {
            if (($file = $files->first(fn (ListingDocument $d): bool => $d->type === $type)) !== null) {
                return $file;
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- state of the buttons

    /** What each action button of a profile shows for this viewer. @return array<string, mixed> */
    public function actions(Listing $listing, ListingViewer $viewer): array
    {
        $types = $listing->type === ListingType::Startup ? [ListingRequestType::Deck, ListingRequestType::Pitch] : [ListingRequestType::Interest, ListingRequestType::Deck, ListingRequestType::Pitch];
        $own = $viewer->user !== null && $listing->opportunity->isOwnedBy($viewer->user);
        $out = ['enabled' => $this->settings->bool('modules.requests', true), 'is_owner' => $own, 'items' => []];

        foreach ($types as $type) {
            $row = ['type' => $type->value, 'state' => 'available', 'reason' => null, 'request' => null, 'quota' => null, 'available_on' => null];
            if (! $viewer->isMember() || $viewer->role === ListingViewer::STAFF) {
                $row['state'] = $viewer->role === ListingViewer::STAFF || $own ? 'hidden' : 'locked';
                $row['reason'] = $viewer->lockReason('members', $listing);
                $out['items'][] = $row;

                continue;
            }
            $row['quota'] = $this->quota($viewer, $type);
            $open = $this->openRequest($listing, $viewer->user, $type);
            $wait = $open === null ? $this->waitUntil($listing, $viewer->user, $type) : null;
            if ($own) {
                $row['state'] = 'hidden';
            } elseif ($open !== null) {
                $row['state'] = 'open';
                $row['request'] = ['id' => $open->uuid, 'status' => $open->status->value, 'status_label' => $open->status->label()];
            } elseif ($wait !== null) {
                $row['state'] = 'waiting';
                $row['available_on'] = $wait->toDateString();
            } elseif (! $this->dealTakes($listing, $type)) {
                $row['state'] = 'closed';
            } elseif ($row['quota']['limit'] !== null && $row['quota']['remaining'] <= 0) {
                $row['state'] = 'quota';
            }
            $out['items'][] = $row;
        }

        return $out;
    }

    /** «المتبقي n من m هذا الشهر»; partners have no limit. @return array{limit: ?int, used: int, remaining: ?int} */
    public function quota(ListingViewer $viewer, ListingRequestType $type): array
    {
        $limit = match ($type) {
            ListingRequestType::Deck => $this->settings->int('requests.affiliate_deck_quota', 5),
            ListingRequestType::Pitch => $this->settings->int('requests.affiliate_pitch_quota', 2),
            ListingRequestType::Interest => 0,
        };
        if ($viewer->isPartner() || $limit <= 0 || $viewer->user === null) {
            return ['limit' => null, 'used' => 0, 'remaining' => null];
        }
        $used = ListingRequest::query()->where('investor_user_id', $viewer->user->id)->where('type', $type->value)
            ->whereNull('follow_up_of_id')->whereNot('status', S::Rejected->value) // a request the council stopped is not counted
            ->where('created_at', '>=', now(ListingAvailability::TZ)->startOfMonth())->count();

        return ['limit' => $limit, 'used' => $used, 'remaining' => max(0, $limit - $used)];
    }

    /** Text consents still needed for this company (asked once per text version). @return array{confidentiality: bool, identity: bool} */
    public function neededConsents(Listing $listing, User $investor): array
    {
        $version = (string) $this->settings->get('requests.consent_version', '1.0');
        $ids = ListingRequest::query()->where('listing_id', $listing->id)->where('investor_user_id', $investor->id)->pluck('id');
        $given = Consent::query()->where('user_id', $investor->id)->where('version', $version)->where('subject_type', 'listing_request')->whereIn('subject_id', $ids)
            ->whereIn('type', [ConsentType::DeckConfidentiality->value, ConsentType::IdentityShare->value])->get()->map(fn (Consent $c): string => $c->type->value);

        return ['confidentiality' => ! $given->contains(ConsentType::DeckConfidentiality->value), 'identity' => ! $given->contains(ConsentType::IdentityShare->value)];
    }

    // ---------------------------------------------------------------- time passing

    /**
     * Applies what time has changed: replies that did not come, meetings that ended, deck access that ran out. The
     * scheduler calls it for everything; reading a request calls it for that request, so a state is never stale.
     */
    public function settle(?ListingRequest $only = null, ?Builder $scope = null): int
    {
        $base = fn (): Builder => ($scope !== null ? clone $scope : ListingRequest::query())->when($only !== null, fn (Builder $q) => $q->whereKey($only->id));
        $count = 0;

        foreach ($base()->where('status', S::AwaitingStartup->value)->whereNotNull('expires_at')->where('expires_at', '<=', now())->with('listing')->get() as $request) {
            $request->awaiting_party = null;
            $this->move($request, S::Expired, 'system');
            $this->notify($request, 'investor', 'expired');
            $count++;
        }
        foreach ($base()->where('status', S::Scheduled->value)->where('ends_at', '<=', now())->with(['listing', 'meeting'])->get() as $request) {
            $request->fill(['awaiting_party' => null, 'proposed_start' => null, 'feedback_asked_at' => now()]);
            $this->move($request, S::Completed, 'system');
            $request->meeting?->update(['status' => MeetingStatus::Held]);
            $this->notify($request, 'investor', 'feedback_due');
            $this->notify($request, 'company', 'feedback_due');
            $count++;
        }
        foreach ($base()->where('status', S::Accepted->value)->where('type', ListingRequestType::Deck->value)->where('expires_at', '<=', now())->get() as $request) {
            $this->move($request, S::Completed, 'system');
            $count++;
        }

        if ($only !== null && $count > 0) {
            $only->refresh();
        }

        return $count;
    }

    /** Reminders: 2 days before a reply is due, 24 h and 1 h before a meeting, 3 days before deck access ends. */
    public function remind(): int
    {
        $sent = 0;
        $awaiting = ListingRequest::query()->with('listing')->where('status', S::AwaitingStartup->value)->whereNull('expiry_reminded_at')
            ->whereBetween('expires_at', [now(), now()->addDays(2)])->get();
        foreach ($awaiting as $request) {
            $request->forceFill(['expiry_reminded_at' => now()])->save();
            $this->notify($request, $request->awaiting_party === 'investor' ? 'investor' : 'company', 'expiring');
            $sent++;
        }
        foreach (['reminded_24h_at' => ['reminder_24h', 24], 'reminded_1h_at' => ['reminder_1h', 1]] as $column => [$event, $hours]) {
            $due = ListingRequest::query()->with(['listing', 'meeting'])->where('status', S::Scheduled->value)->whereNull($column)->whereBetween('starts_at', [now(), now()->addHours($hours)])->get();
            foreach ($due as $request) {
                $request->forceFill([$column => now()])->save();
                // Confirmed less than a day ahead: the confirmation itself was the 24 h message.
                if ($hours === 24 && $request->responded_at !== null && $request->responded_at->diffInHours($request->starts_at) < 24) {
                    continue;
                }
                $this->notify($request, 'investor', $event);
                $this->notify($request, 'company', $event);
                $sent++;
            }
        }
        $ending = DocumentShare::query()->active()->with('request.listing')->whereNull('ending_reminded_at')->where('expires_at', '<=', now()->addDays(3))->get();
        foreach ($ending as $share) {
            $share->forceFill(['ending_reminded_at' => now()])->save();
            if ($share->request !== null && $share->created_at->diffInDays($share->expires_at) > 3) {
                $this->notify($share->request, 'investor', 'deck_ending');
                $sent++;
            }
        }

        return $sent;
    }

    // ---------------------------------------------------------------- internals

    private function schedule(ListingRequest $request, CarbonImmutable $start, string $party, User $actor): ListingRequest
    {
        if (! $this->availability->isFree($request->listing, $start, $request->id)) {
            throw $this->error('slot_taken');
        }
        $moved = $request->status === S::Scheduled;
        $listing = $request->listing->loadMissing('opportunity.owner');
        $availability = $this->availability->of($listing);
        $video = $request->format !== 'in_person';

        DB::transaction(function () use ($request, $start, $party, $actor, $moved, $listing, $availability, $video): void {
            $end = $start->addMinutes(max(10, $this->settings->int('requests.slot_minutes', 30)));
            $request->fill([
                'starts_at' => $start, 'ends_at' => $end, 'proposed_start' => null, 'awaiting_party' => null, 'expires_at' => null,
                'meeting_url' => $video ? ($request->meeting_url ?? $availability['meeting_url']) : null,
                'location' => $video ? null : ($request->location ?? $availability['address']),
                'identity_revealed_at' => $request->identity_revealed_at ?? now(),
                'reminded_24h_at' => null, 'reminded_1h_at' => null,
            ]);
            $title = $request->follow_up_of_id !== null ? __('listings.follow_up_title', ['name' => $listing->displayName()])
                : __('listings.meeting_title', ['minutes' => $this->settings->int('requests.pitch_minutes', 10), 'name' => $listing->displayName()]);
            // The calendar feed, the .ics file and the admin agenda already work from `meetings`.
            $fields = ['title' => $title, 'starts_at' => $start, 'ends_at' => $end, 'video_url' => $request->meeting_url, 'location' => $request->location, 'status' => MeetingStatus::Scheduled];
            if ($request->meeting !== null) {
                $request->meeting->update($fields);
            } else {
                $meeting = Meeting::query()->create($fields + ['opportunity_id' => $listing->opportunity_id, 'organizer_user_id' => $listing->opportunity->owner_user_id]);
                $meeting->participants()->createMany([
                    ['user_id' => $request->investor_user_id, 'role' => MeetingParticipantRole::Investor],
                    ['user_id' => $listing->opportunity->owner_user_id, 'role' => MeetingParticipantRole::Owner],
                ]);
                $request->meeting_id = $meeting->id;
            }
            if ($moved) {
                $request->save();
                $this->event($request, 'rescheduled', $party, $actor, null, ['start' => $start->toIso8601String()]);
            } else {
                $this->move($request, S::Accepted, $party, $actor);
                $this->move($request, S::Scheduled, 'system', null, null, ['start' => $start->toIso8601String()]);
            }
            $request->unsetRelation('meeting');
            $this->audit->log($moved ? 'listing_request.rescheduled' : 'listing_request.scheduled', $request, null, ['starts_at' => $start->toIso8601String()], $actor);
        });
        foreach (['investor', 'company'] as $side) {
            $this->notify($request, $side, $moved ? 'rescheduled' : 'scheduled');
        }

        return $request;
    }

    /** An accepted interest opens the existing full-file flow: shared interest + access grant (the NDA still applies). */
    private function openInterest(ListingRequest $request): Interest
    {
        $opportunityId = $request->listing->opportunity_id;
        $interest = Interest::query()->where('opportunity_id', $opportunityId)->where('investor_user_id', $request->investor_user_id)->open()->first()
            ?? new Interest(['opportunity_id' => $opportunityId, 'investor_user_id' => $request->investor_user_id]);
        if (! $interest->exists || $interest->status === InterestStatus::AwaitingOwnerApproval) {
            $interest->fill(['status' => InterestStatus::Shared, 'owner_decision' => OwnerDecision::Approved, 'owner_decided_at' => now(), 'note' => $request->note])->save();
        }
        FileAccessGrant::query()->updateOrCreate(
            ['opportunity_id' => $opportunityId, 'investor_user_id' => $request->investor_user_id],
            ['granted_by_owner_at' => now(), 'revoked_at' => null],
        );

        return $interest;
    }

    private function assertCanRequest(Listing $listing, ListingViewer $viewer, ListingRequestType $type): void
    {
        if (! $this->settings->bool('modules.requests', true)) {
            throw $this->error('module_off', 403);
        }
        if (! $viewer->isMember() || $viewer->role === ListingViewer::STAFF) {
            throw $this->error('members_only', 403);
        }
        $visible = $listing->isPublished() && ($viewer->isPartner() || ($listing->audience === Listing::AUDIENCE_ALL && ! $listing->isEarlyAccess()));
        if (! $visible) {
            throw $this->error('not_available', 404);
        }
        if ($listing->opportunity->isOwnedBy($viewer->user)) {
            throw $this->error('own_listing');
        }
        if ($type === ListingRequestType::Interest && $listing->type === ListingType::Startup) {
            throw $this->error('not_available');
        }
        if (! $this->dealTakes($listing, $type)) {
            throw $this->error('deal_closed');
        }
        $wait = $this->waitUntil($listing, $viewer->user, $type);
        if ($wait !== null) {
            throw $this->error('wait', 422, ['date' => $wait->toDateString()]);
        }
    }

    /** A startup takes deck and pitch requests even when it is not raising; an opportunity only while it is open. */
    private function dealTakes(Listing $listing, ListingRequestType $type): bool
    {
        return $listing->type === ListingType::Startup || $listing->effectiveDealStatus()->in([DealStatus::Open, DealStatus::ClosingSoon]);
    }

    private function openRequest(Listing $listing, User $investor, ListingRequestType $type): ?ListingRequest
    {
        $query = ListingRequest::query()->where('listing_id', $listing->id)->where('investor_user_id', $investor->id)->where('type', $type->value);
        $this->settle(null, clone $query);

        return $query->open()->latest('id')->first();
    }

    private function assertNoOpenRequest(Listing $listing, User $investor, ListingRequestType $type): void
    {
        if ($this->openRequest($listing, $investor, $type) !== null) {
            throw $this->error('already_open', 409);
        }
    }

    private function assertQuota(ListingViewer $viewer, ListingRequestType $type): void
    {
        $quota = $this->quota($viewer, $type);
        if ($quota['limit'] !== null && $quota['remaining'] <= 0) {
            throw $this->error('quota', 422, ['limit' => (string) $quota['limit']]);
        }
    }

    /** After a decline the same request can be sent again only when the waiting period is over. */
    private function waitUntil(Listing $listing, User $investor, ListingRequestType $type): ?CarbonImmutable
    {
        $days = $this->settings->int('requests.rerequest_days', 90);
        $declined = $days > 0 ? ListingRequest::query()->where('listing_id', $listing->id)->where('investor_user_id', $investor->id)->where('type', $type->value)
            ->where('status', S::Declined->value)->latest('responded_at')->first() : null;
        $until = $declined?->responded_at !== null ? CarbonImmutable::parse($declined->responded_at)->addDays($days) : null;

        return $until !== null && $until->isFuture() ? $until : null;
    }

    /** @param array<string, mixed> $data */
    private function assertConsents(Listing $listing, User $investor, ListingRequestType $type, array $data): void
    {
        $needed = $this->neededConsents($listing, $investor);
        $errors = [];
        if ($needed['confidentiality'] && $type !== ListingRequestType::Interest && empty($data['consent_confidentiality'])) {
            $errors['consent_confidentiality'] = [__('listings.errors.consents')];
        }
        if ($needed['identity'] && empty($data['consent_identity'])) {
            $errors['consent_identity'] = [__('listings.errors.consents')];
        }
        if ($errors !== []) {
            throw new DomainException(__('listings.errors.consents'), 'consents_required', 422, $errors);
        }
    }

    /** @param array<string, mixed> $data */
    private function recordConsents(ListingRequest $request, User $investor, array $data): void
    {
        $version = (string) $this->settings->get('requests.consent_version', '1.0');
        foreach (['consent_confidentiality' => ConsentType::DeckConfidentiality, 'consent_identity' => ConsentType::IdentityShare] as $field => $consent) {
            if (! empty($data[$field])) {
                $this->consents->record($investor, $consent, $version, $request);
                $this->event($request, 'consent', 'investor', $investor, null, ['type' => $consent->value, 'version' => $version]);
            }
        }
    }

    /** Anonymous card the company decides on; the investor chooses what it contains (settings → privacy). @return array<string, mixed> */
    public function investorSummary(User $investor, ListingViewer $viewer): array
    {
        $profile = $investor->investorProfile;
        $privacy = (array) ($profile?->request_privacy ?? []);
        $show = fn (string $key): bool => (bool) ($privacy[$key] ?? true);
        $amount = $profile?->annual_amount;

        return [
            'tier' => $viewer->tier(),
            'kind' => $profile?->investor_kind?->value,
            'focus' => $show('sectors') ? array_values((array) ($profile?->focus_areas ?? [])) : [],
            'sectors' => $show('sectors') ? ($profile?->sectors->pluck('key')->all() ?? []) : [],
            'ticket' => $show('ticket') ? ($amount !== null ? TicketBand::of((float) $amount) : (isset($profile?->investmentRange?->meta['min']) ? ['min' => (int) $profile->investmentRange->meta['min'], 'max' => $profile->investmentRange->meta['max'] ?? null] : null)) : null,
            'regions' => $show('regions') ? ($profile?->regions->pluck('key')->all() ?? []) : [],
        ];
    }

    /** @param array<int, mixed> $slots @return array<int, string> */
    private function validSlots(Listing $listing, array $slots, bool $published): array
    {
        $starts = collect($slots)->map(fn ($s): CarbonImmutable => CarbonImmutable::parse((string) $s)->setTimezone(ListingAvailability::TZ))
            ->unique(fn (CarbonImmutable $c): int => $c->getTimestamp())->sortBy(fn (CarbonImmutable $c): int => $c->getTimestamp())->values();
        if ($starts->isEmpty() || $starts->count() > 3 || ($published && ! $starts->every(fn (CarbonImmutable $c): bool => $this->availability->isPublishedSlot($listing, $c)))) {
            throw new DomainException(__('listings.errors.slots'), 'invalid_slots', 422, ['slots' => [__('listings.errors.slots')]]);
        }

        return $starts->map(fn (CarbonImmutable $c): string => $c->toIso8601String())->all();
    }

    private function needsReview(ListingViewer $viewer): bool
    {
        return match ((string) $this->settings->get('requests.pitch_review', 'all')) {
            'none' => false,
            'affiliate' => ! $viewer->isPartner(),
            default => true,
        };
    }

    private function assertWindow(ListingRequest $request): void
    {
        $hours = $this->settings->int('requests.reschedule_hours', 24);
        if ($request->starts_at !== null && now()->addHours($hours)->gt($request->starts_at)) {
            throw $this->error('too_late', 422, ['hours' => (string) $hours]);
        }
    }

    private function assertStatus(ListingRequest $request, S $status): void
    {
        if ($request->status !== $status) {
            throw $this->error('bad_state');
        }
    }

    private function replyDeadline(): CarbonInterface
    {
        return WorkingDays::add(now(), max(1, $this->settings->int('requests.reply_working_days', 5)));
    }

    /** @param array<string, mixed>|null $data */
    private function move(ListingRequest $request, S $to, string $role, ?User $actor = null, ?string $note = null, ?array $data = null): void
    {
        if (! $request->status->canTransitionTo($to)) {
            throw $this->error('bad_state');
        }
        $request->status = $to;
        if ($to === S::AwaitingStartup) {
            $request->fill(['expires_at' => $this->replyDeadline(), 'awaiting_party' => 'company']);
        }
        if ($to->in([S::Accepted, S::Declined, S::Rejected])) {
            $request->responded_at = now();
        }
        $request->save();
        $this->event($request, $to->value, $role, $actor, $note, $data);
    }

    /** @param array<string, mixed>|null $data */
    private function event(ListingRequest $request, string $event, string $role, ?User $actor = null, ?string $note = null, ?array $data = null): void
    {
        $request->events()->create(['event' => $event, 'actor_role' => $role, 'actor_user_id' => $actor?->id, 'note' => $note, 'data' => $data, 'created_at' => now()]);
        $request->unsetRelation('events');
    }

    private function notify(ListingRequest $request, string $side, string $event): void
    {
        $user = $side === 'investor' ? $request->investor : $request->listing->opportunity->owner;
        $this->notifications->send($user, new ListingRequestNotification($request, $event, $side));
    }

    /** @return Collection<int, User> */
    private function coordinators(): Collection
    {
        return User::query()->staff()->active()->permission('nominations.manage')->get();
    }

    /** @param array<string, string> $params */
    private function error(string $key, int $status = 422, array $params = []): DomainException
    {
        return new DomainException(__('listings.errors.'.$key, $params), $key, $status);
    }
}
