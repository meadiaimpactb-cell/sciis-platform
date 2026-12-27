<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\IsCmsContent;
use App\Support\PlatformNames;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** CMS-02 — public content managed by staff. */
class Page extends Model
{
    use HasFactory, IsCmsContent;

    protected $table = 'pages';

    protected $fillable = [
        'slug', 'title_ar', 'title_en', 'body_ar', 'body_en', 'version', 'is_published', 'published_at', 'sort',
        'meta', 'created_by', 'updated_by',
    ];

    protected static function booted(): void
    {
        // the names of statuses and types are among the platform's texts
        $renamed = static function (self $page): void {
            if ($page->slug === PlatformNames::PAGE) {
                PlatformNames::forget();
            }
        };
        static::saved($renamed);
        static::deleted($renamed);
    }

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'sort' => 'integer',
            'meta' => 'array',
        ];
    }
}
