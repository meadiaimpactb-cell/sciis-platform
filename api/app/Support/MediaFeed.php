<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Event;
use App\Models\NewsPost;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Media centre: articles and dated items in one list, pinned first, then the newest by publishing date. */
final class MediaFeed
{
    /** @param  callable(Builder): Builder  $only */
    public static function paginate(callable $only, int $perPage): LengthAwarePaginator
    {
        $part = fn (string $model, string $kind) => $only($model::query())
            ->toBase()->select('id', 'is_pinned')->selectRaw("'{$kind}' as kind")->selectRaw('COALESCE(published_at, created_at) as at');

        $page = DB::query()->fromSub($part(NewsPost::class, 'news')->unionAll($part(Event::class, 'events')), 'media')
            ->orderByDesc('is_pinned')->orderByDesc('at')->orderBy('kind')->orderByDesc('id')->paginate($perPage);

        $rows = $page->getCollection();
        $models = [
            'news' => NewsPost::query()->findMany($rows->where('kind', 'news')->pluck('id'))->keyBy('id'),
            'events' => Event::query()->findMany($rows->where('kind', 'events')->pluck('id'))->keyBy('id'),
        ];

        return $page->setCollection($rows->map(fn (object $r): NewsPost|Event|null => $models[$r->kind]->get($r->id))->filter()->values());
    }
}
