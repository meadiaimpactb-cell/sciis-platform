<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** REQ — طلب العرض التعريفي، عرض الـ10 دقائق، إبداء الاهتمام. */
enum ListingRequestType: string
{
    use HasLabel;

    case Deck = 'deck';
    case Pitch = 'pitch';
    case Interest = 'interest';

    /** An opportunity owner shares an information memo and takes meetings; a startup shares its deck and pitches. */
    public function labelFor(ListingType $listing): string
    {
        return $listing === ListingType::Opportunity && $this !== self::Interest ? __('enums.listing_request_type_opportunity.'.$this->value) : $this->label();
    }
}
