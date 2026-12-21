<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** REQ — time-limited access of one investor to one file, opened when the company accepts. */
class DocumentShare extends Model
{
    use HasUuid;

    protected $fillable = [
        'listing_id', 'listing_request_id', 'document_id', 'user_id', 'allow_download', 'expires_at', 'revoked_at',
        'first_opened_at', 'last_opened_at', 'open_count', 'page_views', 'ending_reminded_at',
    ];

    protected $attributes = ['open_count' => 0, 'allow_download' => false];

    protected function casts(): array
    {
        return [
            'allow_download' => 'boolean',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'first_opened_at' => 'datetime',
            'last_opened_at' => 'datetime',
            'ending_reminded_at' => 'datetime',
            'open_count' => 'integer',
            'page_views' => 'array',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class)->withTrashed();
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(ListingRequest::class, 'listing_request_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
