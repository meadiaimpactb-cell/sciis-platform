<?php

declare(strict_types=1);

use App\Models\Page;
use App\Support\PhotoFrames;
use App\Support\SiteState;
use Illuminate\Support\Facades\File;

/** «براويز الصور»: the frame the council chose for the site's photographs, and how it reaches a visitor's page. */
beforeEach(function (): void {
    Page::query()->delete(); // pages the migrations add
});

it('starts with the frame taken from the mark, on section photographs and on cards', function (): void {
    expect(PhotoFrames::settings())->toBe(['style' => 'logo', 'cards' => true, 'motion' => true])
        ->and(SiteState::data()['frame'])->toBe(['style' => 'logo', 'cards' => true, 'motion' => true]);

    $page = PhotoFrames::page();
    expect($page->is_published)->toBeTrue()
        ->and($page->meta['frame'])->toBe(PhotoFrames::DEFAULTS)
        // the page holds a choice, not a photograph
        ->and(SiteState::data()['photos'])->toBe([]);
});

it('lets the council choose another frame, and the choice reaches the visitor with the next page', function (): void {
    $root = storage_path('framework/testing/frames-'.uniqid());
    File::ensureDirectoryExists($root);
    File::put($root.'/200.html', '<html></html>');
    $this->app->usePublicPath($root);
    $state = fn (): array => json_decode(trim(substr(File::get($root.'/site-state.js'), strlen('window.__SITE_STATE=')), ";\n"), true);
    $admin = $this->staff('super_admin');
    $page = PhotoFrames::page();

    $this->actingAs($admin)->patchJson("/api/v1/admin/content/pages/{$page->id}", ['meta' => ['frame' => ['style' => 'corners', 'cards' => false, 'motion' => false]]])->assertOk();
    $first = $state();
    expect($first['frame'])->toBe(['style' => 'corners', 'cards' => false, 'motion' => false]);
    $this->getJson('/api/v1/public/pages/photo-frames')->assertOk()->assertJsonPath('data.meta.frame.style', 'corners')->assertJsonPath('data.meta.frame.cards', false);

    // no frames at all is a choice too, and open pages hear of it
    $this->actingAs($admin)->patchJson("/api/v1/admin/content/pages/{$page->id}", ['meta' => ['frame' => ['style' => 'none', 'cards' => true, 'motion' => true]]])->assertOk();
    expect($state()['frame']['style'])->toBe('none')
        ->and($state()['v'])->not->toBe($first['v']);

    File::deleteDirectory($root);
});

it('reads only what it knows, whatever was stored', function (): void {
    $page = PhotoFrames::page();
    $page->forceFill(['meta' => ['frame' => ['style' => '"><script>', 'cards' => 'yes', 'motion' => null, 'extra' => 1]]])->save();
    expect(PhotoFrames::settings())->toBe(['style' => 'logo', 'cards' => true, 'motion' => true]);

    $page->forceFill(['meta' => ['frame' => ['style' => 'line', 'cards' => false]]])->save();
    expect(PhotoFrames::settings())->toBe(['style' => 'line', 'cards' => false, 'motion' => true]);

    // a page taken off the site leaves the frame the site starts with
    $page->forceFill(['is_published' => false])->save();
    expect(PhotoFrames::settings())->toBe(PhotoFrames::DEFAULTS)
        ->and(SiteState::data()['frame'])->toBe(PhotoFrames::DEFAULTS);
});

it('is changed only by someone who manages the settings, and only to a frame the site knows', function (): void {
    $page = PhotoFrames::page();
    $this->actingAs($this->staff('super_admin'))->patchJson("/api/v1/admin/content/pages/{$page->id}", ['meta' => ['frame' => ['style' => 'gold']]])->assertUnprocessable();
    $this->actingAs($this->staff('membership_officer'))->patchJson("/api/v1/admin/content/pages/{$page->id}", ['meta' => ['frame' => ['style' => 'none']]])->assertForbidden();
    expect(PhotoFrames::settings()['style'])->toBe('logo');
});
