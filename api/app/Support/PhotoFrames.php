<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Page;

/**
 * «براويز الصور»: the frame the council puts round the site's photographs (web assets/css/theme-site.css `.pframe`),
 * taken from its own mark: a fine straight line, a gap, the photograph inside, and two corners in the mark's colours.
 * The council chooses it in the panel (admin → content → «براويز الصور»), kept on the page `photo-frames` (meta.frame);
 * the choice goes into /site-state.js (SiteState), so a visitor's page is drawn with it from the start.
 */
class PhotoFrames
{
    public const SLUG = 'photo-frames';

    /** logo = line and two corners, corners = the two corners alone, line = one whole line, none = no frames. */
    public const STYLES = ['logo', 'corners', 'line', 'none'];

    /** What the site shows until the council chooses otherwise. */
    public const DEFAULTS = ['style' => 'logo', 'cards' => true, 'motion' => true];

    public static function page(): Page
    {
        return Page::query()->firstOrCreate(['slug' => self::SLUG], [
            'title_ar' => 'براويز الصور', 'title_en' => 'Photo frames', 'is_published' => true, 'published_at' => now(),
            'meta' => ['frame' => self::DEFAULTS],
        ]);
    }

    /**
     * The choice as the site reads it: only known values, whatever was stored.
     *
     * @param  array<string, mixed>|null  $meta  the page's meta when the caller already read it
     * @return array{style: string, cards: bool, motion: bool}
     */
    public static function settings(?array $meta = null): array
    {
        $meta ??= (array) Page::query()->published()->where('slug', self::SLUG)->value('meta');
        $frame = (array) data_get($meta, 'frame', []);
        $style = $frame['style'] ?? null;

        return [
            'style' => is_string($style) && in_array($style, self::STYLES, true) ? $style : self::DEFAULTS['style'],
            'cards' => is_bool($frame['cards'] ?? null) ? $frame['cards'] : self::DEFAULTS['cards'],
            'motion' => is_bool($frame['motion'] ?? null) ? $frame['motion'] : self::DEFAULTS['motion'],
        ];
    }
}
