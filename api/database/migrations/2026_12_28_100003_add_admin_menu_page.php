<?php

declare(strict_types=1);

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/**
 * «ترتيب القائمة»: the page that keeps how the council arranged the side menu of the admin panel (meta.menu, web
 * utils/adminMenu.ts): the order of its sections and items, their names and what is hidden. It is not published, so
 * the public site never serves it; staff get it with their own account (UserResource `admin_menu`). Empty = the
 * panel's own order.
 */
return new class extends Migration
{
    private const SLUG = 'admin-menu';

    public function up(): void
    {
        Page::query()->firstOrCreate(['slug' => self::SLUG], [
            'title_ar' => 'قائمة لوحة الإدارة', 'title_en' => 'Admin panel menu', 'is_published' => false, 'meta' => [],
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
