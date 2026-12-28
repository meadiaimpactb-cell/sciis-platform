<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\NewsPost;
use App\Models\Page;
use App\Support\ContentVersion;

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

/** Published articles of several companies, newest last. @param list<array<string, mixed>> $rows */
function mediaArticles(array $rows): void
{
    foreach ($rows as $i => $row) {
        NewsPost::query()->create($row + ['slug' => "article-{$i}", 'title_ar' => "خبر {$i}", 'is_published' => true, 'published_at' => now()->subDays(100 - $i)]);
    }
}

it('browses company by company in the order the council chose, newest first inside each', function (): void {
    mediaArticles([
        ['title_ar' => 'حرف قديم', 'author_name' => 'أمد الحِرف'],
        ['title_ar' => 'رحلة', 'author_name' => 'الرحلات المهنية'],
        ['title_ar' => 'زمالة', 'author_name' => 'الزمالات المهنية'],
        ['title_ar' => 'حرف جديد', 'author_name' => 'أمد الحرف'],
        ['title_ar' => 'بيان المجلس', 'author_name' => 'كاتب تجريبي'],
        ['title_ar' => 'مثبت', 'author_name' => 'الرحلات المهنية', 'is_pinned' => true, 'published_at' => now()->subYear()],
    ]);
    $titles = fn (string $query): array => array_column($this->getJson('/api/v1/public/media'.$query)->assertOk()->json('data'), 'title');

    expect($titles('?sort=grouped'))->toBe(['مثبت', 'حرف جديد', 'حرف قديم', 'زمالة', 'رحلة', 'بيان المجلس'])
        ->and($titles(''))->toBe(['مثبت', 'بيان المجلس', 'حرف جديد', 'زمالة', 'رحلة', 'حرف قديم'])
        ->and($titles('?sort=grouped&per_page=4&page=2'))->toBe(['رحلة', 'بيان المجلس'])
        ->and($titles('?sort=grouped&per_page=4&page=9'))->toBe(['رحلة', 'بيان المجلس']);

    $this->getJson('/api/v1/public/media?sort=grouped&publisher=amad-craft')->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.publisher', 'amad-craft')->assertJsonPath('meta.sort', 'grouped')
        ->assertJsonPath('meta.publishers.0', ['key' => 'amad-craft', 'name' => 'أمد الحِرف', 'count' => 2, 'logo' => $this->getJson('/api/v1/public/media')->json('meta.publishers.0.logo')])
        ->assertJsonPath('meta.publishers.3.key', 'council')->assertJsonPath('meta.publishers.3.name', null);
    $this->getJson('/api/v1/public/media?publisher=council')->assertJsonPath('meta.total', 1)->assertJsonPath('meta.sort', 'newest');
    $this->getJson('/api/v1/public/media?publisher=gone&topic=gone')->assertJsonPath('meta.total', 6);

    // the council moves its own news to the top, and names a company nobody listed before
    $items = $this->actingAs($this->admin)->getJson('/api/v1/admin/content/publishers')->assertOk()->assertJsonPath('data.items.0.count', 2)->assertJsonPath('data.others.0.name', 'كاتب تجريبي')->json('data.items');
    $order = [['key' => 'council'], ['name' => 'كاتب تجريبي', 'name_en' => 'Test Author'], $items[2], $items[1], $items[0]];
    $this->putJson('/api/v1/admin/content/publishers', ['items' => $order])->assertOk()->assertJsonPath('data.items.1.key', 'test-author')->assertJsonPath('data.items.1.count', 1);
    expect($titles('?sort=grouped'))->toBe(['مثبت', 'بيان المجلس', 'رحلة', 'زمالة', 'حرف جديد', 'حرف قديم']);
    $this->putJson('/api/v1/admin/content/publishers', ['items' => [$items[0], ['name' => 'أمد الحرف']]])->assertUnprocessable()->assertJsonValidationErrors('items.1.name');
    $this->putJson('/api/v1/admin/content/publishers', ['items' => [['name' => ' ']]])->assertUnprocessable();
    $this->actingAs($this->staff('reviewer'))->putJson('/api/v1/admin/content/publishers', ['items' => $order])->assertForbidden();
});

it('lets the council drag the articles of a company into its own order, which visitors see at once', function (): void {
    mediaArticles([
        ['title_ar' => 'أ', 'author_name' => 'الزمالات المهنية'],
        ['title_ar' => 'ب', 'author_name' => 'الزمالات المهنية', 'is_published' => false],
        ['title_ar' => 'ج', 'author_name' => 'الزمالات المهنية'],
        ['title_ar' => 'د', 'author_name' => 'الزمالات المهنية'],
        ['title_ar' => 'رحلة', 'author_name' => 'الرحلات المهنية'],
    ]);
    $event = Event::query()->create(['slug' => 'meetup', 'title_ar' => 'لقاء', 'starts_at' => now()->addWeek(), 'is_published' => true, 'published_at' => now()->subDay(), 'author_name' => 'الزمالات المهنية']);
    $ref = NewsPost::query()->pluck('id', 'title_ar')->map(fn (int $id): string => "news/{$id}")->all() + ['لقاء' => "events/{$event->id}"];
    $desk = fn (string $query = ''): array => $this->actingAs($this->admin)->getJson('/api/v1/admin/content/media?sort=grouped'.$query)->assertOk()->json();
    $titles = fn (string $query = ''): array => array_column($desk($query)['data'], 'title_ar');
    $public = fn (): array => array_column($this->getJson('/api/v1/public/media?sort=grouped')->json('data'), 'title');
    $move = fn (string $item, array $to) => $this->actingAs($this->admin)->putJson('/api/v1/admin/content/media/order', ['item' => $ref[$item]] + $to);
    $edited = NewsPost::query()->pluck('updated_at', 'id')->all();
    $this->travel(5)->minutes();

    // the visitor's order, each article with its section and place; nothing was moved yet
    expect($titles())->toBe(['لقاء', 'د', 'ج', 'ب', 'أ', 'رحلة']);
    expect($desk()['meta']['sections'])->toBe([
        ['key' => 'professional-fellowships', 'name' => 'الزمالات المهنية', 'total' => 5, 'manual' => false],
        ['key' => 'professional-trips', 'name' => 'الرحلات المهنية', 'total' => 1, 'manual' => false],
    ])->and($desk()['data'][3]['place'])->toBe(4)->and($desk('&state=published')['data'][3])->toMatchArray(['title_ar' => 'أ', 'place' => 4, 'section' => 'professional-fellowships']);

    // dropped where it was: the dates still decide
    $move('ج', ['after' => $ref['د']])->assertOk();
    expect($desk()['meta']['sections'][0]['manual'])->toBeFalse();

    $version = ContentVersion::current();
    $move('أ', ['before' => $ref['لقاء']])->assertOk()->assertJsonPath('data', ['section' => 'professional-fellowships', 'from' => 5, 'place' => 1, 'total' => 5]);
    expect($titles())->toBe(['أ', 'لقاء', 'د', 'ج', 'ب', 'رحلة'])->and($public())->toBe(['أ', 'لقاء', 'د', 'ج', 'رحلة'])->and($desk()['meta']['sections'][0]['manual'])->toBeTrue()
        ->and(ContentVersion::current())->not->toBe($version)->and(NewsPost::query()->pluck('updated_at', 'id')->all())->toEqual($edited);
    $version = ContentVersion::current();
    $move('لقاء', ['after' => $ref['د']])->assertOk();
    expect($public())->toBe(['أ', 'د', 'لقاء', 'ج', 'رحلة'])->and(ContentVersion::current())->not->toBe($version);

    // a typed place counts what the list shows: the third published one, whatever drafts stand between
    $move('أ', ['place' => 3, 'state' => 'published'])->assertOk()->assertJsonPath('data.place', 3)->assertJsonPath('data.total', 4);
    expect($public())->toBe(['د', 'لقاء', 'أ', 'ج', 'رحلة']);
    $move('د', ['place' => 99])->assertOk()->assertJsonPath('data.place', 5);
    expect($titles())->toBe(['لقاء', 'أ', 'ج', 'ب', 'د', 'رحلة'])->and($desk('&q=ج')['data'][0]['place'])->toBe(3);

    // «newest first» on the visitor's page goes on following the dates
    expect($this->getJson('/api/v1/public/media')->json('data.0.title'))->toBe('لقاء')->and($this->getJson('/api/v1/public/media')->json('data.1.title'))->toBe('رحلة');

    // a new article opens its company; editing keeps the place; pinning or another company starts without one
    $this->postJson('/api/v1/admin/content/news', ['title_ar' => 'جديد', 'author_name' => 'الزمالات المهنية', 'is_published' => true, 'sort' => 7])->assertCreated();
    expect(NewsPost::query()->where('title_ar', 'جديد')->value('sort'))->toBe(0);
    $this->patchJson("/api/v1/admin/content/{$ref['أ']}", ['title_ar' => 'أ', 'summary_ar' => 'ملخص', 'author_name' => 'الزمالات المهنية', 'sort' => 0])->assertOk();
    expect($public())->toBe(['جديد', 'لقاء', 'أ', 'ج', 'د', 'رحلة']);
    $this->patchJson("/api/v1/admin/content/{$ref['ج']}", ['is_pinned' => true])->assertOk()->assertJsonPath('data.sort', 0);
    $this->patchJson("/api/v1/admin/content/{$ref['د']}", ['author_name' => 'الرحلات المهنية'])->assertOk()->assertJsonPath('data.sort', 0);
    expect($public())->toBe(['ج', 'جديد', 'لقاء', 'أ', 'رحلة', 'د'])->and($desk()['meta']['sections'][0])->toBe(['key' => 'pinned', 'name' => null, 'total' => 1, 'manual' => false]);

    // back to the newest first, in one company
    $this->deleteJson('/api/v1/admin/content/media/order/professional-fellowships')->assertOk();
    expect($titles())->toBe(['ج', 'جديد', 'لقاء', 'ب', 'أ', 'رحلة', 'د']);

    $move('أ', ['after' => $ref['رحلة']])->assertUnprocessable()->assertJsonValidationErrors('item');
    $move('أ', [])->assertUnprocessable();
    $move('أ', ['after' => $ref['لقاء'], 'place' => 1])->assertUnprocessable();
    $this->putJson('/api/v1/admin/content/media/order', ['item' => 'news/999999', 'place' => 1])->assertNotFound();
    $this->putJson('/api/v1/admin/content/media/order', ['item' => 'pages/1', 'place' => 1])->assertUnprocessable();
    $this->actingAs($this->staff('reviewer'))->putJson('/api/v1/admin/content/media/order', ['item' => $ref['أ'], 'place' => 1])->assertForbidden();
    $this->deleteJson('/api/v1/admin/content/media/order/professional-trips')->assertForbidden();
});

it('finds an article by any of its words however they are typed, titles first', function (): void {
    mediaArticles([
        ['title_ar' => 'لقاء الحِرَف اليدوية', 'title_en' => 'Crafts meeting', 'body_ar' => 'نص أول', 'author_name' => 'أمد الحِرف', 'category_ar' => 'الحرف والتراث', 'category_en' => 'Crafts'],
        ['title_ar' => 'زيارة', 'body_ar' => 'تحدثنا عن الحرف في [الموقع](https://example.com/hiddenword) وعن مسؤولية المؤسسات', 'author_name' => 'الزمالات المهنية', 'category_ar' => 'إنجازات', 'category_en' => 'Achievements'],
        ['title_ar' => 'رحلة 2030', 'author_name' => 'الرحلات المهنية', 'category_ar' => 'إنجازات'],
        ['title_ar' => 'سري', 'summary_ar' => 'ملخص مخفي', 'author_name' => 'أمد الحِرف', 'category_ar' => 'فئة', 'meta' => ['display' => ['author' => false, 'summary' => false, 'category' => false]]],
    ]);
    $found = fn (string $q, string $more = ''): array => array_column($this->getJson('/api/v1/public/media?q='.urlencode($q).$more)->assertOk()->json('data'), 'title');

    expect($found('الحرف'))->toBe(['لقاء الحِرَف اليدوية', 'زيارة'])
        ->and($found('امد الحرف'))->toBe(['لقاء الحِرَف اليدوية'])
        ->and($found('Amad Craft'))->toBe(['لقاء الحِرَف اليدوية'])
        ->and($found('مسئوليه المؤسسات'))->toBe([])
        ->and($found('مسؤوليه الموسسات'))->toBe(['زيارة'])
        ->and($found('٢٠٣٠'))->toBe(['رحلة 2030'])
        ->and($found('hiddenword'))->toBe([])
        ->and($found('مخفي'))->toBe([])
        ->and($found('%'))->toHaveCount(4)
        ->and($found('الحرف', '&publisher=professional-fellowships'))->toBe(['زيارة'])
        ->and($found('', '&topic=achievements'))->toBe(['رحلة 2030', 'زيارة']);

    // the numbers beside each choice follow the other choices
    $meta = $this->getJson('/api/v1/public/media?topic=achievements')->json('meta');
    expect(array_column($meta['publishers'], 'count', 'key'))->toBe(['amad-craft' => 0, 'professional-fellowships' => 1, 'professional-trips' => 1, 'council' => 0])
        ->and(array_column($meta['topics'], 'count', 'key'))->toEqualCanonicalizing(['achievements' => 2, 'crafts' => 1]);
    $hidden = $this->getJson('/api/v1/public/news/article-3')->assertJsonPath('data.publisher', 'council');
    expect($hidden->getContent())->not->toContain('أمد')->not->toContain('search_text');
    $this->getJson('/api/v1/public/news/article-0', ['Accept-Language' => 'en'])->assertJsonPath('data.author.name', 'Amad Craft');

    // an edited text is searchable at once; staff also filter by company, and by an author hidden from visitors
    $id = NewsPost::query()->where('slug', 'article-2')->value('id');
    $this->actingAs($this->admin)->patchJson("/api/v1/admin/content/news/{$id}", ['body_ar' => 'كلمة نادرة'])->assertOk()->assertJsonMissingPath('data.search_text');
    expect($found('نادره'))->toBe(['رحلة 2030']);
    $this->getJson('/api/v1/admin/content/media?publisher=amad-craft')->assertJsonPath('meta.total', 2)->assertJsonPath('meta.publishers.0.name', 'أمد الحِرف');
    $this->getJson('/api/v1/admin/content/media?publisher=council')->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/admin/content/media?q='.urlencode('أمد الحِرف'))->assertJsonPath('meta.total', 2);
});
