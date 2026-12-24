<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PortfolioProject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * «مشاريعنا» — a project as visitors get it (texts in their language; no address while its website is not announced),
 * and, with `forEditing()`, as the admin's editor gets it: both languages, the stored address and the switches.
 *
 * @mixin PortfolioProject
 */
class PortfolioProjectResource extends JsonResource
{
    private bool $editing = false;

    public function forEditing(): static
    {
        $this->editing = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var PortfolioProject $p */
        $p = $this->resource;

        $data = [
            'id' => $p->id,
            'slug' => $p->slug,
            'name' => $p->localized('name'),
            'summary' => $p->localized('summary'),
            'description' => $p->localized('description'),
            'sector' => $p->localized('sector'),
            'url' => $p->publicUrl(),
            'host' => $p->host(),
            'logo' => self::image($p->logo),
            'cover' => self::image($p->cover),
            'brand_color' => $p->brand_color,
            'is_featured' => $p->is_featured,
            'is_soon' => $p->is_soon,
        ];

        if ($this->editing) {
            $data = [...$data,
                'url' => $p->url,
                'name_ar' => $p->name_ar, 'name_en' => $p->name_en,
                'summary_ar' => $p->summary_ar, 'summary_en' => $p->summary_en,
                'description_ar' => $p->description_ar, 'description_en' => $p->description_en,
                'sector_ar' => $p->sector_ar, 'sector_en' => $p->sector_en,
                'is_visible' => $p->is_visible,
                'sort' => $p->sort,
                'updated_at' => $p->updated_at?->toIso8601String(),
            ];
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>|null  $image
     * @return array{url: string, width: int|null, height: int|null}|null
     */
    private static function image(?array $image): ?array
    {
        $url = $image['url'] ?? null;
        if (! is_string($url) || $url === '') {
            return null;
        }

        return [
            'url' => $url,
            'width' => isset($image['width']) ? (int) $image['width'] : null,
            'height' => isset($image['height']) ? (int) $image['height'] : null,
        ];
    }
}
