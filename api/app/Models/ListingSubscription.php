<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DIR — «أبلغني عند إضافة فرصة» for a directory section. */
class ListingSubscription extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'type', 'category', 'created_at'];

    protected $attributes = ['category' => ''];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
