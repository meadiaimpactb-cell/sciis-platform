<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A number of minutes as people say it. Arabic changes the noun with the number («10 دقائق» but «15 دقيقة»), so a text
 * that carries a period held in the settings takes the whole phrase, never the bare number.
 */
final class Duration
{
    public static function minutes(int $n, ?string $locale = null): string
    {
        $n = max(1, $n);
        if (($locale ?? app()->getLocale()) !== 'ar') {
            return $n === 1 ? '1 minute' : $n.' minutes';
        }

        return match (true) {
            $n === 1 => 'دقيقة واحدة',
            $n === 2 => 'دقيقتين',
            $n <= 10 => $n.' دقائق',
            default => $n.' دقيقة',
        };
    }
}
