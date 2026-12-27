<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/**
 * DIR — where an opportunity stands, as every visitor reads it on its chip. Only an open one takes requests.
 * `closing_soon` is computed from the closing date, never stored.
 */
enum DealStatus: string
{
    use HasLabel;

    case ComingSoon = 'coming_soon';
    case Open = 'open';
    case ClosingSoon = 'closing_soon';
    case Negotiating = 'negotiating';
    case Paused = 'paused';
    case Funded = 'funded';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    /** What the council can choose. @return array<int, string> */
    public static function choices(): array
    {
        return array_values(array_diff(array_column(self::cases(), 'value'), [self::ClosingSoon->value]));
    }
}
