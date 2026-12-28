<?php

declare(strict_types=1);

use App\Models\Page;
use App\Support\ContentVersion;
use App\Support\ProfileFile;
use App\Support\SiteState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** «الملف التعريفي»: the PDF the council uploads in the panel and the site header offers for download. */
beforeEach(function (): void {
    Storage::fake('public');
    $this->admin = $this->staff('super_admin');
    $this->pdf = fn (string $name = 'profile.pdf', int $kb = 120): UploadedFile => UploadedFile::fake()->create($name, $kb, 'application/pdf');
    $this->upload = fn (string $lang, UploadedFile $file) => $this->actingAs($this->admin)->post('/api/v1/admin/content/profile-file', ['lang' => $lang, 'file' => $file], ['Accept' => 'application/json']);
    $this->download = fn (string $lang = 'ar') => $this->get("/api/v1/public/profile-file?lang={$lang}");
});

it('has nothing to download until a file is uploaded, and the header button stays off', function (): void {
    ($this->download)()->assertNotFound();
    expect(SiteState::data()['hidden'])->toContain(ProfileFile::BUTTON);

    $this->actingAs($this->admin)->getJson('/api/v1/admin/content/profile-file')->assertOk()
        ->assertJsonPath('data.files.ar', null)->assertJsonPath('data.files.en', null)
        ->assertJson(fn ($json) => $json->where('data.max_mb', fn (int $mb): bool => $mb >= 1 && $mb <= 40)->etc());
});

it('keeps the uploaded PDF, shows it to visitors at once and answers it as a download under its own name', function (): void {
    $before = ContentVersion::current();
    $saved = ($this->upload)('ar', ($this->pdf)('ملف المجلس التعريفي.pdf', 300))->assertCreated()
        ->assertJsonPath('message', __('messages.profile_file.saved'))
        ->assertJsonPath('data.files.ar.name', 'ملف المجلس التعريفي.pdf')
        ->assertJsonPath('data.files.ar.size', 300 * 1024)
        ->assertJsonPath('data.files.en', null)
        ->json('data.files.ar');
    expect($saved['path'])->toMatch('#^content/profile/[a-f0-9-]{36}\.pdf$#')->and($saved)->not->toHaveKey('sample');
    Storage::disk('public')->assertExists($saved['path']);

    // open pages read again, the button comes on, and the public page says which file
    expect(ContentVersion::current())->not->toBe($before)
        ->and(SiteState::data()['hidden'])->not->toContain(ProfileFile::BUTTON)
        ->and(SiteState::data()['photos'])->not->toHaveKey(ProfileFile::SLUG);
    $this->getJson('/api/v1/public/pages/profile-file')->assertOk()->assertJsonPath('data.meta.files.ar.size', 300 * 1024);

    $got = ($this->download)()->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($got->headers->get('content-disposition'))->toStartWith('attachment;')->toContain("filename*=utf-8''")
        ->and($got->headers->get('cache-control'))->toContain('no-cache');
    // a visitor reading in English gets the Arabic file while there is no English one
    ($this->download)('en')->assertOk();
});

it('tells every page, with the public settings, how large the file of each language is', function (): void {
    $this->getJson('/api/v1/settings/public')->assertOk()->assertJsonPath('data.profile_file', ['ar' => null, 'en' => null]);

    ($this->upload)('en', ($this->pdf)('english.pdf', 250))->assertCreated();
    $this->getJson('/api/v1/settings/public')->assertOk()
        ->assertJsonPath('data.profile_file.ar', null)->assertJsonPath('data.profile_file.en', 250 * 1024);

    ($this->upload)('ar', ($this->pdf)('arabic.pdf', 90))->assertCreated();
    $this->getJson('/api/v1/settings/public')->assertOk()
        ->assertJsonPath('data.profile_file', ['ar' => 90 * 1024, 'en' => 250 * 1024]);

    // only the sizes leave: where the file sits and what it is called stay with the download address
    expect(json_encode($this->getJson('/api/v1/settings/public')->json('data.profile_file')))->not->toContain('content/profile')->not->toContain('.pdf');

    $this->actingAs($this->admin)->deleteJson('/api/v1/admin/content/profile-file/en')->assertOk();
    $this->getJson('/api/v1/settings/public')->assertOk()->assertJsonPath('data.profile_file', ['ar' => 90 * 1024, 'en' => null]);
});

it('keeps one file per language and gives each visitor the file of the language they read', function (): void {
    ($this->upload)('ar', ($this->pdf)('arabic.pdf'))->assertCreated();
    ($this->upload)('en', ($this->pdf)('english.pdf'))->assertCreated()->assertJsonPath('data.files.ar.name', 'arabic.pdf')->assertJsonPath('data.files.en.name', 'english.pdf');

    expect(($this->download)('ar')->headers->get('content-disposition'))->toContain('arabic.pdf')
        ->and(($this->download)('en')->headers->get('content-disposition'))->toContain('english.pdf')
        // anything else in the address reads as Arabic
        ->and(($this->download)('fr')->headers->get('content-disposition'))->toContain('arabic.pdf');

    // without the Arabic one, everyone gets the English file
    $this->actingAs($this->admin)->deleteJson('/api/v1/admin/content/profile-file/ar')->assertOk()->assertJsonPath('data.files.ar', null)->assertJsonPath('data.files.en.name', 'english.pdf');
    expect(($this->download)('ar')->headers->get('content-disposition'))->toContain('english.pdf');
});

it('replaces a file by the next upload and deletes the one it replaced', function (): void {
    $first = ($this->upload)('ar', ($this->pdf)('first.pdf'))->json('data.files.ar.path');
    $second = ($this->upload)('ar', ($this->pdf)('second.pdf'))->assertCreated()->json('data.files.ar.path');

    expect($second)->not->toBe($first);
    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($second);
    expect(Storage::disk('public')->allFiles('content/profile'))->toHaveCount(1);
});

it('removes the file when asked, and the button leaves the header with the last one', function (): void {
    $path = ($this->upload)('ar', ($this->pdf)())->json('data.files.ar.path');

    $this->actingAs($this->admin)->deleteJson('/api/v1/admin/content/profile-file/ar')->assertOk()
        ->assertJsonPath('message', __('messages.profile_file.removed'))->assertJsonPath('data.files.ar', null);
    Storage::disk('public')->assertMissing($path);
    ($this->download)()->assertNotFound();
    expect(SiteState::data()['hidden'])->toContain(ProfileFile::BUTTON);

    // removing what is not there is no error, and another language than the two is no address
    $this->actingAs($this->admin)->deleteJson('/api/v1/admin/content/profile-file/en')->assertOk();
    $this->actingAs($this->admin)->deleteJson('/api/v1/admin/content/profile-file/fr')->assertNotFound();
});

it('takes a PDF only, and says so in plain words', function (): void {
    $word = UploadedFile::fake()->create('profile.docx', 80, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    ($this->upload)('ar', $word)->assertStatus(422)->assertJsonPath('errors.file.0', __('messages.profile_file.pdf_only'));
    ($this->upload)('ar', UploadedFile::fake()->image('profile.png'))->assertStatus(422)->assertJsonPath('errors.file.0', __('messages.profile_file.pdf_only'));
    ($this->upload)('ar', ($this->pdf)('huge.pdf', ProfileFile::MAX_KB + 10))->assertStatus(422)
        ->assertJsonPath('errors.file.0', __('messages.profile_file.too_big', ['max' => (string) intdiv(ProfileFile::maxKb(), 1024)]));
    $this->actingAs($this->admin)->postJson('/api/v1/admin/content/profile-file', ['lang' => 'ar'])->assertStatus(422)->assertJsonPath('errors.file.0', __('messages.profile_file.choose'));
    ($this->upload)('fr', ($this->pdf)())->assertStatus(422)->assertJsonValidationErrors('lang');

    expect(Storage::disk('public')->allFiles())->toBe([])->and(ProfileFile::has())->toBeFalse();
});

it('is kept by those who manage the site only', function (): void {
    $officer = $this->staff('membership_officer');
    $this->actingAs($officer)->getJson('/api/v1/admin/content/profile-file')->assertForbidden();
    $this->actingAs($officer)->post('/api/v1/admin/content/profile-file', ['lang' => 'ar', 'file' => ($this->pdf)()], ['Accept' => 'application/json'])->assertForbidden();
    $this->actingAs($officer)->deleteJson('/api/v1/admin/content/profile-file/ar')->assertForbidden();
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('asks a visitor to sign in before the panel routes, never before the download', function (): void {
    $this->getJson('/api/v1/admin/content/profile-file')->assertUnauthorized();
    $this->postJson('/api/v1/admin/content/profile-file', ['lang' => 'ar'])->assertUnauthorized();
    ($this->download)()->assertNotFound(); // no file yet: not found, not "sign in"
});

it('starts with the platform\'s trial file once, and the council\'s upload takes its place', function (): void {
    expect(ProfileFile::installSample())->toBeTrue();
    $sample = ProfileFile::files()['ar'];
    expect($sample['sample'] ?? false)->toBeTrue()->and($sample['name'])->toBe('SCIIS-profile.pdf')->and($sample['size'])->toBeGreaterThan(10_000);
    Storage::disk('public')->assertExists($sample['path']);
    expect(substr((string) Storage::disk('public')->get($sample['path']), 0, 5))->toBe('%PDF-');
    ($this->download)()->assertOk();

    // never over a file that is already kept
    expect(ProfileFile::installSample())->toBeFalse()->and(Storage::disk('public')->allFiles('content/profile'))->toHaveCount(1);

    $own = ($this->upload)('ar', ($this->pdf)('council.pdf'))->assertCreated()->json('data.files.ar');
    expect($own)->not->toHaveKey('sample');
    Storage::disk('public')->assertMissing($sample['path']);
    expect(ProfileFile::installSample())->toBeFalse();
});

it('never serves a path it did not store itself', function (): void {
    Storage::disk('public')->put('content/files/2026/12/other.pdf', '%PDF-1.4 other');
    $page = ProfileFile::page();
    $page->forceFill(['meta' => ['files' => ['ar' => ['path' => 'content/files/2026/12/other.pdf', 'name' => 'other.pdf'], 'en' => ['path' => '../.env', 'name' => 'x.pdf']]]])->save();

    expect(ProfileFile::has())->toBeFalse()->and(ProfileFile::files())->toBe(['ar' => null, 'en' => null]);
    ($this->download)('ar')->assertNotFound();
    ($this->download)('en')->assertNotFound();
    expect(SiteState::data()['hidden'])->toContain(ProfileFile::BUTTON);

    // and a kept file that is gone from the disk is not offered
    $path = ($this->upload)('ar', ($this->pdf)())->json('data.files.ar.path');
    Storage::disk('public')->delete($path);
    ($this->download)()->assertNotFound();
});

it('keeps the page out of the way when the council has hidden the button itself', function (): void {
    ($this->upload)('ar', ($this->pdf)())->assertCreated();
    Page::query()->updateOrCreate(['slug' => 'site-buttons'], ['title_ar' => 'الأزرار', 'is_published' => true, 'meta' => ['buttons' => ['hidden' => [ProfileFile::BUTTON, 'header.search']]]]);

    expect(SiteState::data()['hidden'])->toBe([ProfileFile::BUTTON, 'header.search']);
});
