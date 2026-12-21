<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** DIR — who lists an opportunity: جمعية، وقف، شركة. */
enum EntityType: string
{
    use HasLabel;

    case Association = 'association';
    case Waqf = 'waqf';
    case Company = 'company';
}
