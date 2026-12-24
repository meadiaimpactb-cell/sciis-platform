<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * «مشاريعنا» — one project of the group's companies as the public site shows it: logo, name, a short line, its field and
 * the address of its own website. `is_visible` hides it from visitors, `is_featured` puts it in the home page section,
 * `is_soon` says its website is not announced yet (the address, if any, is never sent to visitors), `sort` is the
 * order the council chose.
 */
class PortfolioProject extends Model
{
    /** How many featured projects the home page section shows. */
    public const HOME_LIMIT = 6;

    protected $table = 'portfolio_projects';

    protected $fillable = [
        'slug', 'name_ar', 'name_en', 'summary_ar', 'summary_en', 'description_ar', 'description_en', 'sector_ar', 'sector_en',
        'url', 'logo', 'cover', 'brand_color', 'is_visible', 'is_featured', 'is_soon', 'sort', 'created_by', 'updated_by',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['is_visible' => true, 'is_featured' => false, 'is_soon' => false, 'sort' => 0];

    protected function casts(): array
    {
        return [
            'logo' => 'array',
            'cover' => 'array',
            'is_visible' => 'boolean',
            'is_featured' => 'boolean',
            'is_soon' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true);
    }

    /** The council's order; a project added later goes to the end. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort')->orderBy('id');
    }

    public function localized(string $column, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $en = $this->getAttribute("{$column}_en");

        return ($locale === 'en' && is_string($en) && $en !== '') ? $en : $this->getAttribute("{$column}_ar");
    }

    /** The address a visitor may open: none while the website is marked as not announced yet. */
    public function publicUrl(): ?string
    {
        $url = $this->getAttribute('url');

        return $this->is_soon || ! is_string($url) || $url === '' ? null : $url;
    }

    /** The address as a visitor reads it: host and path without the protocol, `www.` or a trailing slash. */
    public function host(): ?string
    {
        $url = $this->publicUrl();
        if ($url === null) {
            return null;
        }
        $host = preg_replace('/^www\./i', '', (string) parse_url($url, PHP_URL_HOST));
        $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');

        return $host === '' ? null : $host.$path;
    }
}
