<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ListingDocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DIR — access rules of a file on a listing (who may open it, download allowed, how many days). */
class ListingDocument extends Model
{
    protected $fillable = ['listing_id', 'document_id', 'type', 'access', 'allow_download', 'access_days', 'is_current'];

    protected function casts(): array
    {
        return ['type' => ListingDocumentType::class, 'allow_download' => 'boolean', 'access_days' => 'integer', 'is_current' => 'boolean'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
