<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** DIR — the four sub-categories of impact opportunities. */
enum ListingCategory: string
{
    use HasLabel;

    case RealEstate = 'real_estate';
    case Waqf = 'waqf';
    case HeritageTourism = 'heritage_tourism';
    case Professional = 'professional';

    /** URL segment: /opportunities/real-estate … */
    public function slug(): string
    {
        return str_replace('_', '-', $this->value);
    }

    public static function fromSlug(string $slug): ?self
    {
        return self::tryFrom(str_replace('-', '_', $slug));
    }

    /** Investor focus area (FocusArea) this category answers to. */
    public function focus(): FocusArea
    {
        return match ($this) {
            self::RealEstate => FocusArea::RealEstate,
            self::Waqf => FocusArea::Waqf,
            self::HeritageTourism => FocusArea::Heritage,
            self::Professional => FocusArea::Professional,
        };
    }
}
