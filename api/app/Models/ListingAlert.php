<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** DIR — a notification already sent to a user about a listing event (never sent twice). */
class ListingAlert extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'listing_id', 'event', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
