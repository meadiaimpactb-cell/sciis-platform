<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Static hosting: the public pages are HTML files made when the site was last published, so on their own they would show
 * a switched-off button, a replaced page photo or another photo frame until the browser has asked the API.
 * `/site-state.js` holds what the council decided since: the page reads it before it draws anything (web build/siteState.ts), so the first thing a
 * visitor sees is already right. `v` is the version of the whole public content: a page already open asks for this file
 * every few seconds and reads its data again when the file changed. A plain file in the web root, written again after
 * everything saved in the panel (App\Http\Middleware\RefreshSiteState).
 */
class SiteState
{
    public const FILE = 'site-state.js';

    /** The page (admin → content → «الأزرار») that lists the switched-off buttons. */
    private const BUTTONS = 'site-buttons';

    /** @return array{hidden: list<string>, photos: array<string, array<string, mixed>|null>, frame: array{style: string, cards: bool, motion: bool}} */
    public static function data(): array
    {
        $hidden = [];
        $photos = [];
        $profile = false;
        $frame = PhotoFrames::settings([]);
        foreach (Page::query()->published()->orderBy('slug')->get(['id', 'slug', 'meta']) as $page) {
            $meta = (array) $page->meta;
            if ($page->slug === ProfileFile::SLUG) {
                $profile = ProfileFile::has($meta);

                continue;
            }
            if ($page->slug === PhotoFrames::SLUG) {
                $frame = PhotoFrames::settings($meta);

                continue;
            }
            if ($page->slug === self::BUTTONS) {
                $list = array_filter((array) data_get($meta, 'buttons.hidden', []), fn (mixed $k): bool => is_string($k) && preg_match('/^[a-z0-9_-]+\.[a-z0-9_]+$/', $k) === 1);
                $hidden = array_values($list);

                continue;
            }
            $photo = data_get($meta, 'hero_images.0');
            // null = the page has no photo of its own: it shows the platform's default one
            $photos[$page->slug] = is_array($photo) && filled($photo['url'] ?? null)
                ? array_intersect_key($photo, array_flip(['url', 'width', 'height', 'alt_ar', 'alt_en']))
                : null;
        }
        // «الملف التعريفي» of the header has nothing to download until the council keeps a file
        if (! $profile && ! in_array(ProfileFile::BUTTON, $hidden, true)) {
            $hidden[] = ProfileFile::BUTTON;
        }

        return ['hidden' => $hidden, 'photos' => $photos, 'frame' => $frame];
    }

    public static function script(): string
    {
        $data = self::data();

        return 'window.__SITE_STATE='.json_encode(
            ['v' => ContentVersion::current(), 'hidden' => $data['hidden'], 'photos' => (object) $data['photos'], 'frame' => $data['frame']],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ).";\n";
    }

    /** Writes the file (one writer at a time, never half a file) and returns what it holds. */
    public static function write(): string
    {
        return Cache::lock('site-state', 10)->block(5, function (): string {
            $script = self::script();
            // only where the static site lives; on a developer's machine the web app asks the API
            $file = public_path(self::FILE);
            if (is_file(public_path('200.html')) && (! is_file($file) || File::get($file) !== $script)) {
                File::replace($file, $script, 0644);
            }

            return $script;
        });
    }

    /** After a save: a file that cannot be written is dropped, so the next visitor makes a new one. Never fails the save. */
    public static function refresh(): void
    {
        if (! is_file(public_path('200.html'))) {
            return;
        }
        try {
            self::write();
        } catch (Throwable $e) {
            report($e);
            @unlink(public_path(self::FILE));
        }
    }
}
