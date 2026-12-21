<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum RoundType: string
{
    use HasLabel;

    case PreSeed = 'pre_seed';
    case Seed = 'seed';
    case PreSeriesA = 'pre_series_a';
    case SeriesA = 'series_a';
    case SeriesB = 'series_b';
    case Growth = 'growth';
    case Bridge = 'bridge';
    case Other = 'other';
}
