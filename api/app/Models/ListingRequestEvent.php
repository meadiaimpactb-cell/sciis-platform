<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** REQ — one row of a request's timeline (states, consents, proposals, openings). */
class ListingRequestEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['listing_request_id', 'event', 'actor_role', 'actor_user_id', 'note', 'data', 'created_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(ListingRequest::class, 'listing_request_id');
    }
}
