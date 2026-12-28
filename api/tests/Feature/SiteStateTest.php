<?php

declare(strict_types=1);

use App\Models\Page;
use App\Support\SiteState;
use Illuminate\Support\Facades\File;

/** Static hosting: what the ready-made pages must know before they draw, written again at every save. */
beforeEach(function (): void {
    Page::query()->delete(); // pages the migrations add
    $this->root = storage_path('framework/testing/site-state-'.uniqid());
    File::ensureDirectoryExists($this->root);
    $this->app->usePublicPath($this->root);
    $this->state = fn (): array => json_decode(trim(substr(File::get($this->root.'/site-state.js'), strlen('window.__SITE_STATE=')), ";\n"), true);
});
afterEach(fn () => File::deleteDirectory($this->root));

it('is written again after everything saved in the panel, with the switched-off buttons and the page photos', function (): void {
    File::put($this->root.'/200.html', '<html></html>');
    $admin = $this->staff('super_admin');
    $save = fn (string $method, string $path, array $body = []) => $this->actingAs($admin)->json($method, '/api/v1/admin/'.$path, $body)->assertSuccessful();
    $image = fn (string $name): array => ['url' => "/storage/{$name}.webp", 'path' => "cms/{$name}.webp", 'width' => 640, 'height' => 359];

    $save('POST', 'content/pages', ['slug' => 'site-buttons', 'title_ar' => 'الأزرار', 'is_published' => true, 'meta' => ['buttons' => ['hidden' => ['for-startups.browse']]]]);
    $save('POST', 'content/pages', ['slug' => 'for-startups', 'title_ar' => 'صفحة', 'is_published' => true, 'meta' => ['hero_images' => [$image('a')]]]);
    $save('POST', 'content/pages', ['slug' => 'draft', 'title_ar' => 'مسودة', 'is_published' => false, 'meta' => ['hero_images' => [$image('secret')]]]);
    $first = ($this->state)();
    expect($first['v'])->toMatch('/^[0-9a-f]{16}$/')
        // «الملف التعريفي» of the header stays off while no file is kept (ProfileFileTest)
        ->and($first['hidden'])->toBe(['for-startups.browse', 'header.profile'])
        ->and($first['photos'])->toEqual(['for-startups' => ['url' => '/storage/a.webp', 'width' => 640, 'height' => 359, 'alt_ar' => null, 'alt_en' => null]]);

    // any other content moves the version too, so open pages know to read again
    $save('POST', 'content/faqs', ['slug' => 'q1', 'title_ar' => 'سؤال', 'body_ar' => 'جواب', 'is_published' => true]);
    expect(($this->state)()['v'])->not->toBe($first['v']);

    $id = Page::query()->where('slug', 'for-startups')->value('id');
    $save('PATCH', "content/pages/{$id}", ['meta' => ['hero_images' => []]]);
    expect(($this->state)()['photos'])->toBe(['for-startups' => null]);
});

it('leaves broken button names out and never fails a save', function (): void {
    Page::query()->create(['slug' => 'site-buttons', 'title_ar' => 'الأزرار', 'is_published' => true, 'meta' => ['buttons' => ['hidden' => ['a.b', 'x"]{}']]]]);
    Page::query()->create(['slug' => 'about', 'title_ar' => 'من نحن', 'is_published' => true, 'meta' => []]);
    // the photo frame is the one the site starts with until the council chooses (PhotoFramesTest)
    expect(SiteState::data())->toBe(['hidden' => ['a.b', 'header.profile'], 'photos' => ['about' => null], 'frame' => ['style' => 'logo', 'cards' => true, 'motion' => true]]);
});

it('makes the file for the first visitor after a publish, and writes nothing where there is no static site', function (): void {
    $this->get('/site-state.js')->assertOk()->assertSee('window.__SITE_STATE=', false);
    expect(is_file($this->root.'/site-state.js'))->toBeFalse();

    File::put($this->root.'/200.html', '<html></html>');
    $this->get('/site-state.js')->assertOk();
    expect(($this->state)())->toMatchArray(['hidden' => ['header.profile'], 'photos' => []]);
});
