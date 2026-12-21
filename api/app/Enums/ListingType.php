<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** DIR — what a directory listing is: a startup profile or an impact opportunity. */
enum ListingType: string
{
    use HasLabel;

    case Startup = 'startup';
    case Opportunity = 'opportunity';

    /** Portal workspace of the owner: /app/startup/* or /app/owner/*. */
    public function workspace(): string
    {
        return $this === self::Startup ? 'startup' : 'owner';
    }
}
