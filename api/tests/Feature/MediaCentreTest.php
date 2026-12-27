<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\NewsPost;
use App\Models\Page;

/** Media centre: news and events written in admin → content, and what visitors see of them. */
beforeEach(function (): void {
    config(['sciis.features.english' => true]);
    $this->withHeader('Accept-Language', 'ar');
    $this->admin = $this->staff('super_admin');
    $this->image = fn (string $n): array => ['url' => "/storage/content/{$n}.webp", 'path' => "content/{$n}.webp", 'alt_ar' => "صورة {$n}", 'width' => 1200, 'height' => 800];
});

it('publishes an article with its summary, category, author, date and photo album', function (): void {
    $this->actingAs($this->admin)->postJson('/api/v1/admin/content/news', [
        'title_ar' => 'افتتاح المقر', 'title_en' => 'Office opening', 'summary_ar' => 'ملخص', 'summary_en' => 'Summary', 'category_ar' => 'بيانات', 'body_ar' => 'نص',
        'is_published' => true, 'published_at' => '2026-01-05T09:00:00+03:00', 'author_name' => 'كاتب تجريبي',
        'meta' => ['cover' => ($this->image)('a'), 'gallery' => [($this->image)('b'), ($this->image)('c')]],
    ])->assertCreated();

    $this->getJson('/api/v1/public/news/office-opening')->assertOk()
        ->assertJsonPath('data.summary', 'ملخص')->assertJsonPath('data.category', 'بيانات')->assertJsonPath('data.author.name', 'كاتب تجريبي')
        ->assertJsonPath('data.meta.gallery.1.url', '/storage/content/c.webp')->assertJsonPath('data.display.date', true)
        ->assertJsonMissingPath('data.meta.display');
    expect($this->getJson('/api/v1/public/news/office-opening')->json('data.published_at'))->toStartWith('2026-01-05');
    $this->getJson('/api/v1/public/news/office-opening', ['Accept-Language' => 'en'])->assertJsonPath('data.summary', 'Summary');
});

it('leaves every hidden part of an article out of the public answer, for staff too, and keeps it in the form', function (): void {
    $id = $this->actingAs($this->admin)->postJson('/api/v1/admin/content/news', [
        'title_ar' => 'خبر', 'title_en' => 'Hidden parts', 'summary_ar' => 'ملخص', 'category_ar' => 'فئة', 'is_published' => true, 'author_name' => 'كاتب مخفي',
        'meta' => ['cover' => ($this->image)('a'), 'gallery' => [($this->image)('b')], 'display' => ['cover' => false, 'date' => false, 'author' => false, 'category' => false, 'summary' => false, 'gallery' => false]],
    ])->assertCreated()->assertJsonPath('data.author_name', 'كاتب مخفي')->json('data.id');

    $res = $this->getJson('/api/v1/public/news/hidden-parts')->assertOk();
    foreach (['published_at', 'updated_at', 'author', 'category', 'summary'] as $part) {
        expect($res->json("data.{$part}"))->toBeNull();
    }
    expect($res->json('data.meta'))->not->toHaveKeys(['cover'])->not->toHaveKeys(['gallery'])
        ->and($res->getContent())->not->toContain('content/a.webp')->not->toContain('author_name');

    // one part switched back on; the album is not touched by an edit that does not mention it
    $this->patchJson("/api/v1/admin/content/news/{$id}", ['meta' => ['display' => ['author' => true]]])->assertOk()->assertJsonPath('data.meta.gallery.0.path', 'content/b.webp');
    $this->getJson('/api/v1/public/news/hidden-parts')->assertJsonPath('data.author.name', 'كاتب مخفي')->assertJsonPath('data.meta.gallery.0.path', 'content/b.webp');
});

it('hides the date, the place and the registration of an event', function (): void {
    $this->actingAs($this->admin)->postJson('/api/v1/admin/content/events', [
        'title_ar' => 'لقاء', 'title_en' => 'Quiet meetup', 'is_published' => true, 'starts_at' => now()->addWeek()->toIso8601String(), 'location' => 'الرياض', 'location_en' => 'Riyadh',
        'location_url' => 'https://maps.example.com/x', 'registration_url' => 'https://example.com/r', 'author_name' => 'كاتب الفعالية',
        'meta' => ['display' => ['date' => false, 'location' => false, 'registration' => false]],
    ])->assertCreated()->assertJsonPath('data.location_en', 'Riyadh');

    $this->getJson('/api/v1/public/events/quiet-meetup')->assertOk()
        ->assertJsonPath('data.starts_at', null)->assertJsonPath('data.location', null)->assertJsonPath('data.location_url', null)->assertJsonPath('data.registration_url', null)
        ->assertJsonPath('data.is_past', false)->assertJsonPath('data.author.name', 'كاتب الفعالية');
    $this->get('/api/v1/public/events/quiet-meetup/calendar.ics')->assertNotFound();

    Event::query()->where('slug', 'quiet-meetup')->firstOrFail()->update(['meta' => []]);
    $this->getJson('/api/v1/public/events/quiet-meetup', ['Accept-Language' => 'en'])->assertJsonPath('data.location', 'Riyadh');
    $this->get('/api/v1/public/events/quiet-meetup/calendar.ics')->assertOk();
});

it('dates an article when it is published, and holds a later one until its time', function (): void {
    $id = $this->actingAs($this->admin)->postJson('/api/v1/admin/content/news', ['title_ar' => 'مسودة', 'title_en' => 'Draft one', 'is_published' => false])
        ->assertCreated()->assertJsonPath('data.published_at', null)->json('data.id');
    $this->patchJson("/api/v1/admin/content/news/{$id}", ['is_published' => true])->assertOk();
    expect(NewsPost::query()->findOrFail($id)->published_at)->not->toBeNull();

    $this->postJson('/api/v1/admin/content/news', ['title_ar' => 'مجدول', 'title_en' => 'Later on', 'is_published' => true, 'published_at' => now()->addDay()->toIso8601String()])->assertCreated();
    $this->getJson('/api/v1/public/news/later-on')->assertNotFound();
    $before = $this->getJson('/api/v1/public/content-version')->json('data.version');
    $this->travel(25)->hours();
    $this->getJson('/api/v1/public/news/later-on')->assertOk();
    expect($this->getJson('/api/v1/public/content-version')->json('data.version'))->not->toBe($before);
});

it('lists news for the admin with counts, search and states, and shows a pinned article first', function (): void {
    foreach ([['قديم مثبت', 'Old pinned', true, '2025-01-01'], ['حديث', 'Recent', false, '2026-01-01']] as [$ar, $en, $pin, $at]) {
        $this->actingAs($this->admin)->postJson('/api/v1/admin/content/news', ['title_ar' => $ar, 'title_en' => $en, 'is_pinned' => $pin, 'is_published' => true, 'published_at' => $at, 'category_ar' => 'بيانات', 'author_name' => 'كاتب تجريبي'])->assertCreated();
    }
    $this->postJson('/api/v1/admin/content/news', ['title_ar' => 'لم ينشر'])->assertCreated();

    $this->getJson('/api/v1/admin/content/news?state=draft')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title_ar', 'لم ينشر')
        ->assertJsonPath('meta.counts.draft', 1)->assertJsonPath('meta.categories.0.ar', 'بيانات');
    $all = $this->getJson('/api/v1/admin/content/news?q=مثبت')->assertJsonPath('meta.total', 1);
    expect(collect($all->json('meta.authors'))->pluck('name'))->toContain('كاتب تجريبي');
    $this->getJson('/api/v1/public/news')->assertJsonPath('data.0.slug', 'old-pinned');
});

it('deletes articles, and keeps an event people registered for', function (): void {
    $post = NewsPost::query()->create(['slug' => 'gone', 'title_ar' => 'خبر']);
    $this->actingAs($this->admin)->deleteJson("/api/v1/admin/content/news/{$post->id}")->assertOk();
    expect(NewsPost::query()->find($post->id))->toBeNull();

    $event = Event::query()->create(['slug' => 'meetup', 'title_ar' => 'لقاء', 'starts_at' => now()->addWeek()]);
    $registration = EventRegistration::query()->create(['event_id' => $event->id, 'name' => 'زائر', 'email' => 'visitor@example.test', 'status' => 'registered']);
    $this->deleteJson("/api/v1/admin/content/events/{$event->id}")->assertUnprocessable()->assertJsonValidationErrors(['event']);
    $registration->delete();
    $this->deleteJson("/api/v1/admin/content/events/{$event->id}")->assertOk();
});

it('refuses unknown switches and albums over the limit', function (): void {
    $this->actingAs($this->admin)->postJson('/api/v1/admin/content/news', ['title_ar' => 'خبر', 'meta' => ['display' => ['nothing' => true]]])->assertJsonValidationErrors(['meta.display']);
    $this->postJson('/api/v1/admin/content/news', ['title_ar' => 'خبر', 'meta' => ['gallery' => array_fill(0, 21, ($this->image)('a'))]])->assertJsonValidationErrors(['meta.gallery']);
});

it('shows articles and dated items as one list: pinned first, then the newest, without drafts or members-only ones', function (): void {
    $post = fn (string $type, string $slug, array $over = []) => $this->actingAs($this->admin)->postJson("/api/v1/admin/content/{$type}", $over + ['title_ar' => $slug, 'slug' => $slug, 'is_published' => true, 'starts_at' => now()->addMonth()->toIso8601String()])->assertCreated();
    $post('news', 'older', ['published_at' => '2026-01-01', 'category_ar' => 'بيانات']);
    $post('events', 'meetup', ['published_at' => '2026-01-02', 'category_ar' => 'ملتقى']);
    $post('news', 'newest', ['published_at' => '2026-01-03']);
    $post('events', 'pinned-event', ['published_at' => '2025-01-01', 'is_pinned' => true]);
    $post('events', 'closed', ['published_at' => '2026-01-04', 'audience' => 'members']);
    $post('news', 'draft', ['is_published' => false]);

    $res = $this->getJson('/api/v1/public/media')->assertOk()->assertJsonPath('meta.total', 4);
    expect($res->json('data.*.slug'))->toBe(['pinned-event', 'newest', 'meetup', 'older'])->and($res->json('data.*.kind'))->toBe(['events', 'news', 'events', 'news']);
    expect($this->getJson('/api/v1/public/media?per_page=2&page=2')->json('data.*.slug'))->toBe(['meetup', 'older']);

    $desk = $this->getJson('/api/v1/admin/content/media')->assertOk()->assertJsonPath('meta.total', 6)->assertJsonPath('meta.counts.all', 6)->assertJsonPath('meta.counts.draft', 1);
    expect($desk->json('meta.categories.*.ar'))->toEqualCanonicalizing(['بيانات', 'ملتقى']);
    expect($this->getJson('/api/v1/admin/content/media?q=meet')->json('data.*.slug'))->toBe(['meetup']);
    expect($this->getJson('/api/v1/admin/content/media?state=draft')->json('data.*.slug'))->toBe(['draft']);
});

it('merges news and events in the stored menus and keeps what the council added', function (): void {
    $migration = require database_path('migrations/2026_12_27_100002_merge_media_centre_in_site_menus.php');
    $migration->up(); // without stored menus nothing is written
    expect(Page::query()->where('slug', 'navigation')->exists())->toBeFalse();

    $news = ['to' => '/news', 'key' => 'news'];
    $events = ['to' => '/events', 'key' => 'events'];
    $page = Page::query()->create(['slug' => 'navigation', 'title_ar' => 'القوائم', 'is_published' => true, 'meta' => ['other' => 1, 'nav' => [
        'header' => [['to' => '/about', 'key' => 'about'], ['to' => '/news', 'key' => 'media', 'children' => [$news, $events]]],
        'footer' => [['key' => 'g_media', 'links' => [$news, $events, ['to' => '/stories', 'key' => 'stories']]], ['key' => 'x', 'links' => [['to' => '/events', 'label_ar' => 'لقاءاتنا']]]],
    ]]]);
    $migration->up();
    $migration->up();
    expect($page->refresh()->meta)->toBe(['other' => 1, 'nav' => [
        'header' => [['to' => '/about', 'key' => 'about'], ['to' => '/news', 'key' => 'media']],
        'footer' => [['key' => 'g_media', 'links' => [$news, ['to' => '/stories', 'key' => 'stories']]], ['key' => 'x', 'links' => [['to' => '/news', 'label_ar' => 'لقاءاتنا']]]],
    ]]);

    $page->update(['meta' => ['nav' => ['header' => [['to' => '/news', 'key' => 'media', 'children' => [$news, $events, ['to' => '/stories', 'key' => 'stories']]]], 'footer' => []]]]);
    $migration->up();
    expect($page->refresh()->meta['nav']['header'][0]['children'])->toBe([['to' => '/stories', 'key' => 'stories']]);
});
