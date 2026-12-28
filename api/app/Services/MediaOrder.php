<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Event;
use App\Models\NewsPost;
use App\Support\MediaFeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Media centre: the order of the articles themselves. The list is made of sections: the pinned articles, then one for
 * each company (MediaPublishers). Inside a section the newest comes first until the council moves an article by hand;
 * then every article of the section keeps its place (`sort` 1, 2, 3…). A new article has no place yet (`sort` 0) and
 * comes before those that have one. An article that changes section loses its place (IsMediaPost).
 */
final class MediaOrder
{
    /** The section above the companies. */
    public const PINNED = 'pinned';

    public function __construct(private readonly MediaPublishers $publishers) {}

    /** Which of two articles a visitor meets first. @param array<string, int> $companies the place of each company */
    public static function compare(object $a, object $b, array $companies): int
    {
        return [$b->pinned, $a->pinned ? 0 : $companies[$a->publisher], $a->sort, $b->at, $a->kind, $b->id]
            <=> [$a->pinned, $b->pinned ? 0 : $companies[$b->publisher], $b->sort, $a->at, $b->kind, $a->id];
    }

    /**
     * What the desk lists, in the visitor's order: each article with its section and its place there, counted among the
     * articles of the chosen state (a search or a company narrows the list, not the numbers).
     *
     * @param  callable(Builder): Builder  $only  the whole filter, the state included
     * @return array{page: LengthAwarePaginator, places: array<string, array{section: string, place: int}>, sections: list<array{key: string, name: ?string, total: int, manual: bool}>}
     */
    public function desk(callable $only, ?string $state, int $perPage): array
    {
        $rows = $this->rows($state);
        $found = array_map(fn (string $model) => $only($model::query())->pluck('id')->flip(), MediaFeed::MODELS);
        $list = $rows->filter(fn (object $r): bool => $found[$r->kind]->has($r->id))->values();
        $current = min(Paginator::resolveCurrentPage(), max(1, (int) ceil($list->count() / $perPage)));
        $shown = $list->forPage($current, $perPage);
        $names = array_column($this->publishers->all(), null, 'key');
        $en = app()->getLocale() === 'en';

        return [
            'page' => new LengthAwarePaginator(MediaFeed::load($shown), $list->count(), $perPage, $current),
            'places' => $shown->mapWithKeys(fn (object $r): array => [$r->ref => ['section' => $r->section, 'place' => $r->place]])->all(),
            'sections' => $rows->groupBy('section')->map(fn (Collection $of, string $key): array => [
                'key' => $key,
                'name' => ($en ? ($names[$key]['name_en'] ?? null) : null) ?? $names[$key]['name'] ?? null,
                'total' => $of->count(),
                'manual' => $of->count() > 1 && $of->contains(fn (object $r): bool => $r->sort > 0),
            ])->values()->all(),
        ];
    }

    /**
     * Moves one article inside its section: right after or right before another one, or to a place counted as the desk
     * counts it (among the articles of the chosen state).
     *
     * @return array{section: string, from: int, place: int, total: int}
     */
    public function move(string $ref, ?string $after, ?string $before, ?int $place, ?string $state): array
    {
        return Cache::lock('media-order', 15)->block(10, function () use ($ref, $after, $before, $place, $state): array {
            $me = $this->rows()->firstWhere('ref', $ref) ?? throw new NotFoundHttpException;
            $section = $this->rows()->where('section', $me->section)->values();
            $others = $section->where('ref', '!=', $ref)->values();

            if ($place !== null) {
                $counted = $this->rows($state)->where('section', $me->section)->where('ref', '!=', $ref)->values();
                $before = $counted->get(max(1, $place) - 1)?->ref;
                $after = $before === null ? $counted->last()?->ref : null;
            }
            $beside = $after ?? $before;
            if ($beside !== null) {
                $at = $others->search(fn (object $r): bool => $r->ref === $beside);
                if ($at === false) {
                    throw ValidationException::withMessages(['item' => __('messages.content.order_section')]);
                }
                $order = $others->all();
                array_splice($order, $after !== null ? $at + 1 : $at, 0, [$me]);
                // dropped where it was: the section goes on following the dates
                if (array_column($order, 'ref') !== $section->pluck('ref')->all()) {
                    $this->write($order);
                }
            }
            $now = $this->rows($state)->where('section', $me->section);

            return ['section' => $me->section, 'from' => $me->place, 'place' => (int) ($now->firstWhere('ref', $ref)->place ?? 0), 'total' => $now->count()];
        });
    }

    /** The newest first again, in one section. Returns how many articles had a place of their own. */
    public function reset(string $section): int
    {
        return Cache::lock('media-order', 15)->block(10, function () use ($section): int {
            $placed = $this->rows()->where('section', $section)->where('sort', '>', 0);
            foreach (MediaFeed::MODELS as $kind => $model) {
                $model::query()->toBase()->whereIn('id', $placed->where('kind', $kind)->pluck('id'))->update(['sort' => 0]);
            }

            return $placed->count();
        });
    }

    /** Every article of a state (all without one) as a light row, in the visitor's order. @return Collection<int, object> */
    private function rows(?string $state = null): Collection
    {
        $companies = array_flip(array_column($this->publishers->all(), 'key'));
        $known = $places = [];

        return collect(MediaFeed::MODELS)->flatMap(fn (string $model, string $kind): Collection => $model::query()->inState($state)->toBase()
            ->select('id', 'is_pinned', 'sort', 'author_name', 'meta->display as display')->selectRaw('COALESCE(published_at, created_at) as at')->get()
            ->map(function (object $r) use ($kind, &$known): object {
                // an article whose author is hidden stands among the council's own news, as visitors see it
                $author = (((array) json_decode((string) $r->display, true))['author'] ?? true) ? (string) $r->author_name : '';

                return (object) [
                    'ref' => "{$kind}/{$r->id}", 'kind' => $kind, 'id' => (int) $r->id, 'pinned' => (bool) $r->is_pinned,
                    'sort' => (int) $r->sort, 'at' => (string) $r->at, 'publisher' => $known[$author] ??= $this->publishers->keyOf($author),
                ];
            }))
            ->sort(fn (object $a, object $b): int => self::compare($a, $b, $companies))->values()
            ->each(function (object $r) use (&$places): void {
                $r->section = $r->pinned ? self::PINNED : $r->publisher;
                $r->place = $places[$r->section] = ($places[$r->section] ?? 0) + 1;
            });
    }

    /** Places 1, 2, 3… in this order. The date of the last edit stays: an article that moved was not edited. @param list<object> $order */
    private function write(array $order): void
    {
        DB::transaction(function () use ($order): void {
            foreach ($order as $i => $row) {
                if ($row->sort !== $i + 1) {
                    MediaFeed::MODELS[$row->kind]::query()->toBase()->where('id', $row->id)->update(['sort' => $i + 1]);
                }
            }
        });
    }

    public static function find(string $ref): NewsPost|Event|null
    {
        [$kind, $id] = explode('/', $ref);

        return MediaFeed::MODELS[$kind]::query()->find((int) $id);
    }
}
