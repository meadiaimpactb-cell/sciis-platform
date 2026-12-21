<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** Investment-profile chips: عقاري، تقني، تعليمي، تراثي، مهني، وقفي. */
enum FocusArea: string
{
    use HasLabel;

    case RealEstate = 'real_estate';
    case Tech = 'tech';
    case Education = 'education';
    case Heritage = 'heritage';
    case Professional = 'professional';
    case Waqf = 'waqf';

    /** Sector keys (taxonomy `sectors`) the council's matching uses for this focus area. @return array<int, string> */
    public function sectorKeys(): array
    {
        return match ($this) {
            self::RealEstate => ['housing'],
            self::Tech => ['digital_inclusion', 'health', 'financial_inclusion', 'environment'],
            self::Education => ['education'],
            self::Heritage => ['culture_heritage'],
            self::Professional => ['employment', 'nonprofit_capacity'],
            self::Waqf => [],
        };
    }

    /** Focus area of a startup, from its sector key (taxonomy `sectors`); everything else in the startup directory is tech. */
    public static function fromSector(?string $sectorKey): self
    {
        return match ($sectorKey) {
            'education' => self::Education,
            'housing' => self::RealEstate,
            'culture_heritage' => self::Heritage,
            'nonprofit_capacity', 'employment' => self::Professional,
            default => self::Tech,
        };
    }
}
