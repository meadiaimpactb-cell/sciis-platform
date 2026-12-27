<?php

declare(strict_types=1);

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/**
 * News and events became one page (/news): in the stored menus «المركز الإعلامي» opens it directly, without the list
 * «الأخبار / الفعاليات» under it, and no link leads to the former /events list. Links the council added under it, and
 * the names it wrote, stay. Without stored menus nothing is written: the built-in ones are already like this.
 */
return new class extends Migration
{
    private const PAGE = '/news';

    private const FORMER = '/events';

    public function up(): void
    {
        $page = Page::query()->where('slug', 'navigation')->first();
        $meta = is_array($page?->meta) ? $page->meta : [];
        if ($page === null || ! is_array($meta['nav'] ?? null)) {
            return;
        }
        $nav = $meta['nav'];

        if (is_array($nav['header'] ?? null)) {
            $nav['header'] = $this->once(array_map(function (mixed $link): mixed {
                if (! is_array($link)) {
                    return $link;
                }
                if (is_array($link['children'] ?? null)) {
                    $media = in_array($link['to'] ?? null, [self::PAGE, self::FORMER], true);
                    $children = $media
                        ? array_values(array_filter($link['children'], fn (mixed $c): bool => ! in_array($this->to($c), [self::PAGE, self::FORMER], true)))
                        : $this->once(array_map($this->moved(...), $link['children']));
                    unset($link['children']);
                    if ($children !== []) {
                        $link['children'] = $children;
                    }
                }

                return $this->moved($link);
            }, $nav['header']));
        }
        foreach (is_array($nav['footer'] ?? null) ? $nav['footer'] : [] as $i => $group) {
            if (is_array($group['links'] ?? null)) {
                $nav['footer'][$i]['links'] = $this->once(array_map($this->moved(...), $group['links']));
            }
        }

        if ($nav !== $meta['nav']) {
            $meta['nav'] = $nav;
            $page->forceFill(['meta' => $meta])->save();
        }
    }

    /** The former list still leads to the merged page, so nothing has to be put back. */
    public function down(): void {}

    private function to(mixed $link): ?string
    {
        return is_array($link) ? ($link['to'] ?? null) : null;
    }

    /** A link to the former list leads to the merged page, under that page's own name. */
    private function moved(mixed $link): mixed
    {
        if ($this->to($link) !== self::FORMER) {
            return $link;
        }

        return array_replace($link, ['to' => self::PAGE] + (($link['key'] ?? null) === 'events' ? ['key' => 'news'] : []));
    }

    /**
     * One link to the merged page per list: the first stays.
     *
     * @param  array<int, mixed>  $links
     * @return list<mixed>
     */
    private function once(array $links): array
    {
        $seen = false;

        return array_values(array_filter($links, function (mixed $link) use (&$seen): bool {
            if ($this->to($link) !== self::PAGE) {
                return true;
            }
            $keep = ! $seen || is_array($link['children'] ?? null);
            $seen = true;

            return $keep;
        }));
    }
};
