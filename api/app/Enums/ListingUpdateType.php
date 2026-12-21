<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** DIR — تحديث، تغطية صحفية، بيان، جائزة، فعالية. */
enum ListingUpdateType: string
{
    use HasLabel;

    case Update = 'update';
    case Press = 'press';
    case Release = 'release';
    case Award = 'award';
    case Event = 'event';
}
