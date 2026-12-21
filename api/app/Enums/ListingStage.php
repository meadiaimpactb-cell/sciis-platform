<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** DIR — بذرة، نمو، توسع. */
enum ListingStage: string
{
    use HasLabel;

    case Seed = 'seed';
    case Growth = 'growth';
    case Expansion = 'expansion';

    /** Application stages (taxonomy `project_stages`) behind this stage. @return array<int, string> */
    public function projectStages(): array
    {
        return match ($this) {
            self::Seed => ['idea', 'prototype', 'pre_seed', 'seed'],
            self::Growth => ['early_stage'],
            self::Expansion => ['later_stage'],
        };
    }

    /** Directory stage of an application stage. */
    public static function fromProjectStage(?ProjectStage $stage): ?self
    {
        return match ($stage) {
            null => null,
            ProjectStage::Idea, ProjectStage::Prototype, ProjectStage::PreSeed, ProjectStage::Seed => self::Seed,
            ProjectStage::EarlyStage => self::Growth,
            ProjectStage::LaterStage => self::Expansion,
        };
    }
}
