<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum ListingDocumentType: string
{
    use HasLabel;

    case Deck = 'deck';
    case Summary = 'summary';
    case Financials = 'financials';
    case Plan = 'plan';
    case Impact = 'impact';
    case Memo = 'memo';
    case Other = 'other';

    public function documentKind(): DocumentKind
    {
        return match ($this) {
            self::Deck => DocumentKind::PitchDeck,
            self::Financials => DocumentKind::FinancialStatements,
            self::Plan => DocumentKind::BusinessPlan,
            self::Impact => DocumentKind::ImpactEvidence,
            default => DocumentKind::Other,
        };
    }
}
