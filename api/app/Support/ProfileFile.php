<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Page;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * «الملف التعريفي»: the council's profile, a PDF the site header offers for download (web SiteHeader.vue). The council
 * uploads it from the panel (admin → content → «الملف التعريفي»): one file in Arabic and, if it has one, another in
 * English. They are kept on the page `profile-file` (meta.files.ar / meta.files.en), so a new file reaches open pages
 * like any other saved content; the files themselves sit on the public disk under content/profile. The header learns
 * that there is a file, and how large, from the public settings (sizes()).
 */
class ProfileFile
{
    public const SLUG = 'profile-file';

    public const LANGS = ['ar', 'en'];

    /** The button of the site header (web utils/siteButtons.ts): it has nothing to offer while no file is kept. */
    public const BUTTON = 'header.profile';

    /** A profile with photos is heavy; larger than this it would not open on a phone anyway. */
    public const MAX_KB = 40960;

    private const DIR = 'content/profile';

    /** Only what this class stored itself is ever read back or deleted. */
    private const STORED = '#^content/profile/[a-f0-9-]{36}\.pdf$#';

    /** The trial file the platform starts with, until the council uploads its own (resources/defaults). */
    private const SAMPLE = 'defaults/profile-sample.pdf';

    private const SAMPLE_NAME = 'SCIIS-profile.pdf';

    public static function page(): Page
    {
        return Page::query()->firstOrCreate(['slug' => self::SLUG], [
            'title_ar' => 'الملف التعريفي', 'title_en' => 'Profile file', 'is_published' => true, 'published_at' => now(), 'meta' => [],
        ]);
    }

    /**
     * The file kept for each language, or null.
     *
     * @param  array<string, mixed>|null  $meta  the page's meta when the caller already read it
     * @return array{ar: array<string, mixed>|null, en: array<string, mixed>|null}
     */
    public static function files(?array $meta = null): array
    {
        $meta ??= (array) Page::query()->where('slug', self::SLUG)->value('meta');
        $out = ['ar' => null, 'en' => null];
        foreach (self::LANGS as $lang) {
            $file = data_get($meta, "files.{$lang}");
            if (is_array($file) && is_string($file['path'] ?? null) && preg_match(self::STORED, $file['path']) === 1) {
                $out[$lang] = $file;
            }
        }

        return $out;
    }

    /** @param array<string, mixed>|null $meta */
    public static function has(?array $meta = null): bool
    {
        return array_filter(self::files($meta)) !== [];
    }

    /**
     * How large the file kept for each language is, or null where there is none: all the site header needs to offer the
     * download. It travels with the public settings (SettingsService::publicPayload), which every page reads anyway,
     * so the header asks for nothing of its own.
     *
     * @return array{ar: int|null, en: int|null}
     */
    public static function sizes(): array
    {
        return array_map(static fn (?array $file): ?int => $file !== null ? (int) ($file['size'] ?? 0) : null, self::files());
    }

    /**
     * What a visitor reading in that language downloads: the file of the language, else the other one.
     *
     * @return array<string, mixed>|null
     */
    public static function for(string $lang): ?array
    {
        $files = self::files();
        $file = $files[$lang === 'en' ? 'en' : 'ar'] ?? $files['ar'] ?? $files['en'];

        return $file !== null && Storage::disk('public')->exists($file['path']) ? $file : null;
    }

    /**
     * Keeps an uploaded PDF as the file of a language, and removes the one it replaces.
     *
     * @return array<string, mixed>
     */
    public static function put(string $lang, UploadedFile $upload): array
    {
        $path = self::DIR.'/'.Str::uuid()->toString().'.pdf';
        Storage::disk('public')->putFileAs(self::DIR, $upload, basename($path));

        return self::keep($lang, $path, self::downloadName($upload->getClientOriginalName()), (int) $upload->getSize(), false);
    }

    /** The council's file is taken away; the header button goes with the last one. */
    public static function remove(string $lang): void
    {
        $page = self::page();
        $meta = (array) $page->meta;
        $old = self::files($meta)[$lang] ?? null;
        data_forget($meta, "files.{$lang}");
        $page->forceFill(['meta' => $meta])->save();
        if ($old !== null) {
            Storage::disk('public')->delete($old['path']);
        }
    }

    /**
     * First run: the platform's own trial file stands in until the council uploads its profile. Nothing happens when a
     * file is already kept.
     */
    public static function installSample(): bool
    {
        $source = resource_path(self::SAMPLE);
        if (self::has() || ! is_file($source)) {
            return false;
        }
        $path = self::DIR.'/'.Str::uuid()->toString().'.pdf';
        Storage::disk('public')->put($path, (string) file_get_contents($source));
        self::keep('ar', $path, self::SAMPLE_NAME, (int) filesize($source), true);

        return true;
    }

    /** The largest upload this server takes, in KB: the platform's own limit or PHP's, whichever is smaller. */
    public static function maxKb(): int
    {
        $limits = array_filter(array_map(self::iniKb(...), ['upload_max_filesize', 'post_max_size']));

        return (int) min(self::MAX_KB, ...($limits ?: [self::MAX_KB]));
    }

    /** @return array<string, mixed> */
    private static function keep(string $lang, string $path, string $name, int $size, bool $sample): array
    {
        $page = self::page();
        $meta = (array) $page->meta;
        $old = self::files($meta)[$lang] ?? null;
        $file = [
            'path' => $path,
            'url' => Storage::disk('public')->url($path),
            'name' => $name,
            'size' => $size,
            'mime' => 'application/pdf',
            'uploaded_at' => now()->toIso8601String(),
        ] + ($sample ? ['sample' => true] : []);
        data_set($meta, "files.{$lang}", $file);
        $page->forceFill(['meta' => $meta, 'is_published' => true, 'published_at' => $page->published_at ?? now()])->save();
        if ($old !== null && $old['path'] !== $path) {
            Storage::disk('public')->delete($old['path']);
        }

        return $file;
    }

    /** The name the visitor's download gets: the uploaded one, without what a file name cannot hold. */
    private static function downloadName(string $original): string
    {
        $base = trim((string) preg_replace('/[\\\\\/:*?"<>|%\x00-\x1F]+/u', ' ', pathinfo($original, PATHINFO_FILENAME)));
        $base = Str::limit((string) preg_replace('/\s+/u', ' ', $base), 120, '');

        return ($base !== '' ? $base : 'profile').'.pdf';
    }

    private static function iniKb(string $key): int
    {
        $raw = trim((string) ini_get($key));
        if ($raw === '' || (int) $raw <= 0) {
            return 0; // not set or unlimited
        }
        $unit = strtolower(substr($raw, -1));
        $n = (int) $raw;

        return match ($unit) {
            'g' => $n * 1024 * 1024,
            'm' => $n * 1024,
            'k' => $n,
            default => intdiv($n, 1024),
        };
    }
}
