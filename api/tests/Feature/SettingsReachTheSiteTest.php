<?php

declare(strict_types=1);

use App\Enums\ListingRequestType;
use App\Models\Membership;
use App\Services\SettingsService;

/** What the council changes in the settings must show wherever the site quotes it: no number is written twice. */
it('gives the site the periods its copy quotes, as the settings hold them now', function (): void {
    $this->getJson('/api/v1/settings/public')->assertOk()
        ->assertJsonPath('data.sla.review_days', 5)->assertJsonPath('data.sla.completion_days', 14)
        ->assertJsonPath('data.sla.evaluation_days', 10)->assertJsonPath('data.sla.owner_decision_days', 7);

    app(SettingsService::class)->setMany(['sla.review_days' => 3, 'sla.evaluation_days' => 12, 'requests.pitch_minutes' => 15, 'requests.reply_working_days' => 4]);

    $this->getJson('/api/v1/settings/public')->assertOk()
        ->assertJsonPath('data.sla.review_days', 3)->assertJsonPath('data.sla.evaluation_days', 12)
        ->assertJsonPath('data.requests.pitch_minutes', 15)->assertJsonPath('data.requests.reply_working_days', 4);
});

it('names the short pitch by the length the council sets, in each language', function (): void {
    expect(ListingRequestType::Pitch->label())->toBe('عرض في 10 دقائق')
        ->and(ListingRequestType::Deck->label())->toBe('العرض التعريفي');

    app(SettingsService::class)->set('requests.pitch_minutes', 15);
    expect(ListingRequestType::Pitch->label())->toBe('عرض في 15 دقيقة')
        ->and(ListingRequestType::options()['pitch'])->toBe('عرض في 15 دقيقة')
        ->and(__('listings.meeting_title', ['name' => 'س'] + ListingRequestType::pitchParams()))->toBe('عرض في 15 دقيقة: س')
        ->and(__('notifications.listing_request.review.subject', ['name' => 'س'] + ListingRequestType::pitchParams()))->toBe('طلب عرض في 15 دقيقة بانتظار المراجعة (س)');

    app()->setLocale('en');
    expect(ListingRequestType::Pitch->label())->toBe('15-minute pitch')
        ->and(__('listings.meeting_title', ['name' => 'X'] + ListingRequestType::pitchParams()))->toBe('A 15-minute pitch: X');

    app()->setLocale('ar');
    app(SettingsService::class)->set('requests.pitch_minutes', 2);
    expect(ListingRequestType::Pitch->label())->toBe('عرض في دقيقتين');
});

it('closes a directory to visitors and members when its section is switched off, and opens it again', function (): void {
    $this->getJson('/api/v1/directory/opportunities')->assertOk();
    $this->getJson('/api/v1/directory/startups/facets')->assertOk();

    app(SettingsService::class)->setMany(['modules.opportunities' => false, 'modules.startups' => false]);
    $this->getJson('/api/v1/directory/opportunities')->assertNotFound();
    $this->getJson('/api/v1/directory/opportunities/summary')->assertNotFound();
    $this->getJson('/api/v1/directory/startups')->assertNotFound();
    $this->getJson('/api/v1/directory/home')->assertOk()->assertJsonPath('data.opportunities', [])->assertJsonPath('data.startups', []);
    $this->getJson('/api/v1/settings/public')->assertJsonPath('data.modules.opportunities', false)->assertJsonPath('data.modules.startups', false)->assertJsonPath('data.modules.membership', true);

    app(SettingsService::class)->setMany(['modules.opportunities' => true, 'modules.membership' => false]);
    $this->getJson('/api/v1/directory/opportunities')->assertOk();
    $this->getJson('/api/v1/settings/public')->assertJsonPath('data.modules.membership', false);
});

it('refreshes the static site when a setting, or the founding seats taken, change', function (): void {
    $version = fn (): string => $this->getJson('/api/v1/public/content-version')->assertOk()->json('data.version');
    $v0 = $version();

    $this->travel(5)->seconds();
    app(SettingsService::class)->set('sla.review_days', 6);
    $v1 = $version();
    expect($v1)->not->toBe($v0);

    $investor = $this->approvedInvestor();
    $v2 = $version();
    Membership::query()->where('user_id', $investor->id)->update(['is_founding_partner' => true]);
    expect($version())->not->toBe($v2);
});
