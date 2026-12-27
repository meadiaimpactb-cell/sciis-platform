<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Listings\ListingEditor;
use Illuminate\Console\Command;

/** DIR — opens the opportunities announced as «قريبًا» on their opening day. */
class ListingOpeningsCommand extends Command
{
    protected $signature = 'sciis:listing-openings';

    protected $description = 'Opens coming-soon opportunities whose opening day has come';

    public function handle(ListingEditor $editor): int
    {
        $this->info('Opened: '.$editor->openDue());

        return self::SUCCESS;
    }
}
