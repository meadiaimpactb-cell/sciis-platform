<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Page;
use App\Models\PortfolioProject;
use App\Services\SettingsService;

/**
 * «مشاريعنا» — the showcase of the group's projects: what the first publication holds, what visitors get, and what the
 * council's team can do with it (add, edit, show or hide, home page choice, order, delete).
 */
beforeEach(function (): void {
    // Arabic by default regardless of the local .env (test requests send `Accept-Language: en-us` by default).
    config(['sciis.features.english' => false]);
    $this->admin = $this->staff('super_admin');
});

it('publishes the group projects once, each with its logo, and never links a website that is not announced', function (): void {
    $all = PortfolioProject::query()->ordered()->get();

    expect($all)->toHaveCount(33)
        ->and($all->pluck('slug')->unique())->toHaveCount(33)
        ->and($all->where('is_featured', true))->toHaveCount(PortfolioProject::HOME_LIMIT)
        ->and($all->pluck('sort')->all())->toBe(range(1, 33));

    foreach ($all as $p) {
        expect($p->logo['url'])->toStartWith('/images/portfolio/')
            ->and($p->brand_color)->toMatch('/^#[0-9A-F]{6}$/')
            ->and($p->url === null || str_starts_with($p->url, 'https://'))->toBeTrue()
            // Latin digits only, and no decoration the site's copy rules forbid
            ->and((string) preg_match('/[٠-٩۰-۹]| — |·/u', $p->name_ar.$p->summary_ar.$p->description_ar.$p->summary_en.$p->description_en))->toBe('0');
    }

    // «إرث الحرف»: shown, marked as coming soon, with no address until the council sends it
    $irth = $all->firstWhere('slug', 'irth-craft');
    expect($irth->is_soon)->toBeTrue()->and($irth->url)->toBeNull()->and($irth->is_visible)->toBeTrue();
    // the expired domain is linked nowhere
    expect($all->pluck('url')->filter()->contains(fn (string $u): bool => str_contains($u, 'sccp.space')))->toBeFalse();
    expect($all->firstWhere('slug', 'amad-craft')->url)->toBe('https://amadcraft.sa/')
        ->and($all->firstWhere('slug', 'professional-fellowships')->url)->toBe('https://pfellowships.sa/')
        ->and($all->firstWhere('slug', 'fellowship-exams')->url)->toBe('https://pfellowships.online/')
        ->and($all->firstWhere('slug', 'professional-trips')->url)->toBe('https://ptrips.sa/');

    // running the publication again adds nothing
    (require database_path('migrations/2026_12_24_100002_seed_portfolio_projects.php'))->up();
    expect(PortfolioProject::query()->count())->toBe(33);
});

it('gives visitors the visible projects in the council order, in their language', function (): void {
    PortfolioProject::query()->delete();
    $a = PortfolioProject::query()->create(['slug' => 'a', 'name_ar' => 'مشروع أ', 'name_en' => 'Project A', 'summary_ar' => 'سطر', 'summary_en' => 'Line', 'sector_ar' => 'الحرف', 'sector_en' => 'Crafts', 'url' => 'https://www.example.org/shop/', 'sort' => 2, 'is_featured' => true, 'brand_color' => '#112233', 'logo' => ['url' => '/images/portfolio/a.webp', 'path' => null, 'width' => 640, 'height' => 320]]);
    PortfolioProject::query()->create(['slug' => 'b', 'name_ar' => 'مشروع ب', 'sort' => 1, 'url' => 'https://soon.example.org', 'is_soon' => true]);
    PortfolioProject::query()->create(['slug' => 'c', 'name_ar' => 'مشروع مخفي', 'sort' => 0, 'is_visible' => false]);

    $res = $this->getJson('/api/v1/public/portfolio')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.home_limit', 6);
    expect($res->json('data.*.slug'))->toBe(['b', 'a'])
        // an unannounced website never reaches the visitor, even when its address is stored
        ->and($res->json('data.0.url'))->toBeNull()
        ->and($res->json('data.0.host'))->toBeNull()
        ->and($res->json('data.0.is_soon'))->toBeTrue()
        ->and($res->json('data.1.name'))->toBe('مشروع أ')
        ->and($res->json('data.1.sector'))->toBe('الحرف')
        ->and($res->json('data.1.url'))->toBe('https://www.example.org/shop/')
        ->and($res->json('data.1.host'))->toBe('example.org/shop')
        ->and($res->json('data.1.logo'))->toBe(['url' => '/images/portfolio/a.webp', 'width' => 640, 'height' => 320])
        ->and($res->json('data.1.is_featured'))->toBeTrue()
        // raw bilingual columns and the switches are for the editor only
        ->and($res->json('data.1'))->not->toHaveKey('name_ar')
        ->and($res->json('data.1'))->not->toHaveKey('is_visible');
    expect($res->headers->get('Cache-Control'))->toContain('max-age=60');

    config(['sciis.features.english' => true]);
    $en = $this->getJson('/api/v1/public/portfolio', ['Accept-Language' => 'en'])->assertOk();
    expect($en->json('data.1.name'))->toBe('Project A')
        ->and($en->json('data.1.summary'))->toBe('Line')
        ->and($en->json('data.1.sector'))->toBe('Crafts')
        ->and($en->json('data.0.name'))->toBe('مشروع ب'); // no English name yet: the Arabic one stands

    // a change to the showcase changes what the static site looks for
    $version = fn (): string => $this->getJson('/api/v1/public/content-version')->json('data.version');
    $v1 = $version();
    $a->forceFill(['updated_at' => now()->addMinute(), 'is_visible' => false])->save();
    expect($version())->not->toBe($v1);
});

it('answers with no projects while the section is switched off', function (): void {
    expect(app(SettingsService::class)->publicPayload()['modules']['portfolio'])->toBeTrue();
    $this->actingAs($this->admin)->putJson('/api/v1/admin/settings', ['settings' => ['modules.portfolio' => false]])->assertOk();
    $this->app['auth']->forgetGuards();

    $this->getJson('/api/v1/public/portfolio')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.home_open', false);
    expect(app(SettingsService::class)->publicPayload()['modules'])->toMatchArray(['portfolio' => false, 'portfolio_home' => false]);

    // the home page section has its own switch: the page stays open without it
    $this->actingAs($this->admin)->putJson('/api/v1/admin/settings', ['settings' => ['modules.portfolio' => true, 'modules.portfolio_home' => false]])->assertOk();
    $this->actingAs($this->admin)->getJson('/api/v1/admin/portfolio')->assertOk()->assertJsonPath('meta.page_open', true)->assertJsonPath('meta.home_open', false);
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/public/portfolio')->assertOk()->assertJsonCount(33, 'data')->assertJsonPath('meta.home_open', false);
});

it('lets the council add, edit, hide, feature and delete a project, and records it', function (): void {
    PortfolioProject::query()->delete();

    $res = $this->actingAs($this->admin)->postJson('/api/v1/admin/portfolio', [
        'name_ar' => '  منصة جديدة  ', 'name_en' => 'New Platform', 'summary_ar' => 'تخدم ١٢٠ جهة', 'sector_ar' => 'الحوكمة والقياس',
        'url' => 'https://new.example.org', 'brand_color' => '#1a2b3c',
        'logo' => ['url' => 'https://cdn.example.org/content/2026/12/l.webp', 'path' => 'content/2026/12/l.webp', 'width' => 600, 'height' => 240, 'alt' => 'x'],
    ])->assertCreated();
    $id = $res->json('data.id');
    expect($res->json('data.slug'))->toBe('new-platform')
        ->and($res->json('data.name_ar'))->toBe('منصة جديدة')
        ->and($res->json('data.summary_ar'))->toBe('تخدم 120 جهة') // Latin digits
        ->and($res->json('data.brand_color'))->toBe('#1A2B3C')
        ->and($res->json('data.is_visible'))->toBeTrue()
        ->and($res->json('data.is_featured'))->toBeFalse()
        ->and($res->json('data.sort'))->toBe(1)
        ->and($res->json('data.logo'))->toBe(['url' => 'https://cdn.example.org/content/2026/12/l.webp', 'width' => 600, 'height' => 240]);
    expect(PortfolioProject::query()->find($id)->logo)->not->toHaveKey('alt');

    // the next one goes to the end; without an English name the slug is numbered
    $this->actingAs($this->admin)->postJson('/api/v1/admin/portfolio', ['name_ar' => 'مشروع ثانٍ'])->assertCreated()
        ->assertJsonPath('data.slug', 'project-2')->assertJsonPath('data.sort', 2);

    // one switch at a time, the rest untouched
    $this->actingAs($this->admin)->patchJson("/api/v1/admin/portfolio/{$id}", ['is_featured' => true])->assertOk()
        ->assertJsonPath('data.is_featured', true)->assertJsonPath('data.name_ar', 'منصة جديدة')->assertJsonPath('data.url', 'https://new.example.org');
    $this->actingAs($this->admin)->patchJson("/api/v1/admin/portfolio/{$id}", ['is_soon' => true, 'summary_ar' => '', 'logo' => null])->assertOk()
        ->assertJsonPath('data.is_soon', true)->assertJsonPath('data.summary_ar', null)->assertJsonPath('data.logo', null)
        ->assertJsonPath('data.url', 'https://new.example.org'); // the editor still sees the stored address

    $this->actingAs($this->admin)->patchJson("/api/v1/admin/portfolio/{$id}", ['is_visible' => false])->assertOk();
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/public/portfolio')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'project-2');

    $list = $this->actingAs($this->admin)->getJson('/api/v1/admin/portfolio')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.home_limit', 6);
    expect($list->json('data.0.is_visible'))->toBeFalse();

    $this->actingAs($this->admin)->deleteJson("/api/v1/admin/portfolio/{$id}")->assertOk();
    expect(PortfolioProject::query()->find($id))->toBeNull()
        ->and(AuditLog::query()->whereIn('action', ['portfolio.created', 'portfolio.updated', 'portfolio.deleted'])->pluck('action')->unique()->sort()->values()->all())
        ->toBe(['portfolio.created', 'portfolio.deleted', 'portfolio.updated']);
});

it('refuses unsafe or malformed project data', function (): void {
    $post = fn (array $data) => $this->actingAs($this->admin)->postJson('/api/v1/admin/portfolio', ['name_ar' => 'مشروع'] + $data);

    $this->actingAs($this->admin)->postJson('/api/v1/admin/portfolio', ['name_en' => 'No Arabic name'])->assertUnprocessable()->assertJsonValidationErrors(['name_ar']);
    $post(['url' => 'javascript:alert(1)'])->assertUnprocessable()->assertJsonValidationErrors(['url']);
    $post(['url' => 'http://plain.example.org'])->assertUnprocessable()->assertJsonValidationErrors(['url']);
    $post(['url' => 'amadcraft.sa'])->assertUnprocessable()->assertJsonValidationErrors(['url']);
    $post(['brand_color' => 'red'])->assertUnprocessable()->assertJsonValidationErrors(['brand_color']);
    $post(['logo' => ['url' => 'javascript:alert(1)']])->assertUnprocessable()->assertJsonValidationErrors(['logo.url']);
    $post(['logo' => ['url' => '//evil.example.org/x.png']])->assertUnprocessable()->assertJsonValidationErrors(['logo.url']);
    $post(['logo' => ['width' => 10]])->assertUnprocessable()->assertJsonValidationErrors(['logo.url']);
    $post(['summary_ar' => str_repeat('س', 301)])->assertUnprocessable()->assertJsonValidationErrors(['summary_ar']);
    $post(['slug' => 'Has Spaces'])->assertUnprocessable()->assertJsonValidationErrors(['slug']);
});

it('saves the order visitors see, and keeps projects a colleague added meanwhile', function (): void {
    PortfolioProject::query()->delete();
    [$a, $b, $c, $d] = collect(['a', 'b', 'c', 'd'])->map(fn (string $s, int $i) => PortfolioProject::query()->create(['slug' => $s, 'name_ar' => "مشروع {$s}", 'sort' => $i + 1]))->all();
    $stamp = $a->fresh()->updated_at;
    $this->travel(5)->minutes();

    // d was added by someone else after this list was loaded: it stays after the listed ones
    $res = $this->actingAs($this->admin)->putJson('/api/v1/admin/portfolio/order', ['ids' => [$a->id, $c->id, $b->id, 999999]])->assertOk();
    expect($res->json('data.*.slug'))->toBe(['a', 'c', 'b', 'd'])
        ->and($res->json('data.*.sort'))->toBe([1, 2, 3, 4])
        // a project that kept its place is not marked as changed
        ->and($a->fresh()->updated_at->equalTo($stamp))->toBeTrue()
        ->and($c->fresh()->updated_at->greaterThan($stamp))->toBeTrue();

    $this->app['auth']->forgetGuards();
    expect($this->getJson('/api/v1/public/portfolio')->json('data.*.slug'))->toBe(['a', 'c', 'b', 'd']);

    $this->actingAs($this->admin)->putJson('/api/v1/admin/portfolio/order', ['ids' => []])->assertUnprocessable();
    $this->actingAs($this->admin)->putJson('/api/v1/admin/portfolio/order', ['ids' => [$a->id, $a->id]])->assertUnprocessable();
    expect(AuditLog::query()->where('action', 'portfolio.reordered')->count())->toBe(1);
});

it('keeps the showcase editor to those who manage the site content', function (): void {
    $id = PortfolioProject::query()->value('id');

    $this->getJson('/api/v1/admin/portfolio')->assertUnauthorized();
    foreach ([$this->approvedInvestor(), $this->staff('reviewer')] as $user) {
        $this->actingAs($user)->getJson('/api/v1/admin/portfolio')->assertForbidden();
        $this->actingAs($user)->postJson('/api/v1/admin/portfolio', ['name_ar' => 'مشروع'])->assertForbidden();
        $this->actingAs($user)->patchJson("/api/v1/admin/portfolio/{$id}", ['is_visible' => false])->assertForbidden();
        $this->actingAs($user)->putJson('/api/v1/admin/portfolio/order', ['ids' => [$id]])->assertForbidden();
        $this->actingAs($user)->deleteJson("/api/v1/admin/portfolio/{$id}")->assertForbidden();
    }
    expect(PortfolioProject::query()->count())->toBe(33);
});

it('adds the page to stored site menus once, between startups and the media centre', function (): void {
    $migration = fn () => require database_path('migrations/2026_12_24_100003_add_portfolio_link_to_site_menus.php');
    $stored = fn (): array => Page::query()->where('slug', 'navigation')->first()->meta['nav'];

    // without stored menus nothing is written
    $migration()->up();
    expect(Page::query()->where('slug', 'navigation')->exists())->toBeFalse();

    Page::query()->create(['slug' => 'navigation', 'title_ar' => 'القوائم', 'is_published' => true, 'meta' => ['other' => 1, 'nav' => [
        'header' => [['key' => 'about', 'to' => '/about'], ['key' => 'startups', 'to' => '/startups', 'label_ar' => 'شركاتنا'], ['key' => 'media', 'to' => '/news'], ['label_ar' => 'رابط خاص', 'to' => 'https://example.org']],
        'footer' => [['key' => 'g_about', 'links' => [['key' => 'aboutUs', 'to' => '/about']]], ['key' => 'g_media', 'links' => [['key' => 'news', 'to' => '/news']]]],
    ]]]);

    $migration()->up();
    $migration()->up(); // twice: still one link
    expect(array_map(fn (array $l) => $l['key'] ?? $l['label_ar'], $stored()['header']))->toBe(['about', 'startups', 'portfolio', 'media', 'رابط خاص'])
        ->and($stored()['header'][1]['label_ar'])->toBe('شركاتنا') // what the council edited stays
        ->and(array_column($stored()['footer'][0]['links'], 'key'))->toBe(['aboutUs', 'portfolio'])
        ->and(array_column($stored()['footer'][1]['links'], 'key'))->toBe(['news'])
        ->and(Page::query()->where('slug', 'navigation')->first()->meta['other'])->toBe(1);

    $migration()->down();
    expect(array_map(fn (array $l) => $l['key'] ?? $l['label_ar'], $stored()['header']))->toBe(['about', 'startups', 'media', 'رابط خاص'])
        ->and(array_column($stored()['footer'][0]['links'], 'key'))->toBe(['aboutUs']);

    // a full header, or one that already points to the page, is left alone
    $page = Page::query()->where('slug', 'navigation')->first();
    $meta = $page->meta;
    $meta['nav']['header'] = array_map(fn (int $i): array => ['label_ar' => "رابط {$i}", 'to' => "/p{$i}"], range(1, 8));
    $meta['nav']['footer'][0]['links'][] = ['label_ar' => 'مشاريع المجموعة', 'to' => '/portfolio'];
    $page->forceFill(['meta' => $meta])->save();
    $migration()->up();
    expect($stored()['header'])->toHaveCount(8)->and($stored()['footer'][0]['links'])->toHaveCount(2);
});
