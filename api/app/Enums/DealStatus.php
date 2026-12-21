<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** DIR — status chip: مفتوحة، تُغلق قريبًا، مكتملة الاكتتاب، مغلقة. `closing_soon` is computed, never stored. */
enum DealStatus: string
{
    use HasLabel;

    case Open = 'open';
    case ClosingSoon = 'closing_soon';
    case Funded = 'funded';
    case Closed = 'closed';
}
