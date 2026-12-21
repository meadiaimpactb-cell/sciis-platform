<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Listings\ListingRequestService;
use Illuminate\Console\Command;

/** REQ — expiry, automatic completion and every time-based reminder of the directory requests. */
class ListingRequestsCommand extends Command
{
    protected $signature = 'sciis:listing-requests';

    protected $description = 'Settles expired directory requests and sends the reminders that are due';

    public function handle(ListingRequestService $requests): int
    {
        $this->info(sprintf('Settled: %d, reminders: %d', $requests->settle(), $requests->remind()));

        return self::SUCCESS;
    }
}
