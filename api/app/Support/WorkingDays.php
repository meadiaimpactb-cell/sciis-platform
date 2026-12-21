<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonInterface;

/** Saudi working week: Sunday–Thursday. */
final class WorkingDays
{
    public static function add(CarbonInterface $from, int $days): CarbonInterface
    {
        $date = $from->copy();
        while ($days > 0) {
            $date = $date->addDay();
            if (! in_array($date->timezone('Asia/Riyadh')->dayOfWeek, [CarbonInterface::FRIDAY, CarbonInterface::SATURDAY], true)) {
                $days--;
            }
        }

        return $date;
    }
}
