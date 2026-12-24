<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\IsCmsContent;
use App\Models\Concerns\IsMediaPost;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** CMS-02 — public content managed by staff. */
class NewsPost extends Model
{
    use HasFactory, IsCmsContent, IsMediaPost;

    protected $table = 'news_posts';

    protected $fillable = [
        'slug', 'title_ar', 'title_en', 'body_ar', 'body_en', 'version', 'is_published', 'published_at', 'sort',
        'author_name', 'author_title', 'author_bio', 'author_avatar_url', 'author_linkedin_url',
        'meta', 'created_by', 'updated_by', 'listing_id', 'summary_ar', 'summary_en', 'category_ar', 'category_en', 'is_pinned',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'sort' => 'integer',
            'meta' => 'array',
            'is_pinned' => 'boolean',
        ];
    }
}
