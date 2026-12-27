<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Event;
use App\Models\NewsPost;
use App\Models\PortfolioProject;
use App\Support\SearchText;
use Illuminate\Support\Str;

/**
 * Media centre: the companies whose news the visitor browses, in the order the council chose (admin → content → news →
 * «ترتيب الجهات»). An article belongs to the company named as its author; everything else is the council's own news,
 * which has a place in the order like any company.
 */
final class MediaPublishers
{
    public const SETTING = 'media.publishers';

    /** The entry of the council's own news: it can be moved, never removed. */
    public const COUNCIL = 'council';

    public const MAX = 30;

    public function __construct(private readonly SettingsService $settings) {}

    /** @return list<array{key: string, name: ?string, name_en: ?string}> */
    public function all(): array
    {
        $items = [];
        foreach ($this->settings->array(self::SETTING) as $item) {
            $key = is_array($item) ? (string) ($item['key'] ?? '') : '';
            if ($key === '' || isset($items[$key]) || ($key !== self::COUNCIL && blank($item['name'] ?? null))) {
                continue;
            }
            $items[$key] = $key === self::COUNCIL
                ? ['key' => $key, 'name' => null, 'name_en' => null]
                : ['key' => $key, 'name' => (string) $item['name'], 'name_en' => filled($item['name_en'] ?? null) ? (string) $item['name_en'] : null];
        }
        $items[self::COUNCIL] ??= ['key' => self::COUNCIL, 'name' => null, 'name_en' => null];

        return array_values($items);
    }

    /**
     * @param  list<array{key?: ?string, name?: ?string, name_en?: ?string}>  $items
     * @return list<array{key: string, name: ?string, name_en: ?string}>
     */
    public function keyed(array $items): array
    {
        $taken = array_filter(array_column($items, 'key'));
        $keyed = [];
        foreach ($items as $item) {
            $key = (string) ($item['key'] ?? '');
            if ($key === '') {
                $base = Str::slug((string) ($item['name_en'] ?? '')) ?: 'company';
                for ($key = $base, $n = 2; in_array($key, $taken, true); $n++) {
                    $key = "{$base}-{$n}";
                }
                $taken[] = $key;
            }
            $council = $key === self::COUNCIL;
            $keyed[] = ['key' => $key, 'name' => $council ? null : trim((string) $item['name']), 'name_en' => $council || blank($item['name_en'] ?? null) ? null : trim((string) $item['name_en'])];
        }

        return $keyed;
    }

    /** The company an article belongs to, from the name of its author. */
    public function keyOf(?string $author): string
    {
        return $this->find($author)['key'] ?? self::COUNCIL;
    }

    /** The author as the reader's language names it: a company has its name in English too. */
    public function nameOf(string $author): string
    {
        return app()->getLocale() === 'en' ? ($this->find($author)['name_en'] ?? $author) : $author;
    }

    /** The author names of one company; for the council, the ones that belong to nobody else. @return list<string> */
    public function authorsOf(string $key): array
    {
        return array_values(array_filter($this->authors(), fn (string $name): bool => $this->keyOf($name) === $key));
    }

    /** The companies a searched word may mean, each by the name its articles carry. @return list<string> */
    public function namesWith(string $word): array
    {
        $names = [];
        foreach ($this->all() as $item) {
            if ($item['name'] !== null && str_contains(SearchText::of($item['name'], $item['name_en']), $word)) {
                $names[] = SearchText::plain($item['name']);
            }
        }

        return $names;
    }

    /** Every author name in use. @return list<string> */
    public function authors(): array
    {
        $names = [];
        foreach ([NewsPost::class, Event::class] as $model) {
            $names = [...$names, ...$model::query()->whereNotNull('author_name')->where('author_name', '!=', '')->distinct()->pluck('author_name')->all()];
        }

        return array_values(array_unique($names));
    }

    /** The logo of each company that is also one of «مشاريعنا», by its key. @return array<string, array<string, mixed>> */
    public function logos(): array
    {
        $logos = [];
        foreach (PortfolioProject::query()->visible()->ordered()->get() as $project) {
            $key = $this->find($project->name_ar)['key'] ?? null;
            if ($key !== null && is_string($project->logo['url'] ?? null)) {
                $logos[$key] ??= ['url' => $project->logo['url'], 'width' => $project->logo['width'] ?? null, 'height' => $project->logo['height'] ?? null];
            }
        }

        return $logos;
    }

    /** @return array{key: string, name: ?string, name_en: ?string}|null */
    private function find(?string $author): ?array
    {
        $name = SearchText::plain((string) $author);
        if ($name === '') {
            return null;
        }
        foreach ($this->all() as $item) {
            if ($item['name'] !== null && SearchText::plain($item['name']) === $name) {
                return $item;
            }
        }

        return null;
    }
}
