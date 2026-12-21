<?php

declare(strict_types=1);

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/**
 * Site menus for the impact directory (council specification, 2026-12): the header gets its six places with drop-down
 * menus (investors, impact opportunities, startups, media centre) and the footer gets opportunity and startup groups.
 * A stored menu is replaced only while it is still the previous built-in one — the same links in the same order with
 * the built-in names (or none) — so menus edited by the council's team in admin → content → «القوائم» are kept.
 * The new menus are written as keys only: their names come from the site's texts. Rolling back restores the previous
 * built-in menus the same way.
 */
return new class extends Migration
{
    /** Previous header: [key, path, Arabic name, English name]. */
    private const OLD_HEADER = [
        ['about', '/about', 'عن المجلس', 'About'],
        ['investors', '/for-investors', 'للمستثمرين', 'For investors'],
        ['entrepreneurs', '/for-entrepreneurs', 'لأصحاب المشاريع', 'For entrepreneurs'],
        ['tools', '/tools', 'أدوات', 'Tools'],
        ['media', '/news', 'المركز الإعلامي', 'Media centre'],
    ];

    /** Previous footer: group keys and the keys of their links, in order. */
    private const OLD_FOOTER = [
        'g_about' => ['aboutUs', 'impactInvesting', 'faq', 'glossary'],
        'g_investors' => ['investors', 'investorTool', 'joinInvestor'],
        'g_entrepreneurs' => ['entrepreneurs', 'projectTool', 'submitProject'],
        'g_media' => ['news', 'events', 'stories', 'resources'],
        'g_legal' => ['privacy', 'terms', 'disclaimer'],
    ];

    private const CATEGORIES = [
        ['key' => 'cat_real_estate', 'to' => '/opportunities/real-estate'],
        ['key' => 'cat_waqf', 'to' => '/opportunities/waqf'],
        ['key' => 'cat_heritage_tourism', 'to' => '/opportunities/heritage-tourism'],
        ['key' => 'cat_professional', 'to' => '/opportunities/professional'],
    ];

    public function up(): void
    {
        $this->rewrite(fn (array $nav) => $this->isOld($nav) ? $this->fresh() : null);
    }

    public function down(): void
    {
        $this->rewrite(fn (array $nav) => $nav === $this->fresh() ? $this->old() : null);
    }

    /** @param  callable(array): ?array  $next  the new menus, or null to leave the stored ones */
    private function rewrite(callable $next): void
    {
        $page = Page::query()->where('slug', 'navigation')->first();
        $meta = $page && is_array($page->meta) ? $page->meta : null;
        if (! $meta || ! is_array($meta['nav'] ?? null)) {
            return;
        }
        $nav = $next($meta['nav']);
        if ($nav === null) {
            return;
        }
        $meta['nav'] = $nav;
        $page->forceFill(['meta' => $meta])->save();
    }

    private function isOld(array $nav): bool
    {
        $header = $nav['header'] ?? [];
        if ($header !== [] && (! is_array($header) || count($header) !== count(self::OLD_HEADER))) {
            return false;
        }
        foreach (array_values($header) as $i => $l) {
            [$key, $to, $ar, $en] = self::OLD_HEADER[$i];
            if (($l['key'] ?? null) !== $key || ($l['to'] ?? null) !== $to || ! empty($l['children'])
                || ! in_array(trim((string) ($l['label_ar'] ?? '')), ['', $ar], true) || ! in_array(trim((string) ($l['label_en'] ?? '')), ['', $en], true)
                || ($l['visible'] ?? true) === false) {
                return false;
            }
        }
        $footer = $nav['footer'] ?? [];
        if ($footer === []) {
            return $header !== [];
        }
        if (! is_array($footer) || count($footer) !== count(self::OLD_FOOTER)) {
            return false;
        }
        foreach (array_values($footer) as $i => $g) {
            $key = array_keys(self::OLD_FOOTER)[$i];
            if (($g['key'] ?? null) !== $key || array_column($g['links'] ?? [], 'key') !== self::OLD_FOOTER[$key] || ($g['visible'] ?? true) === false) {
                return false;
            }
            foreach ($g['links'] as $l) {
                if (($l['visible'] ?? true) === false) {
                    return false;
                }
            }
        }

        return true;
    }

    private function fresh(): array
    {
        $k = fn (string $key, string $to, array $children = []): array => ['key' => $key, 'to' => $to] + ($children ? ['children' => $children] : []);

        return [
            'header' => [
                $k('about', '/about'),
                $k('investors', '/for-investors', [$k('forInvestors', '/for-investors'), $k('membership', '/membership'), $k('investorTool', '/tools/investor-readiness')]),
                $k('opportunities', '/opportunities', [$k('opportunitiesHub', '/opportunities'), ...self::CATEGORIES]),
                $k('startups', '/startups', [$k('startupsDir', '/startups'), $k('forStartups', '/for-startups'), $k('projectTool', '/tools/project-readiness')]),
                $k('media', '/news', [$k('news', '/news'), $k('events', '/events')]),
            ],
            'footer' => [
                ['key' => 'g_about', 'links' => [$k('aboutUs', '/about'), $k('impactInvesting', '/impact-investing'), $k('tools', '/tools'), $k('glossary', '/glossary'), $k('faq', '/faq'), $k('contact', '/contact')]],
                ['key' => 'g_investors', 'links' => [$k('forInvestors', '/for-investors'), $k('membership', '/membership'), $k('investorTool', '/tools/investor-readiness')]],
                ['key' => 'g_opportunities', 'links' => [$k('opportunitiesHub', '/opportunities'), ...self::CATEGORIES, $k('forOwners', '/for-opportunity-owners')]],
                ['key' => 'g_startups', 'links' => [$k('startupsDir', '/startups'), $k('forStartups', '/for-startups'), $k('projectTool', '/tools/project-readiness')]],
                ['key' => 'g_media', 'links' => [$k('news', '/news'), $k('events', '/events'), $k('stories', '/stories'), $k('resources', '/resources')]],
                ['key' => 'g_legal', 'links' => [$k('privacy', '/legal/privacy'), $k('terms', '/legal/terms'), $k('disclaimer', '/legal/disclaimer')]],
            ],
        ];
    }

    private function old(): array
    {
        $paths = ['aboutUs' => '/about', 'impactInvesting' => '/impact-investing', 'faq' => '/faq', 'glossary' => '/glossary', 'investors' => '/for-investors', 'investorTool' => '/tools/investor-readiness',
            'joinInvestor' => '/auth/register?type=investor_individual', 'entrepreneurs' => '/for-entrepreneurs', 'projectTool' => '/tools/project-readiness', 'submitProject' => '/auth/register?type=entrepreneur_entity',
            'news' => '/news', 'events' => '/events', 'stories' => '/stories', 'resources' => '/resources', 'privacy' => '/legal/privacy', 'terms' => '/legal/terms', 'disclaimer' => '/legal/disclaimer'];

        return [
            'header' => array_map(fn (array $h) => ['key' => $h[0], 'to' => $h[1]], self::OLD_HEADER),
            'footer' => array_map(fn (string $g, array $links) => ['key' => $g, 'links' => array_map(fn (string $l) => ['key' => $l, 'to' => $paths[$l]], $links)], array_keys(self::OLD_FOOTER), self::OLD_FOOTER),
        ];
    }
};
