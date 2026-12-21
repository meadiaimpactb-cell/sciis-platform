<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** CALL — one published version of the call guide (see CallGuideService); the newest row is in use. */
class CallGuide extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['content', 'published_by'];

    protected function casts(): array
    {
        return ['content' => 'array', 'created_at' => 'datetime'];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
