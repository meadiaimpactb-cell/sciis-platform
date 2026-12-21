<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FeedbackOutcome;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** REQ — feedback of one side after the meeting. The private note never leaves its author. */
class ListingRequestFeedback extends Model
{
    protected $table = 'listing_request_feedback';

    protected $fillable = ['listing_request_id', 'party', 'user_id', 'outcome', 'next_step', 'private_note', 'share_outcome'];

    protected function casts(): array
    {
        return ['outcome' => FeedbackOutcome::class, 'share_outcome' => 'boolean'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(ListingRequest::class, 'listing_request_id');
    }
}
