<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\ListingType;
use App\Enums\MembershipStatus;
use App\Enums\MembershipTier;
use App\Models\InvestorProfile;
use App\Models\Listing;
use App\Models\ListingAlert;
use App\Models\ListingBookmark;
use App\Models\ListingDismissal;
use App\Models\ListingSubscription;
use App\Models\User;
use App\Notifications\ListingNotification;
use App\Services\NotificationService;
use Illuminate\Support\Collection;

/** NTF — who hears about a listing: matching members, section subscribers and followers; once per event each. */
class ListingAlerts
{
    public function __construct(private readonly ListingMatcher $matcher, private readonly NotificationService $notifications) {}

    /** @param array<string, mixed> $before the document that was public until now */
    public function published(Listing $listing, bool $first, array $before): void
    {
        if ($first) {
            $this->announce($listing);

            return;
        }
        $after = (array) $listing->content;
        $rounds = fn (array $doc): int => count((array) ($doc['funding']['rounds'] ?? []));
        if ($rounds($after) > $rounds($before) || (! empty($after['ask']['is_raising']) && empty($before['ask']['is_raising']))) {
            $this->changed($listing, 'new_round', 'round:'.now()->toDateString());
        }
        $readings = fn (array $doc): array => array_map(fn (array $i): array => [$i['current'] ?? null, $i['last_reading_on'] ?? null], (array) ($doc['impact']['indicators'] ?? []));
        if ($readings($after) !== $readings($before)) {
            $this->changed($listing, 'impact_reading', 'impact:'.now()->toDateString());
        }
    }

    /** «قريبًا» is open now: those who saved it first, then the members it suits and the section's subscribers. */
    public function opened(Listing $listing): int
    {
        return $this->changed($listing, 'opened', 'opened') + $this->announce($listing, 'opened');
    }

    /** New listing → matching members and section subscribers. Affiliates hear of it only once they may see it. */
    public function announce(Listing $listing, string $key = 'listed'): int
    {
        if (! $listing->isPublished()) {
            return 0;
        }
        $partnersOnly = $listing->audience === Listing::AUDIENCE_PARTNERS || $listing->isEarlyAccess();
        $sent = 0;

        $profiles = InvestorProfile::query()->with(['user', 'sectors', 'stages', 'regions', 'investmentTypes', 'investmentRange'])
            ->whereHas('user.membership', fn ($q) => $q->where('status', MembershipStatus::Approved->value)
                ->when($partnersOnly, fn ($w) => $w->where('tier', MembershipTier::Partner->value)))->get();
        $dismissed = ListingDismissal::query()->where('listing_id', $listing->id)->pluck('user_id');

        foreach ($profiles as $profile) {
            if ($profile->user === null || ! $profile->user->isActive() || $dismissed->contains($profile->user_id)) {
                continue;
            }
            $match = $this->matcher->assess($profile, $listing);
            if ($match['is_match']) {
                $sent += $this->tell($profile->user, $listing, 'match', $key, implode('، ', array_column($match['reasons'], 'label')));
            }
        }

        $subscribers = ListingSubscription::query()->with('user')->where('type', $listing->type->value)
            ->whereIn('category', ['', (string) $listing->category?->value])->get();
        foreach ($subscribers as $subscription) {
            $user = $subscription->user;
            if ($user === null || ! $user->isActive() || ($partnersOnly && ! ListingViewer::forUser($user)->isPartner())) {
                continue;
            }
            $note = $listing->type === ListingType::Opportunity ? (string) $listing->category?->label() : $listing->type->label();
            $sent += $this->tell($user, $listing, 'new_listing', $key, $note);
        }

        return $sent;
    }

    /** Change of a followed or saved listing: new_round | new_document | impact_reading | update | opened. */
    public function changed(Listing $listing, string $change, string $key): int
    {
        if (! $listing->isPublished()) {
            return 0;
        }
        /** @var Collection<int, User> $users */
        $users = ListingBookmark::query()->with('user')->where('listing_id', $listing->id)->get()->pluck('user')->filter()->unique('id');
        $sent = 0;
        foreach ($users as $user) {
            if ($user->isActive()) {
                $sent += $this->tell($user, $listing, 'changed', $key, __('notifications.listing.changes.'.$change, [], $user->locale === 'en' ? 'en' : 'ar'));
            }
        }

        return $sent;
    }

    private function tell(User $user, Listing $listing, string $event, string $key, string $note): int
    {
        // insertOrIgnore on the unique key = never twice, even when two runs overlap.
        $new = ListingAlert::query()->insertOrIgnore(['user_id' => $user->id, 'listing_id' => $listing->id, 'event' => $key, 'created_at' => now()]);
        if ($new === 0) {
            return 0;
        }
        $this->notifications->send($user, new ListingNotification($listing, $event, $note));

        return 1;
    }
}
