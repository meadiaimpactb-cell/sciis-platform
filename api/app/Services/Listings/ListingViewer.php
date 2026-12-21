<?php

declare(strict_types=1);

namespace App\Services\Listings;

use App\Enums\ListingRequestStatus;
use App\Enums\MembershipStatus;
use App\Enums\MembershipTier;
use App\Models\Listing;
use App\Models\ListingRequest;
use App\Models\User;
use App\Support\ListingFields;
use App\Support\TwoFactorState;
use Illuminate\Http\Request;

/**
 * DIR — who is looking: visitor, registered (no approved membership), affiliate, partner or staff. The owner of a
 * listing previews it through `as()`. Every restricted value goes through {@see self::lockReason()}.
 */
final class ListingViewer
{
    public const VISITOR = 'visitor';

    public const REGISTERED = 'registered';

    public const AFFILIATE = 'affiliate';

    public const PARTNER = 'partner';

    public const STAFF = 'staff';

    /** @var array<int, bool> listing id → the company accepted one of the viewer's requests */
    private array $accepted = [];

    private function __construct(public readonly ?User $user, public readonly string $role, public readonly bool $pending = false) {}

    /** Optional authentication: the directory endpoints are public, so a session that has not passed 2FA is a visitor. */
    public static function fromRequest(Request $request): self
    {
        $user = $request->user('sanctum') ?? $request->user();
        if (! $user instanceof User || ! $user->isActive()) {
            return new self(null, self::VISITOR);
        }
        $request->setUserResolver(fn () => $user);

        return TwoFactorState::passed($request) ? self::forUser($user) : new self(null, self::VISITOR);
    }

    public static function forUser(User $user): self
    {
        if ($user->isStaff()) {
            return new self($user, self::STAFF);
        }
        if ($user->isInvestor() && $user->isFullyVerified()) {
            $membership = $user->effectiveMembership();
            if ($membership !== null && $user->isApprovedMember()) {
                return new self($user, $membership->effectiveTier() === MembershipTier::Partner ? self::PARTNER : self::AFFILIATE);
            }

            return new self($user, self::REGISTERED, $membership?->status === MembershipStatus::UnderReview);
        }

        return new self($user, self::REGISTERED);
    }

    /** Owner preview «كزائر» / «كعضو». */
    public static function as(string $role): self
    {
        return new self(null, in_array($role, [self::AFFILIATE, self::PARTNER], true) ? $role : self::VISITOR);
    }

    public function isMember(): bool
    {
        return in_array($this->role, [self::AFFILIATE, self::PARTNER, self::STAFF], true);
    }

    public function isPartner(): bool
    {
        return in_array($this->role, [self::PARTNER, self::STAFF], true);
    }

    public function tier(): string
    {
        return $this->role;
    }

    /** The company accepted one of this investor's requests: the identities are known to both sides. */
    public function hasAcceptedRequest(Listing $listing): bool
    {
        if ($this->user === null) {
            return false;
        }
        if ($this->role === self::STAFF) {
            return true;
        }

        return $this->accepted[$listing->id] ??= ListingRequest::query()
            ->where('listing_id', $listing->id)
            ->where('investor_user_id', $this->user->id)
            ->whereNotNull('identity_revealed_at')
            ->whereNotIn('status', [ListingRequestStatus::Cancelled->value])
            ->exists();
    }

    /**
     * Why a level is closed to this viewer, or null when it is open.
     * members = join, pending = wait for the membership decision, request = ask the company.
     */
    public function lockReason(string $level, Listing $listing): ?string
    {
        if ($level === ListingFields::PUBLIC) {
            return null;
        }
        if (! $this->isMember()) {
            return $this->pending ? 'pending' : 'members';
        }
        if ($level === ListingFields::MEMBERS || $this->role === self::STAFF) {
            return null;
        }

        return $this->hasAcceptedRequest($listing) ? null : 'request';
    }

    /** @return array{locked: true, reason: string} */
    public static function locked(string $reason): array
    {
        return ['locked' => true, 'reason' => $reason];
    }
}
