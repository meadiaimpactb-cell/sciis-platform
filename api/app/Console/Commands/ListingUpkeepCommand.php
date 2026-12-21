<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Listing;
use App\Notifications\ListingNotification;
use App\Services\Listings\ListingAlerts;
use App\Services\NotificationService;
use Illuminate\Console\Command;

/** DIR — daily: announces opportunities whose early-access period ended and reminds companies of old numbers. */
class ListingUpkeepCommand extends Command
{
    protected $signature = 'sciis:listing-upkeep';

    protected $description = 'Announces opportunities that opened to all members and reminds companies to refresh their data';

    public function handle(ListingAlerts $alerts, NotificationService $notifications): int
    {
        $told = 0;
        // Alerts are written once per member and event, so running this twice sends nothing twice.
        Listing::query()->published()->whereBetween('early_access_until', [now()->subDays(3), now()])->with(['sector', 'region', 'opportunity'])
            ->each(function (Listing $l) use ($alerts, &$told): void {
                $told += $alerts->announce($l);
            });

        $reminded = 0;
        $days = (int) setting('directory.stale_after_days', 120);
        if ($days > 0) {
            Listing::query()->published()->where('data_updated_at', '<', now()->subDays($days))
                ->where(fn ($q) => $q->whereNull('stale_reminded_at')->orWhere('stale_reminded_at', '<', now()->subDays(30)))->with('opportunity.owner')
                ->each(function (Listing $l) use ($notifications, &$reminded): void {
                    if ($l->opportunity->owner !== null) {
                        $notifications->send($l->opportunity->owner, new ListingNotification($l, 'stale'));
                        $l->forceFill(['stale_reminded_at' => now()])->saveQuietly();
                        $reminded++;
                    }
                });
        }
        $this->info("Announced: {$told}, reminded: {$reminded}");

        return self::SUCCESS;
    }
}
