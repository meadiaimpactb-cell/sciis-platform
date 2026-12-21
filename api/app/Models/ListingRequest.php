<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ListingRequestStatus;
use App\Enums\ListingRequestType;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * REQ — a deck / pitch / interest request between one investor and one listing.
 *
 * @property ListingRequestType $type
 * @property ListingRequestStatus $status
 * @property-read Listing $listing
 * @property-read User $investor
 */
class ListingRequest extends Model
{
    use HasUuid;

    protected $fillable = [
        'type', 'listing_id', 'investor_user_id', 'status', 'investor_tier', 'is_priority', 'investor_summary', 'note', 'ticket_amount',
        'format', 'slots', 'topics', 'proposed_start', 'awaiting_party', 'starts_at', 'ends_at', 'meeting_url', 'location', 'meeting_id',
        'interest_id', 'follow_up_of_id', 'decline_reason_id', 'decline_note', 'expires_at', 'responded_at', 'identity_revealed_at',
        'connected_at', 'expiry_reminded_at', 'reminded_24h_at', 'reminded_1h_at', 'feedback_asked_at',
    ];

    protected $attributes = ['status' => 'submitted', 'is_priority' => false];

    protected function casts(): array
    {
        return [
            'type' => ListingRequestType::class,
            'status' => ListingRequestStatus::class,
            'is_priority' => 'boolean',
            'investor_summary' => 'array',
            'ticket_amount' => 'float',
            'slots' => 'array',
            'topics' => 'array',
            'proposed_start' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
            'identity_revealed_at' => 'datetime',
            'connected_at' => 'datetime',
            'expiry_reminded_at' => 'datetime',
            'reminded_24h_at' => 'datetime',
            'reminded_1h_at' => 'datetime',
            'feedback_asked_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withTrashed();
    }

    public function investor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'investor_user_id');
    }

    public function declineReason(): BelongsTo
    {
        return $this->belongsTo(TaxonomyTerm::class, 'decline_reason_id');
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function interest(): BelongsTo
    {
        return $this->belongsTo(Interest::class);
    }

    public function followUpOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'follow_up_of_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ListingRequestEvent::class)->orderBy('id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(ListingRequestFeedback::class);
    }

    public function share(): HasOne
    {
        return $this->hasOne(DocumentShare::class)->latestOfMany();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn (ListingRequestStatus $s): string => $s->value, ListingRequestStatus::open()));
    }

    public function scopeVisibleToCompany(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn (ListingRequestStatus $s): string => $s->value, ListingRequestStatus::visibleToCompany()));
    }

    public function identityRevealed(): bool
    {
        return $this->identity_revealed_at !== null;
    }
}
