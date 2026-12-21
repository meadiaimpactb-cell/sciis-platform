<?php

declare(strict_types=1);

namespace App\Support;

/** DIR — a visitor sees the band a minimum ticket falls in, never the amount itself. */
final class TicketBand
{
    /** Upper bounds (SAR); the last band is open-ended. */
    public const BOUNDS = [50_000, 100_000, 250_000, 500_000, 1_000_000, 5_000_000, 10_000_000];

    /** @return array{min: int, max: ?int}|null */
    public static function of(?float $amount): ?array
    {
        if ($amount === null) {
            return null;
        }
        $min = 0;
        foreach (self::BOUNDS as $bound) {
            if ($amount <= $bound) {
                return ['min' => $min, 'max' => $bound];
            }
            $min = $bound;
        }

        return ['min' => $min, 'max' => null];
    }

    /** A filter value rounded down to a band limit, so filtering cannot reveal more than the band. */
    public static function snap(float $amount): int
    {
        $snapped = 0;
        foreach (self::BOUNDS as $bound) {
            if ($bound <= $amount) {
                $snapped = $bound;
            }
        }

        return $snapped;
    }
}
