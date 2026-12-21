<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ListingUpdateType;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DIR — a dated item of the «الأخبار والإعلام» tab: pending → published | rejected. */
class ListingUpdate extends Model
{
    use HasUuid;

    protected $fillable = [
        'listing_id', 'type', 'title_ar', 'title_en', 'body_ar', 'body_en', 'outlet', 'url', 'published_on',
        'status', 'for_media_centre', 'news_post_id', 'review_note', 'created_by', 'reviewed_by',
    ];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['type' => ListingUpdateType::class, 'published_on' => 'date', 'for_media_centre' => 'boolean'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function newsPost(): BelongsTo
    {
        return $this->belongsTo(NewsPost::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function title(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en' && filled($this->title_en) ? (string) $this->title_en : (string) $this->title_ar;
    }

    public function body(?string $locale = null): ?string
    {
        return ($locale ?? app()->getLocale()) === 'en' && filled($this->body_en) ? $this->body_en : $this->body_ar;
    }

    /** @return array<string, mixed> */
    public function toItem(): array
    {
        return [
            'id' => $this->uuid,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'title' => $this->title(),
            'summary' => $this->body(),
            'outlet' => $this->outlet,
            'url' => $this->url,
            'external' => $this->url !== null,
            'published_on' => $this->published_on?->toDateString(),
        ];
    }
}
