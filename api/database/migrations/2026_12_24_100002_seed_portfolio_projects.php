<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * «مشاريعنا» — publishes the group's projects (database/data/portfolio_projects.php) the first time the table exists,
 * and adds its two switches to the settings: the page, and the section of the home page. Runs only while the table is empty, so projects the council
 * added, edited or removed are never touched again. Rolling back removes the published rows that were never edited
 * by a person (updated_by is empty) and leaves the rest.
 */
return new class extends Migration
{
    private const SWITCHES = [
        'modules.portfolio' => 'تشغيل صفحة «مشاريعنا» في الموقع',
        'modules.portfolio_home' => 'إظهار قسم «مشاريعنا» في الصفحة الرئيسية',
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::SWITCHES as $key => $description) {
            DB::table('settings')->insertOrIgnore([[
                'key' => $key, 'value' => json_encode(true), 'group' => 'modules', 'description' => $description,
                'is_public' => true, 'created_at' => $now, 'updated_at' => $now,
            ]]);
        }
        Cache::forget('sciis.settings.all');

        if (DB::table('portfolio_projects')->exists()) {
            return;
        }
        DB::table('portfolio_projects')->insert(array_map(fn (array $p): array => [
            ...$p,
            'logo' => json_encode($p['logo']),
            'cover' => $p['cover'] === null ? null : json_encode($p['cover']),
            'created_at' => $now,
            'updated_at' => $now,
        ], $this->projects()));
    }

    public function down(): void
    {
        DB::table('portfolio_projects')->whereIn('slug', array_column($this->projects(), 'slug'))->whereNull('updated_by')->delete();
        DB::table('settings')->whereIn('key', array_keys(self::SWITCHES))->delete();
        Cache::forget('sciis.settings.all');
    }

    /** @return list<array<string, mixed>> */
    private function projects(): array
    {
        return require database_path('data/portfolio_projects.php');
    }
};
