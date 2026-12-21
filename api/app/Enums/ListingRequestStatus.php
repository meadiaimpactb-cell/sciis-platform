<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/**
 * REQ — one state machine for the three request types. `rescheduled` is an event of a scheduled request, not a state
 * it stays in: the request is `scheduled` again at the new time.
 */
enum ListingRequestStatus: string
{
    use HasLabel;

    case Submitted = 'submitted';
    case InReview = 'in_review';
    case AwaitingStartup = 'awaiting_startup';
    case Accepted = 'accepted';
    case Scheduled = 'scheduled';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Declined = 'declined';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    /** @return array<string, array<int, self>> */
    public static function transitions(): array
    {
        return [
            self::Submitted->value => [self::InReview, self::AwaitingStartup, self::Cancelled],
            self::InReview->value => [self::AwaitingStartup, self::Rejected, self::Cancelled],
            self::AwaitingStartup->value => [self::Accepted, self::Declined, self::Expired, self::Cancelled],
            self::Accepted->value => [self::Scheduled, self::Completed, self::Cancelled],
            self::Scheduled->value => [self::Completed, self::Scheduled, self::Cancelled, self::NoShow],
            self::Completed->value => [self::NoShow],
            self::Rejected->value => [],
            self::Declined->value => [],
            self::Expired->value => [],
            self::Cancelled->value => [],
            self::NoShow->value => [],
        ];
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, self::transitions()[$this->value] ?? [], true);
    }

    /** States that count as "one open request per type per company". @return array<int, self> */
    public static function open(): array
    {
        return [self::Submitted, self::InReview, self::AwaitingStartup, self::Accepted, self::Scheduled];
    }

    /** The company sees the request from here on (a pitch is with the council coordinator before that). */
    public static function visibleToCompany(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s): bool => ! in_array($s, [self::Submitted, self::InReview, self::Rejected], true)));
    }

    public function isOpen(): bool
    {
        return $this->in(self::open());
    }

    /** teal | amber | red | grey — the four state colours of the design. */
    public function tone(): string
    {
        return match ($this) {
            self::Accepted, self::Scheduled, self::Completed => 'success',
            self::Submitted, self::InReview, self::AwaitingStartup => 'warning',
            self::Declined, self::Expired, self::Rejected, self::NoShow => 'danger',
            self::Cancelled => 'neutral',
        };
    }
}
