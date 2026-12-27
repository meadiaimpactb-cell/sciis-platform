<?php

declare(strict_types=1);

use App\Enums\DealStatus;
use App\Enums\ListingCategory;
use App\Enums\ListingRequestType;
use App\Enums\OpportunityStatus;
use App\Models\Page;
use App\Support\PlatformNames;
use Illuminate\Support\Arr;

/**
 * CMS — the names of statuses and types are texts like any other: renamed in the page editor (the `ui-texts` page), they
 * change on the cards, in the filters, in e-mails and in the app at once.
 */
beforeEach(function (): void {
    $this->admin = $this->staff('super_admin');
    $this->rename = fn (array $texts) => $this->actingAs($this->admin)->postJson('/api/v1/admin/content/pages', [
        'slug' => 'ui-texts', 'title_ar' => 'نصوص المنصة', 'is_published' => true, 'meta' => ['texts' => $texts],
    ])->assertCreated()->json('data.id');
});

it('renames a status everywhere the platform names it, and goes back to the original when the text is removed', function (): void {
    expect(DealStatus::Open->label())->toBe('مفتوحة');

    $id = ($this->rename)([
        ['key' => 'names.deal_status.open', 'ar' => 'متاحة الآن', 'en' => null],
        ['key' => 'enums.opportunityStatus.eligible', 'ar' => 'مؤهلة', 'en' => 'Cleared'],
        ['key' => 'directory.category.waqf.title', 'ar' => 'الوقف', 'en' => null],
        ['key' => 'names.listing_request_type.pitch', 'ar' => 'لقاء مدته {duration}', 'en' => null],
        ['key' => 'names.deal_status.no_such_status', 'ar' => 'لا شيء', 'en' => null],
        ['key' => 'nav.about', 'ar' => 'من نحن', 'en' => null],
    ]);

    expect(DealStatus::Open->label())->toBe('متاحة الآن')
        ->and(DealStatus::Closed->label())->toBe('مغلقة')
        ->and(OpportunityStatus::Eligible->label())->toBe('مؤهلة')
        ->and(ListingCategory::Waqf->label())->toBe('الوقف')
        ->and(ListingRequestType::Pitch->label())->toStartWith('لقاء مدته 10')
        ->and(__('enums.deal_status.no_such_status'))->toBe('enums.deal_status.no_such_status')
        ->and(__('enums.deal_status.open', [], 'en'))->toBe('Open')
        ->and(__('enums.opportunity_status.eligible', [], 'en'))->toBe('Cleared');

    $this->patchJson("/api/v1/admin/content/pages/{$id}", ['meta' => ['texts' => []]])->assertOk();
    expect(DealStatus::Open->label())->toBe('مفتوحة')->and(ListingCategory::Waqf->label())->toBe('الأوقاف');
});

it('gives the page editor the original names in both languages, whatever was written over them', function (): void {
    ($this->rename)([['key' => 'names.deal_status.open', 'ar' => 'متاحة الآن', 'en' => 'Live']]);

    $names = $this->getJson('/api/v1/admin/content/names')->assertOk()->json('data');
    expect($names['deal_status']['open'])->toBe(['ar' => 'مفتوحة', 'en' => 'Open'])
        ->and($names['listing_request_type']['pitch'])->toBe(['ar' => 'عرض في {duration}', 'en' => '{minutes}-minute pitch'])
        ->and($names['call_time']['morning'])->toBe(['ar' => 'صباحًا', 'en' => __('calls.request.times.morning', [], 'en')])
        ->and(array_keys($names))->toContain(...PlatformNames::PUBLIC_GROUPS, ...['call_sector', 'call_time', 'listing_fact', 'fact_deed_status']);
    foreach (Arr::dot($names) as $key => $name) {
        expect($name)->toBeString()->not->toBeEmpty("names.{$key}");
    }
});

it('renames the names kept beside their module: the call request form and the facts of an opportunity', function (): void {
    ($this->rename)([
        ['key' => 'names.listing_fact.nazir', 'ar' => 'ناظر الوقف', 'en' => null], ['key' => 'names.fact_deed_status.paper', 'ar' => 'صك قديم', 'en' => 'Old deed'],
        ['key' => 'names.call_sector.health', 'ar' => 'الصحة', 'en' => null], ['key' => 'names.call_time.any', 'ar' => 'في أي ساعة', 'en' => null],
    ]);

    expect(__('calls.request.sectors.health', [], 'ar'))->toBe('الصحة')
        ->and(__('calls.request.sectors.housing', [], 'ar'))->toBe('إسكان')
        ->and(__('calls.request.times.any', [], 'ar'))->toBe('في أي ساعة')
        ->and(__('listings.facts.nazir', [], 'ar'))->toBe('ناظر الوقف')
        ->and(__('listings.facts.waqf_name', [], 'ar'))->toBe('اسم الوقف')
        ->and(__('listings.choices.deed_status.paper', [], 'en'))->toBe('Old deed');
});

it('keeps the names from anyone who does not edit the content', function (): void {
    $this->getJson('/api/v1/admin/content/names')->assertUnauthorized();
    $this->actingAs($this->entrepreneur())->getJson('/api/v1/admin/content/names')->assertForbidden();
});

it('hides nothing when the texts are taken off the site', function (): void {
    ($this->rename)([['key' => 'names.deal_status.open', 'ar' => 'متاحة الآن', 'en' => null]]);
    Page::query()->where('slug', 'ui-texts')->firstOrFail()->update(['is_published' => false]);

    expect(DealStatus::Open->label())->toBe('مفتوحة');
});
