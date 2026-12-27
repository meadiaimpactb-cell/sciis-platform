<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Services\MediaPublishers;
use App\Support\SearchText;
use Illuminate\Database\Eloquent\Builder;

/** Media centre (news and events): the author, what visitors see of each item (`meta.display`), and its searchable text. */
trait IsMediaPost
{
    /** Every part the council can show or hide, with its state on an item where nobody chose. */
    public const DISPLAY = [
        'cover' => true, 'date' => true, 'time' => true, 'updated' => false, 'author' => true, 'author_box' => true,
        'category' => true, 'summary' => true, 'gallery' => true, 'location' => true, 'registration' => true,
    ];

    public static function bootIsMediaPost(): void
    {
        static::saving(function (self $post): void {
            $post->setAttribute('search_text', $post->searchText());
        });
    }

    public function initializeIsMediaPost(): void
    {
        $this->makeHidden('search_text');
    }

    /** Every word a visitor can read in the item, in both languages; a part the council hid is not searchable. */
    public function searchText(): string
    {
        $parts = [$this->title_ar, $this->title_en];
        foreach (['summary' => ['summary_ar', 'summary_en'], 'category' => ['category_ar', 'category_en'], 'author' => ['author_name'], 'location' => ['location', 'location_en']] as $part => $columns) {
            foreach ($this->shows($part) ? $columns : [] as $column) {
                $parts[] = $this->getAttribute($column);
            }
        }

        return SearchText::of(...$parts, ...[$this->body_ar, $this->body_en]);
    }

    /**
     * The items that hold every word (SearchText::words) of a search. A company is also found by its other name: «Amad»
     * finds what mentions «أمد الحِرف».
     *
     * @param  list<string>  $words
     */
    public function scopeMentions(Builder $query, array $words): Builder
    {
        foreach ($words as $word) {
            $same = [$word, ...app(MediaPublishers::class)->namesWith($word)];
            $query->where(function (Builder $any) use ($same): void {
                foreach ($same as $text) {
                    $any->orWhere('search_text', 'like', "%{$text}%");
                }
            });
        }

        return $query;
    }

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
