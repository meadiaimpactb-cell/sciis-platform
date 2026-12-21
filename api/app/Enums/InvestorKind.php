<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** نوع الحساب: فرد، مكتب عائلي، شركة. */
enum InvestorKind: string
{
    use HasLabel;

    case Individual = 'individual';
    case FamilyOffice = 'family_office';
    case Company = 'company';
}
