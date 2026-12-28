<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Event;
use App\Models\NewsPost;
use App\Services\MediaOrder;
use App\Services\MediaPublishers;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Page;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Media centre: articles and dated items in one list, pinned first, then the newest by publishing date. */
final class MediaFeed
{
    public const MODELS = ['news' => NewsPost::class, 'events' => Event::class];

    /** @param  callable(Builder): Builder  $only */
    public static function paginate(callable $only, int $perPage): LengthAwarePaginator
    {
        $part = fn (string $model, string $kind) => $only($model::query())
            ->toBase()->select('id', 'is_pinned')->selectRaw("'{$kind}' as kind")->selectRaw('COALESCE(published_at, created_at) as at');

        $page = DB::query()->fromSub($part(NewsPost::class, 'news')->unionAll($part(Event::class, 'events')), 'media')
            ->orderByDesc('is_pinned')->orderByDesc('at')->orderBy('kind')->orderByDesc('id')->paginate($perPage);

        return $page->setCollection(self::load($page->getCollection()));
    }

    /**
     * What the visitor browses: a search in every word of the articles, one company, one topic, and the order — `grouped`
     * goes company by company in the council's order (MediaOrder), otherwise the newest first (while searching, titles that hold the
     * words come first). Each choice also carries how many articles it would leave, counted with the others applied.
     * The rows are light (no text), so ordering and counting them here is cheaper than one query per number.
     *
     * @param  callable(Builder): Builder  $only
     * @param  array{q?: string, publisher?: string, topic?: string, sort?: string}  $ask
     * @return array{page: LengthAwarePaginator, sort: string, publishers: list<array<string, mixed>>, topics: list<array<string, mixed>>}
     */
    public static function browse(callable $only, MediaPublishers $publishers, array $ask, int $perPage): array
    {
        $order = array_flip(array_column($publishers->all(), 'key'));
        $words = SearchText::words($ask['q'] ?? '');
        $topics = $companies = [];
        $rows = collect(self::MODELS)->flatMap(function (string $model, string $kind) use ($only, $publishers, $words, &$topics, &$companies): Collection {
            $found = $words === [] ? null : $only($model::query())->mentions($words)->pluck('id')->flip();

            return $only($model::query())->toBase()
                ->select('id', 'is_pinned', 'sort', 'title_ar', 'title_en', 'author_name', 'category_ar', 'category_en', 'meta->display as display')
                ->selectRaw('COALESCE(published_at, created_at) as at')->get()
                ->map(function (object $r) use ($kind, $publishers, $words, $found, &$topics, &$companies): object {
                    // a part the council hid from visitors is not something they can choose by
                    $shows = (array) json_decode((string) $r->display, true);
                    $author = ($shows['author'] ?? true) ? (string) $r->author_name : '';

                    return (object) [
                        'kind' => $kind, 'id' => (int) $r->id, 'pinned' => (bool) $r->is_pinned, 'sort' => (int) $r->sort, 'at' => (string) $r->at,
                        'publisher' => $companies[$author] ??= $publishers->keyOf($author),
                        'topic' => ($shows['category'] ?? true) ? self::topic($topics, $r->category_ar, $r->category_en) : null,
                        'found' => $found === null || $found->has($r->id),
                        'titled' => $words !== [] && SearchText::hasAll($r->title_ar.' '.$r->title_en, $words),
                    ];
                });
        })->values();

        // an address with a company or a topic that is no longer there shows everything instead of an empty page
        $publisher = $rows->contains('publisher', $ask['publisher'] ?? null) ? $ask['publisher'] : null;
        $topic = isset($topics[$ask['topic'] ?? '']) ? $ask['topic'] : null;
        $found = $rows->where('found', true);
        $of = fn (Collection $list, string $by, ?string $value): Collection => $value === null ? $list : $list->where($by, $value);
        $grouped = ($ask['sort'] ?? '') === 'grouped' && $words === [];

        $list = $of($of($found, 'publisher', $publisher), 'topic', $topic)
            ->sort(fn (object $a, object $b): int => $grouped ? MediaOrder::compare($a, $b, $order)
                : [$b->titled, $words === [] && $b->pinned, $b->at, $a->kind, $b->id] <=> [$a->titled, $words === [] && $a->pinned, $a->at, $b->kind, $a->id])
            ->values();
        $last = max(1, (int) ceil($list->count() / $perPage));
        $current = min(Paginator::resolveCurrentPage(), $last);
        $page = new Page(self::load($list->forPage($current, $perPage)), $list->count(), $perPage, $current);

        $logos = $publishers->logos();
        $byPublisher = $of($found, 'topic', $topic)->countBy('publisher');
        $byTopic = $of($found, 'publisher', $publisher)->countBy('topic');
        $en = app()->getLocale() === 'en';

        return [
            'page' => $page,
            'sort' => $grouped ? 'grouped' : 'newest',
            'publishers' => collect($publishers->all())->filter(fn (array $p): bool => $rows->contains('publisher', $p['key']))
                ->map(fn (array $p): array => [
                    'key' => $p['key'], 'name' => $en ? ($p['name_en'] ?? $p['name']) : $p['name'], 'count' => $byPublisher->get($p['key'], 0), 'logo' => $logos[$p['key']] ?? null,
                ])->values()->all(),
            'topics' => collect($topics)->map(fn (array $t, string $key): array => ['key' => $key, 'name' => $en ? ($t['en'] ?? $t['ar']) : $t['ar'], 'count' => $byTopic->get($key, 0)])
                ->sortBy('name')->values()->all(),
        ];
    }

    /** The topic of a row: one entry for the same Arabic name however it was typed. @param array<string, array{plain: string, ar: string, en: ?string}> $topics */
    private static function topic(array &$topics, ?string $ar, ?string $en): ?string
    {
        $plain = SearchText::plain((string) $ar);
        if ($plain === '') {
            return null;
        }
        foreach ($topics as $key => $topic) {
            if ($topic['plain'] === $plain) {
                $topics[$key]['en'] ??= filled($en) ? $en : null;

                return $key;
            }
        }
        $key = Str::slug((string) $en) ?: str_replace(' ', '-', $plain);
        $key = isset($topics[$key]) ? str_replace(' ', '-', $plain) : $key;
        $topics[$key] = ['plain' => $plain, 'ar' => (string) $ar, 'en' => filled($en) ? $en : null];

        return $key;
    }

    /** The articles themselves, in the order of the rows. @param Collection<int, object> $rows @return Collection<int, NewsPost|Event> */
    public static function load(Collection $rows): Collection
    {
        $models = [];
        foreach (self::MODELS as $kind => $model) {
            $models[$kind] = $model::query()->findMany($rows->where('kind', $kind)->pluck('id'))->keyBy('id');
        }

        return $rows->map(fn (object $r): NewsPost|Event|null => $models[$r->kind]->get($r->id))->filter()->values();
    }
}
