<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** DIR — publication state of a profile (the application keeps its own workflow in OpportunityStatus). */
enum ListingStatus: string
{
    use HasLabel;

    case Draft = 'draft';
    case InReview = 'in_review';
    case ChangesRequested = 'changes_requested';
    case Published = 'published';
    case Unlisted = 'unlisted';
}
