<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** DIR — one anonymous profile view per viewer per day (company insights). */
class ListingView extends Model
{
    public $timestamps = false;

    protected $fillable = ['listing_id', 'viewed_on', 'viewer_key', 'tier', 'interests'];

    protected function casts(): array
    {
        return ['viewed_on' => 'date', 'interests' => 'array'];
    }
}
