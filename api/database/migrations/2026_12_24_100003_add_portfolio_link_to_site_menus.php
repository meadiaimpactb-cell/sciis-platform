<?php

declare(strict_types=1);

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/**
 * Site menus → «مشاريعنا»: a stored header gets the link between «الشركات الناشئة» and «المركز الإعلامي» (at its end
 * when those two are not there), and the footer group «عن المجلس» gets it at its end. Added once, only where there
 * is room and the address is not already in the menu; everything the council edited stays as it is, and the name of
 * the link comes from the site's texts. Without stored menus nothing is written: the built-in ones already carry it.
 */
return new class extends Migration
{
    private const LINK = ['key' => 'portfolio', 'to' => '/portfolio'];

    private const HEADER_MAX = 8;

    private const GROUP_MAX = 10;

    public function up(): void
    {
        $this->change(function (array $nav): array {
            $header = is_array($nav['header'] ?? null) ? array_values($nav['header']) : [];
            if ($header !== [] && count($header) < self::HEADER_MAX && ! $this->has($header)) {
                $keys = array_map(fn ($l): ?string => is_array($l) ? ($l['key'] ?? null) : null, $header);
                $after = array_search('startups', $keys, true);
                $before = array_search('media', $keys, true);
                $at = $after !== false ? $after + 1 : ($before !== false ? $before : count($header));
                array_splice($header, $at, 0, [self::LINK]);
                $nav['header'] = $header;
            }
            foreach (is_array($nav['footer'] ?? null) ? $nav['footer'] : [] as $i => $group) {
                $links = is_array($group['links'] ?? null) ? array_values($group['links']) : [];
                if (($group['key'] ?? null) === 'g_about' && count($links) < self::GROUP_MAX && ! $this->has($links)) {
                    $nav['footer'][$i]['links'] = [...$links, self::LINK];
                }
            }

            return $nav;
        });
    }

    public function down(): void
    {
        $this->change(function (array $nav): array {
            $without = fn (array $links): array => array_values(array_filter($links, fn ($l): bool => ! is_array($l) || ($l['key'] ?? null) !== self::LINK['key']));
            if (is_array($nav['header'] ?? null)) {
                $nav['header'] = $without($nav['header']);
            }
            foreach (is_array($nav['footer'] ?? null) ? $nav['footer'] : [] as $i => $group) {
                if (is_array($group['links'] ?? null)) {
                    $nav['footer'][$i]['links'] = $without($group['links']);
                }
            }

            return $nav;
        });
    }

    /** @param  list<mixed>  $links */
    private function has(array $links): bool
    {
        foreach ($links as $l) {
            if (is_array($l) && (($l['to'] ?? null) === self::LINK['to'] || ($l['key'] ?? null) === self::LINK['key'])) {
                return true;
            }
        }

        return false;
    }

    /** @param  callable(array<string, mixed>): array<string, mixed>  $change */
    private function change(callable $change): void
    {
        $page = Page::query()->where('slug', 'navigation')->first();
        $meta = is_array($page?->meta) ? $page->meta : [];
        if ($page === null || ! is_array($meta['nav'] ?? null)) {
            return;
        }
        $nav = $change($meta['nav']);
        if ($nav !== $meta['nav']) {
            $meta['nav'] = $nav;
            $page->forceFill(['meta' => $meta])->save();
        }
    }
};
