<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** INV — a match the investor put aside, with the reason. */
class ListingDismissal extends Model
{
    public const UPDATED_AT = null;

    public const REASONS = ['sector', 'stage', 'ticket', 'region', 'other'];

    protected $fillable = ['user_id', 'listing_id', 'reason', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
