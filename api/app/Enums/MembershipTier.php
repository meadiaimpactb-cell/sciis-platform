<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** العضو المشارك / العضو المنتسب. */
enum MembershipTier: string
{
    use HasLabel;

    case Partner = 'partner';
    case Affiliate = 'affiliate';
}
