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

    /** Where an item stands: seen by visitors, waiting for its publishing date, or not published. */
    public const STATES = ['published', 'scheduled', 'draft'];

    public static function bootIsMediaPost(): void
    {
        static::saving(function (self $post): void {
            $post->setAttribute('search_text', $post->searchText());
            // the place given by hand (MediaOrder) belongs to the section: another company or pinning starts without one
            if ($post->exists && (int) $post->sort > 0 && ! $post->isDirty('sort')
                && ($post->isDirty('is_pinned') || ($post->isDirty(['author_name', 'meta']) && $post->publisherKey() !== (new static)->setRawAttributes($post->getRawOriginal())->publisherKey()))) {
                $post->setAttribute('sort', 0);
            }
        });
    }

    /** The company whose news it is, as visitors see it: a hidden author is not given away. */
    public function publisherKey(): string
    {
        return app(MediaPublishers::class)->keyOf($this->shows('author') ? $this->author_name : null);
    }

    /** One of STATES; anything else leaves the list whole. */
    public function scopeInState(Builder $query, ?string $state): Builder
    {
        return match ($state) {
            'published' => $query->where('is_published', true)->where(fn (Builder $w) => $w->whereNull('published_at')->orWhere('published_at', '<=', now())),
            'scheduled' => $query->where('is_published', true)->where('published_at', '>', now()),
            'draft' => $query->where('is_published', false),
            default => $query,
        };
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
