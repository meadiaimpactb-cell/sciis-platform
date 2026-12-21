<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Opportunity;
use Illuminate\Support\Facades\DB;

/**
 * ENT-03 — reference numbers `A-YYYY-NNNN`, sequential per year, allocated under a DB lock
 * so concurrent submissions never collide.
 */
class ReferenceNumberGenerator
{
    public function next(?int $year = null): string
    {
        $year ??= (int) now()->format('Y');
        $prefix = sprintf('A-%d-', $year);

        return DB::transaction(function () use ($prefix): string {
            $query = Opportunity::withTrashed()
                ->where('reference_no', 'like', $prefix.'%')
                ->orderByDesc('reference_no');

            if (DB::getDriverName() === 'pgsql') {
                $query->lockForUpdate();
            }

            $last = $query->value('reference_no');
            $seq = $last ? ((int) substr((string) $last, strlen($prefix))) + 1 : 1;

            return sprintf('%s%04d', $prefix, $seq);
        });
    }

    /** Reference numbers for contact messages: C-YYYY-NNNNNN. */
    public function nextContact(): string
    {
        return $this->nextIn('contact_messages', 'C');
    }

    /** Reference numbers of calls requested on the site: T-YYYY-NNNNNN. */
    public function nextCallRequest(): string
    {
        return $this->nextIn('call_leads', 'T');
    }

    private function nextIn(string $table, string $letter): string
    {
        $prefix = sprintf('%s-%s-', $letter, now()->format('Y'));

        return DB::transaction(function () use ($table, $prefix): string {
            $query = DB::table($table)->where('reference_no', 'like', $prefix.'%')->orderByDesc('reference_no');
            if (DB::getDriverName() === 'pgsql') {
                $query->lockForUpdate();
            }
            $last = $query->value('reference_no');
            $seq = $last ? ((int) substr((string) $last, strlen($prefix))) + 1 : 1;

            return sprintf('%s%06d', $prefix, $seq);
        });
    }
}
