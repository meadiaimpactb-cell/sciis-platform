<?php

declare(strict_types=1);

use App\Models\Page;
use Database\Seeders\LegalPagesSeeder;
use Database\Seeders\PublicPagesContentSeeder;

/**
 * CMS — editable marketing copy of the public pages (pages.meta.sections), seeded from the web i18n texts.
 */
beforeEach(function (): void {
    $this->seed([LegalPagesSeeder::class, PublicPagesContentSeeder::class]);
    $this->admin = $this->staff('super_admin');
});

it('serves the seeded sections of every public page', function (): void {
    foreach (['home', 'about', 'impact-investing', 'for-investors', 'for-entrepreneurs'] as $slug) {
        $res = $this->getJson("/api/v1/public/pages/{$slug}")->assertOk();
        expect($res->json('data.meta.sections'))->toBeArray()->not->toBeEmpty();
    }

    $home = $this->getJson('/api/v1/public/pages/home')->assertOk();
    expect($home->json('data.meta.sections.hero_badge.ar'))->toBe('المنصة الوطنية للاستثمار الاجتماعي')
        ->and($home->json('data.meta.sections.hero_badge.en'))->toBe("Saudi Arabia's national impact-investing platform")
        ->and($home->json('data.meta.sections.how_steps_list.ar'))->toHaveCount(5)
        ->and($home->json('data.meta.sections.benefits_list.en'))->toHaveCount(6)
        ->and($home->json('data.meta.hero_images'))->toBe([]);

    $ent = $this->getJson('/api/v1/public/pages/for-entrepreneurs')->assertOk();
    expect($ent->json('data.meta.sections.documents.ar.0.required'))->toBeTrue()
        ->and($ent->json('data.meta.sections.stages.en.0.sla'))->toBe('Within 5 working days');
});

it('re-seeding never overwrites admin edits and preserves hero images', function (): void {
    $home = Page::query()->where('slug', 'home')->firstOrFail();
    $meta = $home->meta;
    $meta['sections']['headline']['ar'] = 'عنوان معدّل';
    unset($meta['sections']['headline_lead']);
    $meta['hero_images'] = [['url' => '/storage/a.webp']];
    $home->forceFill(['meta' => $meta])->save();

    $this->seed(PublicPagesContentSeeder::class);

    $fresh = Page::query()->where('slug', 'home')->firstOrFail()->meta;
    expect($fresh['sections']['headline']['ar'])->toBe('عنوان معدّل')
        ->and($fresh['sections']['headline_lead']['ar'])->not->toBeEmpty()
        ->and($fresh['hero_images'])->toBe([['url' => '/storage/a.webp']]);
});

it('lets staff save sections via PATCH while keeping hero images', function (): void {
    $home = Page::query()->where('slug', 'home')->firstOrFail();
    $images = [['url' => '/storage/content/h.webp', 'path' => 'content/h.webp', 'alt_ar' => 'صورة', 'alt_en' => null, 'width' => 1600, 'height' => 1200]];
    $this->actingAs($this->admin)->patchJson("/api/v1/admin/content/pages/{$home->id}", ['meta' => ['hero_images' => $images]])->assertOk();

    $sections = $home->fresh()->meta['sections'];
    $sections['headline'] = ['ar' => 'عنوان جديد', 'en' => 'New title'];
    $sections['benefits_list'] = ['ar' => ['ميزة 1', 'ميزة 2'], 'en' => ['Benefit 1', 'Benefit 2']];

    // sections-only payload: hero_images must survive (server merges top-level meta keys)
    $this->actingAs($this->admin)->patchJson("/api/v1/admin/content/pages/{$home->id}", ['meta' => ['sections' => $sections]])
        ->assertOk()
        ->assertJsonPath('data.meta.sections.headline.en', 'New title')
        ->assertJsonPath('data.meta.hero_images.0.alt_ar', 'صورة');

    $public = $this->getJson('/api/v1/public/pages/home')->assertOk();
    expect($public->json('data.meta.sections.headline.ar'))->toBe('عنوان جديد')
        ->and($public->json('data.meta.sections.benefits_list.en'))->toBe(['Benefit 1', 'Benefit 2'])
        ->and($public->json('data.meta.hero_images.0.url'))->toBe('/storage/content/h.webp');

    // and a hero-images-only payload keeps the sections
    $this->actingAs($this->admin)->patchJson("/api/v1/admin/content/pages/{$home->id}", ['meta' => ['hero_images' => []]])->assertOk();
    expect($home->fresh()->meta['sections']['headline']['en'])->toBe('New title');
});

it('validates section shapes and limits', function (): void {
    $page = Page::query()->where('slug', 'about')->firstOrFail();
    $patch = fn (array $sections) => $this->actingAs($this->admin)->patchJson("/api/v1/admin/content/pages/{$page->id}", ['meta' => ['sections' => $sections]]);

    $patch(['lead' => ['ar' => str_repeat('أ', 2001)]])->assertUnprocessable()->assertJsonValidationErrors(['meta.sections']);
    $patch(['goals' => ['ar' => array_fill(0, 21, 'هدف')]])->assertUnprocessable()->assertJsonValidationErrors(['meta.sections']);
    $patch(['goals' => ['fr' => 'x']])->assertUnprocessable()->assertJsonValidationErrors(['meta.sections']);
    $patch(['Bad Key' => ['ar' => 'x']])->assertUnprocessable()->assertJsonValidationErrors(['meta.sections']);
    $patch(['why' => ['ar' => [['title' => ['nested' => 'no']]]]])->assertUnprocessable()->assertJsonValidationErrors(['meta.sections']);
    $patch(['why' => ['ar' => [['title' => str_repeat('a', 2001), 'text' => 'ok']]]])->assertUnprocessable()->assertJsonValidationErrors(['meta.sections']);

    $patch([
        'lead' => ['ar' => str_repeat('أ', 2000), 'en' => 'Lead'],
        'goals' => ['ar' => array_fill(0, 20, 'هدف'), 'en' => []],
        'why' => ['ar' => [['title' => 'ع', 'text' => 'ن', 'required' => true]], 'en' => null],
    ])->assertOk()->assertJsonPath('data.meta.sections.goals.ar.19', 'هدف');
});

it('keeps a section the council emptied as empty, in the languages named', function (): void {
    $home = Page::query()->where('slug', 'home')->firstOrFail();
    $patch = fn (array $sections) => $this->actingAs($this->admin)->patchJson("/api/v1/admin/content/pages/{$home->id}", ['meta' => ['sections' => $sections]]);

    // an empty string reaches the server as null, which means "the platform's own wording": the emptied languages are named
    $patch([
        'hero_facts' => ['ar' => null, 'en' => null, 'off' => ['ar', 'en']],
        'headline_lead' => ['ar' => '', 'en' => 'Lead', 'off' => ['ar']],
    ])->assertOk();

    $public = $this->getJson('/api/v1/public/pages/home')->assertOk();
    expect($public->json('data.meta.sections.hero_facts'))->toBe(['ar' => null, 'en' => null, 'off' => ['ar', 'en']])
        ->and($public->json('data.meta.sections.headline_lead'))->toBe(['ar' => null, 'en' => 'Lead', 'off' => ['ar']]);

    $patch(['hero_facts' => ['off' => ['fr']]])->assertUnprocessable()->assertJsonValidationErrors(['meta.sections']);
    $patch(['hero_facts' => ['off' => ['ar', 'ar']]])->assertUnprocessable()->assertJsonValidationErrors(['meta.sections']);
    $patch(['hero_facts' => ['off' => 'ar']])->assertUnprocessable()->assertJsonValidationErrors(['meta.sections']);
    $patch(['hero_facts' => ['off' => ['ar' => true]]])->assertUnprocessable()->assertJsonValidationErrors(['meta.sections']);
});

it('forbids non-staff users from editing page sections', function (): void {
    $page = Page::query()->where('slug', 'home')->firstOrFail();
    $payload = ['meta' => ['sections' => ['headline' => ['ar' => 'اختراق']]]];

    $this->actingAs($this->approvedInvestor())->patchJson("/api/v1/admin/content/pages/{$page->id}", $payload)->assertForbidden();
    $this->actingAs($this->entrepreneur())->patchJson("/api/v1/admin/content/pages/{$page->id}", $payload)->assertForbidden();

    expect($page->fresh()->meta['sections']['headline']['ar'])->not->toBe('اختراق');
});

it('refreshes the default page headers without touching edited copy', function (): void {
    $migration = require database_path('migrations/2026_10_27_000001_refresh_default_page_headers.php');
    $about = Page::query()->where('slug', 'about')->firstOrFail();
    $meta = $about->meta;
    $meta['sections']['title'] = ['ar' => 'عن المجلس السعودي للمستثمرين الاجتماعيين', 'en' => 'Edited by the team'];
    $about->forceFill(['meta' => $meta])->save();

    $migration->up();
    $sections = $about->fresh()->meta['sections'];
    expect($sections['title']['ar'])->toBe('نجمع المستثمرين حول أثرٍ يُقاس')
        ->and($sections['title']['en'])->toBe('Edited by the team');

    $migration->down();
    expect($about->fresh()->meta['sections']['title']['ar'])->toBe('عن المجلس السعودي للمستثمرين الاجتماعيين');
});

it('lets staff edit the site menus and serves them publicly', function (): void {
    $nav = [
        'header' => [
            ['key' => 'about', 'label_ar' => 'من نحن', 'label_en' => 'Who we are', 'to' => '/about', 'visible' => true],
            ['label_ar' => 'رؤية 2030', 'label_en' => null, 'to' => 'https://www.vision2030.gov.sa', 'visible' => true],
            ['key' => 'tools', 'label_ar' => 'أدوات', 'to' => '/tools', 'visible' => false],
        ],
        'footer' => [
            ['key' => 'g_about', 'title_ar' => 'عن المجلس', 'title_en' => 'About', 'visible' => true, 'links' => [
                ['key' => 'faq', 'label_ar' => 'الأسئلة', 'to' => '/faq', 'visible' => true],
                ['label_ar' => 'راسلنا', 'to' => 'mailto:info@sciis.sa', 'visible' => true],
            ]],
        ],
    ];

    $this->actingAs($this->admin)->postJson('/api/v1/admin/content/pages', [
        'slug' => 'navigation', 'title_ar' => 'قوائم الموقع', 'is_published' => true, 'meta' => ['nav' => $nav],
    ])->assertCreated();

    $public = $this->getJson('/api/v1/public/pages/navigation')->assertOk();
    expect($public->json('data.meta.nav.header.0.label_ar'))->toBe('من نحن')
        ->and($public->json('data.meta.nav.header.1.to'))->toBe('https://www.vision2030.gov.sa')
        ->and($public->json('data.meta.nav.header.2.visible'))->toBeFalse()
        ->and($public->json('data.meta.nav.footer.0.links.1.to'))->toBe('mailto:info@sciis.sa');
});

it('rejects unsafe or incomplete site-menu links', function (): void {
    $page = Page::query()->where('slug', 'about')->firstOrFail();
    $patch = fn (array $nav) => $this->actingAs($this->admin)->patchJson("/api/v1/admin/content/pages/{$page->id}", ['meta' => ['nav' => $nav]]);
    $link = fn (string $to, array $extra = []) => ['header' => [['label_ar' => 'رابط', 'to' => $to] + $extra]];

    foreach (['javascript:alert(1)', '//evil.example', 'http://insecure.example', 'about', '/a b'] as $bad) {
        $patch($link($bad))->assertUnprocessable()->assertJsonValidationErrors(['meta.nav.header.0.to']);
    }
    $patch(['header' => [['label_ar' => '', 'to' => '/about']]])->assertUnprocessable()->assertJsonValidationErrors(['meta.nav.header.0.label_ar']);
    $patch(['header' => array_fill(0, 9, ['label_ar' => 'رابط', 'to' => '/about'])])->assertUnprocessable()->assertJsonValidationErrors(['meta.nav.header']);
    $patch(['footer' => [['title_ar' => 'مجموعة', 'links' => []]]])->assertUnprocessable()->assertJsonValidationErrors(['meta.nav.footer.0.links']);

    $patch($link('/auth/register?type=investor_individual'))->assertOk();
});

it('stores platform text overrides and validates their keys', function (): void {
    $texts = [
        ['key' => 'landing.footer.statement', 'ar' => 'معًا نصنع الأثر', 'en' => 'Together we make impact'],
        ['key' => 'nav.login', 'ar' => 'دخول', 'en' => null],
        ['key' => 'common.days', 'ar' => 'يوم | يوم واحد | يومان | {n} أيام | {n} يومًا', 'plural' => true],
    ];
    $this->actingAs($this->admin)->postJson('/api/v1/admin/content/pages', [
        'slug' => 'ui-texts', 'title_ar' => 'نصوص المنصة', 'is_published' => true, 'meta' => ['texts' => $texts],
    ])->assertCreated();

    $public = $this->getJson('/api/v1/public/pages/ui-texts')->assertOk();
    expect(collect($public->json('data.meta.texts'))->pluck('ar', 'key')->all())
        ->toMatchArray(['landing.footer.statement' => 'معًا نصنع الأثر', 'nav.login' => 'دخول'])
        ->and(collect($public->json('data.meta.texts'))->firstWhere('key', 'common.days')['plural'])->toBeTrue();

    $page = Page::query()->where('slug', 'ui-texts')->firstOrFail();
    $patch = fn (array $t) => $this->actingAs($this->admin)->patchJson("/api/v1/admin/content/pages/{$page->id}", ['meta' => ['texts' => $t]]);
    $patch([['key' => 'nav..login', 'ar' => 'x']])->assertUnprocessable()->assertJsonValidationErrors(['meta.texts.0.key']);
    $patch([['key' => 'nav.login <b>', 'ar' => 'x']])->assertUnprocessable()->assertJsonValidationErrors(['meta.texts.0.key']);
    $patch([['key' => 'nav.login', 'ar' => 'a'], ['key' => 'nav.login', 'ar' => 'b']])->assertUnprocessable()->assertJsonValidationErrors(['meta.texts.0.key']);
    $patch([['key' => 'nav.login', 'ar' => str_repeat('أ', 5001)]])->assertUnprocessable()->assertJsonValidationErrors(['meta.texts.0.ar']);

    // a text the council emptied: no wording of its own, and the languages in which it shows nothing
    $patch([['key' => 'landing.hero.disclaimer', 'ar' => null, 'en' => null, 'off' => ['ar', 'en']], ['key' => 'nav.login', 'ar' => 'دخول']])->assertOk();
    expect(collect($this->getJson('/api/v1/public/pages/ui-texts')->json('data.meta.texts'))->firstWhere('key', 'landing.hero.disclaimer')['off'])->toBe(['ar', 'en']);
    $patch([['key' => 'nav.login', 'off' => ['fr']]])->assertUnprocessable()->assertJsonValidationErrors(['meta.texts.0.off.0']);
    $patch([['key' => 'nav.login', 'off' => ['ar', 'ar']]])->assertUnprocessable()->assertJsonValidationErrors(['meta.texts.0.off.0']);
    $patch([['key' => 'nav.login', 'off' => 'ar']])->assertUnprocessable()->assertJsonValidationErrors(['meta.texts.0.off']);
    $this->actingAs($this->approvedInvestor())->patchJson("/api/v1/admin/content/pages/{$page->id}", ['meta' => ['texts' => []]])->assertForbidden();
});

it('stores the buttons the council switched off and hands them to the site', function (): void {
    $id = $this->actingAs($this->admin)->postJson('/api/v1/admin/content/pages', [
        'slug' => 'site-buttons', 'title_ar' => 'الأزرار', 'is_published' => true, 'meta' => ['buttons' => ['hidden' => ['for-startups.browse', 'home.all_startups']]],
    ])->assertCreated()->json('data.id');
    $this->getJson('/api/v1/public/pages/site-buttons')->assertOk()->assertJsonPath('data.meta.buttons.hidden', ['for-startups.browse', 'home.all_startups']);

    $before = $this->getJson('/api/v1/public/content-version')->json('data.version');
    $patch = fn (array $b) => $this->actingAs($this->admin)->patchJson("/api/v1/admin/content/pages/{$id}", ['meta' => ['buttons' => $b]]);
    $this->travel(5)->seconds();
    $patch(['hidden' => []])->assertOk();
    $this->getJson('/api/v1/public/pages/site-buttons')->assertJsonPath('data.meta.buttons.hidden', []);
    // the stored pages of the site learn that something changed
    expect($this->getJson('/api/v1/public/content-version')->json('data.version'))->not->toBe($before);

    $patch(['hidden' => ['<script>']])->assertUnprocessable()->assertJsonValidationErrors(['meta.buttons.hidden.0']);
    $patch(['hidden' => ['home.join', 'home.join']])->assertUnprocessable();
    $patch(['other' => []])->assertUnprocessable();
    $this->actingAs($this->approvedInvestor())->patchJson("/api/v1/admin/content/pages/{$id}", ['meta' => ['buttons' => ['hidden' => []]]])->assertForbidden();
});

it('keeps the look of the join window, card by card in the order chosen', function (): void {
    // the page is there from the start and empty, so the site asks for it without an error
    $page = Page::query()->where('slug', 'join-window')->firstOrFail();
    $this->getJson('/api/v1/public/pages/join-window')->assertOk()->assertJsonMissingPath('data.meta.window');

    $colors = ['header' => '#24306C', 'body' => null, 'card' => '#ffffff', 'footer' => '#EEF1F8', 'accent' => null];
    $window = ['colors' => $colors, 'cards' => [
        ['key' => 'owner', 'icon' => 'building', 'color' => '#E3F1F0'], ['key' => 'investor'], ['key' => 'startup', 'icon' => 'none', 'color' => null],
    ], 'intro' => false];
    $patch = fn (array $w) => $this->actingAs($this->admin)->patchJson("/api/v1/admin/content/pages/{$page->id}", ['meta' => ['window' => $w]]);
    $before = $this->getJson('/api/v1/public/content-version')->json('data.version');
    $this->travel(5)->seconds();
    $patch($window)->assertOk();

    $shown = $this->getJson('/api/v1/public/pages/join-window')->assertOk()->json('data.meta.window');
    expect(array_column($shown['cards'], 'key'))->toBe(['owner', 'investor', 'startup'])
        ->and($shown['cards'][0])->toEqual($window['cards'][0])
        ->and($shown['colors'])->toEqual($colors)
        ->and($shown['intro'])->toBeFalse()
        ->and($this->getJson('/api/v1/public/content-version')->json('data.version'))->not->toBe($before);

    // only a plain colour number: it ends up in the style of a public page
    foreach (['red', '#fff', '#24306C;background:url(//x)', 'url(//x)', '24306C'] as $bad) {
        $patch(['colors' => ['header' => $bad]])->assertUnprocessable()->assertJsonValidationErrors(['meta.window.colors.header']);
    }
    $patch(['colors' => ['page' => '#24306C']])->assertUnprocessable();
    $patch(['cards' => [['key' => 'visitor']]])->assertUnprocessable();
    $patch(['cards' => [['key' => 'owner'], ['key' => 'owner']]])->assertUnprocessable();
    $patch(['cards' => [['key' => 'owner', 'icon' => '<svg>']]])->assertUnprocessable();
    $patch(['script' => 'x'])->assertUnprocessable();
    $this->actingAs($this->approvedInvestor())->patchJson("/api/v1/admin/content/pages/{$page->id}", ['meta' => ['window' => $window]])->assertForbidden();
});

it('tells apart every save of a page, also those of one same second', function (): void {
    // the join window stores its look, its switches and its words together: three pages within one second
    $this->freezeTime();
    $version = fn (): string => $this->getJson('/api/v1/public/content-version')->json('data.version');
    $save = fn (string $slug, array $meta) => $this->actingAs($this->admin)
        ->patchJson('/api/v1/admin/content/pages/'.Page::query()->where('slug', $slug)->firstOrFail()->id, ['meta' => $meta])->assertOk();
    Page::query()->firstOrCreate(['slug' => 'ui-texts'], ['title_ar' => 'نصوص المنصة', 'title_en' => 'Platform texts', 'is_published' => true]);
    $save('join-window', ['window' => ['intro' => true]]);

    $seen = [$version()];
    $save('join-window', ['window' => ['intro' => false]]);
    $seen[] = $version();
    $save('ui-texts', ['texts' => [['key' => 'join.title', 'ar' => 'اختر صفتك', 'en' => null]]]);
    $seen[] = $version();
    $save('ui-texts', ['texts' => []]);
    $seen[] = $version();

    expect(Page::query()->whereIn('slug', ['join-window', 'ui-texts'])->distinct()->pluck('updated_at'))->toHaveCount(1)
        ->and(array_unique($seen))->toHaveCount(4)
        // nothing changed, nothing to read again
        ->and($version())->toBe($seen[3]);
});

it('keeps how the council arranged the panel menu, for staff only', function (): void {
    // the page is there from the start, and never a public one
    $page = Page::query()->where('slug', 'admin-menu')->firstOrFail();
    $this->getJson('/api/v1/public/pages/admin-menu')->assertNotFound();
    expect($this->actingAs($this->admin)->getJson('/api/v1/me')->assertOk()->json('data'))->toHaveKey('admin_menu', null);

    $menu = [
        'groups' => [['key' => 'operations', 'title_ar' => 'العمل اليومي', 'title_en' => null], ['key' => 'content'], ['key' => 'ours', 'title_ar' => 'قسمنا', 'title_en' => 'Ours']],
        'items' => [
            ['key' => 'memberships', 'group' => 'operations'],
            ['key' => 'opportunities', 'group' => 'operations', 'label_ar' => 'ملفات الفرص', 'hidden' => false],
            ['key' => 'content-news', 'group' => 'ours', 'hidden' => true],
        ],
    ];
    $patch = fn (array $m) => $this->actingAs($this->admin)->patchJson("/api/v1/admin/content/pages/{$page->id}", ['meta' => ['menu' => $m]]);
    $patch($menu)->assertOk();

    $got = $this->actingAs($this->admin)->getJson('/api/v1/me')->assertOk()->json('data.admin_menu');
    expect(array_column($got['groups'], 'key'))->toBe(['operations', 'content', 'ours'])
        ->and($got['groups'][0]['title_ar'])->toBe('العمل اليومي')
        ->and(array_column($got['items'], 'key'))->toBe(['memberships', 'opportunities', 'content-news'])
        ->and(array_column($got['items'], 'group'))->toBe(['operations', 'operations', 'ours'])
        ->and($got['items'][1]['label_ar'])->toBe('ملفات الفرص')
        ->and($got['items'][2]['hidden'])->toBeTrue()
        ->and($page->refresh()->is_published)->toBeFalse();

    $patch(['items' => [['key' => 'users', 'group' => 'platform'], ['key' => 'users', 'group' => 'content']]])->assertUnprocessable();
    $patch(['items' => [['key' => '<b>', 'group' => 'platform']]])->assertUnprocessable();
    $patch(['items' => [['key' => 'users']]])->assertUnprocessable();
    $patch(['items' => [['key' => 'users', 'group' => 'platform', 'to' => 'https://example.com']]])->assertUnprocessable();
    $patch(['groups' => [['key' => 'ours', 'title_ar' => str_repeat('س', 61)]]])->assertUnprocessable();
    $patch(['links' => []])->assertUnprocessable();

    // members never get it, and cannot save it
    $member = $this->approvedInvestor();
    expect($this->actingAs($member)->getJson('/api/v1/me')->assertOk()->json('data'))->not->toHaveKey('admin_menu');
    $this->actingAs($member)->patchJson("/api/v1/admin/content/pages/{$page->id}", ['meta' => ['menu' => $menu]])->assertForbidden();
});
