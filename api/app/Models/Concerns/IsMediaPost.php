<?php

declare(strict_types=1);

namespace App\Models\Concerns;

/** Media centre (news and events): the author, and what visitors see of each item (`meta.display`). */
trait IsMediaPost
{
    /** Every part the council can show or hide, with its state on an item where nobody chose. */
    public const DISPLAY = [
        'cover' => true, 'date' => true, 'time' => true, 'updated' => false, 'author' => true, 'author_box' => true,
        'category' => true, 'summary' => true, 'gallery' => true, 'location' => true, 'registration' => true,
    ];

    /** @return array<string, bool> */
    public function display(): array
    {
        $meta = $this->getAttribute('meta');
        $chosen = is_array($meta) && is_array($meta['display'] ?? null) ? $meta['display'] : [];

        return array_map('boolval', array_intersect_key($chosen, self::DISPLAY)) + self::DISPLAY;
    }

    public function shows(string $part): bool
    {
        return $this->display()[$part] ?? true;
    }

    /** A bilingual column in the reader's language, falling back to Arabic. */
    public function localized(string $column): ?string
    {
        $en = $this->getAttribute($column.'_en');

        return app()->getLocale() === 'en' && is_string($en) && $en !== '' ? $en : $this->getAttribute($column.'_ar');
    }

    /** Author block for E-E-A-T (null when no author is set). @return array{name: string, title: ?string, bio: ?string, avatar_url: ?string, linkedin_url: ?string}|null */
    public function author(): ?array
    {
        if (! is_string($this->author_name) || trim($this->author_name) === '') {
            return null;
        }

        return [
            'name' => $this->author_name,
            'title' => $this->author_title,
            'bio' => $this->author_bio,
            'avatar_url' => $this->author_avatar_url,
            'linkedin_url' => $this->author_linkedin_url,
        ];
    }
}
