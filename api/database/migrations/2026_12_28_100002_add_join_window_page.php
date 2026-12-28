<?php

declare(strict_types=1);

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/**
 * «نافذة الانضمام»: the page that keeps the look of the window «انضم إلى المجلس» opens (meta.window, web
 * utils/joinWindow.ts). It starts empty, which is the site's own look.
 */
return new class extends Migration
{
    private const SLUG = 'join-window';

    public function up(): void
    {
        Page::query()->firstOrCreate(['slug' => self::SLUG], [
            'title_ar' => 'نافذة الانضمام', 'title_en' => 'Join window', 'is_published' => true, 'published_at' => now(), 'meta' => [],
        ]);
    }

    public function down(): void
    {
        Page::query()->where('slug', self::SLUG)->get()->each(function (Page $page): void {
            if (blank($page->meta)) {
                $page->delete();
            }
        });
    }
};
