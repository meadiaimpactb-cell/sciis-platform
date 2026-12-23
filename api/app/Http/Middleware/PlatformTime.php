<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TransformsRequest;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Platform rule: every date and time is kept as Riyadh wall time (config `app.timezone`).
 *
 * A browser or an app may send a moment with another offset: `new Date(v).toISOString()` turns 12:00 in Riyadh into
 * "2027-01-04T09:00:00.000Z". Eloquent keeps the digits and drops the offset, so that meeting was stored at 09:00,
 * three hours early. Every incoming value that is a full date-time with an offset is rewritten here to the same
 * moment in the platform's timezone, before validation. A value without an offset already means Riyadh time and
 * passes untouched, and so does anything that is not a real date (validation answers that).
 */
class PlatformTime extends TransformsRequest
{
    private const MOMENT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d{1,9})?)?(?:Z|[+-]\d{2}:?\d{2})$/';

    /** @var list<string> */
    protected array $except = ['password', 'password_confirmation', 'current_password'];

    protected function transform($key, $value)
    {
        if (! is_string($value) || in_array($key, $this->except, true) || preg_match(self::MOMENT, $value) !== 1) {
            return $value;
        }

        return self::toPlatform($value) ?? $value;
    }

    /** The same moment with the platform's offset, or null when the text is not a real date-time. */
    public static function toPlatform(string $value): ?string
    {
        $parts = date_parse($value);
        if ($parts['error_count'] > 0 || $parts['warning_count'] > 0 || ! checkdate((int) $parts['month'], (int) $parts['day'], (int) $parts['year'])) {
            return null;
        }

        try {
            return Carbon::parse($value)->setTimezone((string) config('app.timezone'))->format('Y-m-d\TH:i:sP');
        } catch (Throwable) {
            return null;
        }
    }
}
