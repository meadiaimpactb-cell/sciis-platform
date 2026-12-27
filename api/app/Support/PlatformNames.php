<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Throwable;

/**
 * The names of statuses and types («مفتوحة», «وقف», «بذرة»), as the council may rename them in the panel. The defaults
 * stay in `lang/{locale}/enums.php`; what the council wrote is kept with every other text of the platform on the
 * `ui-texts` page (meta.texts, web utils/uiTexts.ts) and laid over that file by App\Support\TemplateOverrideLoader, so a
 * card, a filter, an e-mail and the phone app all say the same.
 *
 * Three spellings of a key reach the same file:
 *  - `names.deal_status.open`            names that only the API gives (the page editor lists them, `editable()`)
 *  - `enums.opportunityStatus.eligible`  names the web app also has in its own locale files
 *  - `directory.category.waqf.title`     the four fields of the opportunities, titled on their pages
 *
 * A few names live in the file of their module instead (ELSEWHERE): the choices of the call request
 * (`names.call_time.morning`), the facts of an opportunity (`names.listing_fact.nazir`).
 */
class PlatformNames
{
    private const CACHE_KEY = 'sciis.platform-names';

    /** The `ui-texts` page. */
    public const PAGE = 'ui-texts';

    /** Groups the public pages show. */
    public const PUBLIC_GROUPS = [
        'deal_status', 'entity_type', 'listing_stage', 'round_type', 'listing_instrument', 'indicator_frequency',
        'listing_update_type', 'listing_document_type', 'listing_request_type', 'listing_request_type_opportunity', 'listing_request_status',
    ];

    /** Groups kept outside `enums.php`: group => [language file, path in it]. */
    private const ELSEWHERE = [
        'call_sector' => ['calls', 'request.sectors'],
        'call_time' => ['calls', 'request.times'],
        'listing_fact' => ['listings', 'facts'],
        'fact_development_stage' => ['listings', 'choices.development_stage'],
        'fact_deed_status' => ['listings', 'choices.deed_status'],
        'fact_social_use' => ['listings', 'choices.social_use'],
        'fact_partnership_form' => ['listings', 'choices.partnership_form'],
        'fact_sharia_review' => ['listings', 'choices.sharia_review'],
        'vision_tag' => ['listings', 'vision_tags'],
        'valuation_kind' => ['listings', 'valuation_kinds'],
        'request_topic' => ['listings', 'topics'],
        'request_format' => ['listings', 'formats'],
    ];

    /** Web groups whose name is not simply the API's in camel case. */
    private const WEB_GROUPS = ['stage' => 'project_stage', 'frequency' => 'indicator_frequency'];

    /** @return array<string, string> the council's names in one language file: `deal_status.open` => text */
    public static function overrides(string $locale, string $file = 'enums'): array
    {
        $out = [];
        foreach (self::all($locale) as $key => $text) {
            [$group, $value] = explode('.', $key, 2);
            [$in, $path] = self::ELSEWHERE[$group] ?? ['enums', $group];
            if ($in === $file) {
                $out["{$path}.{$value}"] = $text;
            }
        }

        return $out;
    }

    /** The language files that hold names. */
    public static function files(): array
    {
        return ['enums', 'calls', 'listings'];
    }

    /** @return array<string, string> `deal_status.open` => text */
    private static function all(string $locale): array
    {
        try {
            $all = Cache::rememberForever(self::CACHE_KEY, self::read(...));
        } catch (Throwable) {
            return []; // no table yet (fresh install / during migrations)
        }

        return $all[$locale] ?? [];
    }

    /** @return array<string, array<string, string>> */
    private static function read(): array
    {
        $out = ['ar' => [], 'en' => []];
        $texts = data_get(Page::query()->published()->where('slug', self::PAGE)->first(['id', 'meta'])?->meta, 'texts', []);
        foreach (is_array($texts) ? $texts : [] as $text) {
            $key = self::keyOf((string) ($text['key'] ?? ''));
            if ($key === null) {
                continue;
            }
            foreach (['ar', 'en'] as $locale) {
                $value = trim((string) ($text[$locale] ?? ''));
                if ($value !== '') {
                    $out[$locale][$key] = preg_replace('/\{(\w+)\}/', ':$1', $value) ?? $value;
                }
            }
        }

        return $out;
    }

    /** Where a text of the platform is kept in `enums.php`; null when it is no name of a status or type. */
    private static function keyOf(string $key): ?string
    {
        return match (true) {
            preg_match('/^names\.([a-z_]+)\.(\w+)$/', $key, $m) === 1 => "{$m[1]}.{$m[2]}",
            preg_match('/^enums\.([A-Za-z]+)\.(\w+)$/', $key, $m) === 1 => (self::WEB_GROUPS[$m[1]] ?? Str::snake($m[1])).".{$m[2]}",
            preg_match('/^directory\.category\.([a-z_]+)\.title$/', $key, $m) === 1 => "listing_category.{$m[1]}",
            default => null,
        };
    }

    /**
     * The original names the page editor offers, with `{duration}` where the platform fills something in.
     *
     * @return array<string, array<string, array{ar: string, en: string}>> group => value => names
     */
    public static function editable(): array
    {
        $out = [];
        foreach ([...self::PUBLIC_GROUPS, ...array_keys(self::ELSEWHERE)] as $group) {
            [$file, $path] = self::ELSEWHERE[$group] ?? ['enums', $group];
            $names = ['ar' => data_get(require lang_path("ar/{$file}.php"), $path), 'en' => data_get(require lang_path("en/{$file}.php"), $path)];
            foreach (array_keys((array) $names['ar']) as $value) {
                foreach ($names as $locale => $lines) {
                    $out[$group][$value][$locale] = preg_replace('/:([a-z_]+)/', '{$1}', (string) ($lines[$value] ?? ''));
                }
            }
        }

        return $out;
    }

    /** After the texts were saved: the next name asked for is read again, in this process too. */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Lang::setLoaded([]);
    }
}
