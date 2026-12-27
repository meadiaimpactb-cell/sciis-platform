<?php

declare(strict_types=1);

use App\Enums\DealStatus;
use App\Enums\OpportunityStatus;
use App\Models\Listing;
use App\Models\ListingAlert;
use App\Models\Opportunity;
use App\Services\Listings\ListingEditor;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsListings;

uses(BuildsListings::class);

beforeEach(function (): void {
    Notification::fake();
    $this->admin = $this->staff('super_admin');
});

/** An opportunity the council adds from an application, with its identity only. */
function announced(object $test, array $over = [], OpportunityStatus $status = OpportunityStatus::Eligible): Listing
{
    $application = Opportunity::factory()->eligible()->create(['status' => $status->value]);
    $id = $test->actingAs($test->admin)->postJson('/api/v1/admin/listings', $over + ['application_id' => $application->uuid, 'type' => 'opportunity', 'category' => 'waqf', 'deal_status' => 'coming_soon', 'opens_on' => now('Asia/Riyadh')->addDays(5)->toDateString()])->assertCreated()->json('data.id');
    $listing = Listing::query()->where('uuid', $id)->firstOrFail();
    $doc = app(ListingEditor::class)->working($listing);
    $doc['ask'] = [];
    $doc['basics'] = array_replace((array) ($doc['basics'] ?? []), ['name_ar' => 'وقف تجريبي', 'name_en' => 'Sample waqf', 'tagline_ar' => 'وصف مختصر للفرصة', 'region' => 'riyadh']);
    $listing->forceFill(['draft' => $doc])->save();

    return $listing->refresh();
}

it('lets the council choose the status while adding an opportunity, and announce it before its file is complete', function (): void {
    $listing = announced($this);
    expect($listing->deal_status)->toBe(DealStatus::ComingSoon)->and($listing->opens_on)->not->toBeNull();
    $desk = $this->getJson("/api/v1/admin/listings/{$listing->uuid}")->assertOk()->assertJsonPath('data.announce.allowed', true)->assertJsonPath('data.announce.missing', []);
    expect($desk->json('data.completeness.missing'))->not->toBe([]);

    // the same file cannot be published as open
    $this->postJson("/api/v1/admin/listings/{$listing->uuid}/publish", ['deal_status' => 'open'])->assertUnprocessable()->assertJsonPath('code', 'listing_incomplete');
    $this->postJson("/api/v1/admin/listings/{$listing->uuid}/publish", ['deal_status' => 'coming_soon', 'opens_on' => $listing->opens_on->toDateString(), 'early_access' => false])->assertOk();

    Auth::forgetGuards();
    $slug = $listing->refresh()->slug;
    $this->getJson('/api/v1/directory/opportunities?status=open,closing_soon,coming_soon')->assertOk()->assertJsonPath('data.0.status.key', 'coming_soon')->assertJsonPath('data.0.opens_on', $listing->opens_on->toDateString());
    $this->getJson('/api/v1/directory/opportunities?status=open')->assertJsonCount(0, 'data');
    $this->actingAs($this->member());
    $this->getJson('/api/v1/directory/opportunities/'.$slug)->assertOk()->assertJsonPath('data.status.key', 'coming_soon');
    $this->postJson("/api/v1/directory/listings/{$listing->uuid}/requests", ['type' => 'deck'] + $this->consents())->assertUnprocessable()->assertJsonPath('code', 'deal_closed');
});

it('announces before the evaluation ends, never for a refused application', function (): void {
    $running = announced($this, [], OpportunityStatus::UnderReview);
    $this->postJson("/api/v1/admin/listings/{$running->uuid}/publish", ['deal_status' => 'coming_soon'])->assertOk();
    $this->patchJson("/api/v1/admin/listings/{$running->uuid}", ['deal_status' => 'open'])->assertUnprocessable()->assertJsonPath('code', 'listing_not_eligible');

    $refused = announced($this, [], OpportunityStatus::NotEligible);
    $this->getJson("/api/v1/admin/listings/{$refused->uuid}")->assertJsonPath('data.announce.allowed', false);
    $this->postJson("/api/v1/admin/listings/{$refused->uuid}/publish", ['deal_status' => 'coming_soon'])->assertUnprocessable()->assertJsonPath('code', 'listing_not_eligible');
});

it('opens by itself on its day once the file is ready, and waits when it is not', function (): void {
    $ready = $this->opportunityListing();
    $ready->forceFill(['deal_status' => 'coming_soon', 'opens_on' => now('Asia/Riyadh')->addDays(2)->toDateString()])->save();
    $late = announced($this);
    $this->postJson("/api/v1/admin/listings/{$late->uuid}/publish", ['deal_status' => 'coming_soon', 'opens_on' => now('Asia/Riyadh')->addDays(2)->toDateString()])->assertOk();

    $this->artisan('sciis:listing-openings')->assertSuccessful();
    expect($ready->refresh()->deal_status)->toBe(DealStatus::ComingSoon);
    $this->travel(2)->days();
    $this->artisan('sciis:listing-openings')->assertSuccessful();
    expect($ready->refresh()->deal_status)->toBe(DealStatus::Open)->and($ready->opens_on)->toBeNull()->and($late->refresh()->deal_status)->toBe(DealStatus::ComingSoon);
    $this->getJson("/api/v1/admin/listings/{$late->uuid}")->assertJsonPath('data.opening_late', true);
});

it('keeps every other status visible without requests, and filters the desk by it', function (string $status): void {
    $listing = $this->opportunityListing();
    $this->actingAs($this->admin)->patchJson("/api/v1/admin/listings/{$listing->uuid}", ['deal_status' => $status, 'opens_on' => '2027-02-01'])->assertOk()->assertJsonPath('data.controls.deal_status', $status)->assertJsonPath('data.controls.opens_on', null);
    $this->getJson("/api/v1/admin/listings?deal={$status}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.deal_choice', $status);
    $this->getJson('/api/v1/admin/listings?deal=open')->assertJsonCount(0, 'data');
    $this->actingAs($this->member());
    $this->getJson("/api/v1/directory/opportunities?status={$status}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.status.key', $status);
    $this->postJson("/api/v1/directory/listings/{$listing->uuid}/requests", ['type' => 'deck'] + $this->consents())->assertUnprocessable()->assertJsonPath('code', 'deal_closed');
})->with(['negotiating', 'paused', 'funded', 'closed', 'cancelled']);

it('refuses a status that is computed or unknown', function (string $status): void {
    $listing = $this->opportunityListing();
    $this->actingAs($this->admin)->patchJson("/api/v1/admin/listings/{$listing->uuid}", ['deal_status' => $status])->assertJsonValidationErrors(['deal_status']);
})->with(['closing_soon', 'whatever']);

it('tells those who saved a coming-soon opportunity when it opens', function (): void {
    $listing = $this->opportunityListing();
    $listing->forceFill(['deal_status' => 'coming_soon'])->save();
    $investor = $this->member();
    $this->actingAs($investor)->putJson("/api/v1/directory/listings/{$listing->uuid}/bookmark", ['kind' => 'save'])->assertOk();
    $this->actingAs($this->admin)->patchJson("/api/v1/admin/listings/{$listing->uuid}", ['deal_status' => 'open'])->assertOk();
    expect(ListingAlert::query()->where('user_id', $investor->id)->where('listing_id', $listing->id)->exists())->toBeTrue();
});
