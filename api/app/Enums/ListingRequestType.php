<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;
use App\Support\Duration;

/** REQ — طلب العرض التعريفي، عرض الـ10 دقائق، إبداء الاهتمام. */
enum ListingRequestType: string
{
    use HasLabel;

    case Deck = 'deck';
    case Pitch = 'pitch';
    case Interest = 'interest';

    /** The pitch is named by its length, which the council sets (`requests.pitch_minutes`). */
    public function label(): string
    {
        return __('enums.listing_request_type.'.$this->value, self::pitchParams());
    }

    /** @return array{minutes: int, duration: string} the pitch length for texts: the number, and the phrase in the current language */
    public static function pitchParams(): array
    {
        $minutes = max(1, (int) setting('requests.pitch_minutes', 10));

        return ['minutes' => $minutes, 'duration' => Duration::minutes($minutes)];
    }

    /** An opportunity owner shares an information memo and takes meetings; a startup shares its deck and pitches. */
    public function labelFor(ListingType $listing): string
    {
        return $listing === ListingType::Opportunity && $this !== self::Interest ? __('enums.listing_request_type_opportunity.'.$this->value) : $this->label();
    }
}
