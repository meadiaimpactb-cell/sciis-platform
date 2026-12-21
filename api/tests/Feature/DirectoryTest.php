<?php

declare(strict_types=1);

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\ListingView;
use App\Models\NewsPost;
use App\Models\Setting;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\BuildsListings;

uses(BuildsListings::class);

/** Back to a visitor inside one test. */
function signOut(): void
{
    Auth::forgetGuards();
}

/** Secrets that must never appear in an answer to somebody without the right to them. */
const FOUNDER_SECRETS = ['founder-secret@example.com', '+966500000001'];

// ------------------------------------------------------------------ opportunities: the visibility matrix

it('shows a visitor the brief card of an opportunity: no entity, no amount, only the ticket band', function (): void {
    $this->opportunityListing();

    $res = $this->getJson('/api/v1/directory/opportunities')->assertOk()->assertJsonPath('meta.viewer', 'visitor');
    $card = $res->json('data.0');

    expect($card['name'])->toBe('مجمع سكن ميسّر للأسر المستفيدة')
        ->and($card['category']['slug'])->toBe('real-estate')
        ->and($card['region']['key'])->toBe('riyadh')
        ->and($card['impact']['target'])->toEqual(120)
        ->and($card['ticket_band'])->toBe(['min' => 500000, 'max' => 1000000])
        ->and($card['entity_name'])->toBe(['locked' => true, 'reason' => 'members'])
        ->and($card['min_ticket'])->toBe(['locked' => true, 'reason' => 'members'])
        ->and($card['expected_return'])->toBe(['locked' => true, 'reason' => 'members']);
    expect(plain($res))->not->toContain('سكن كريم')->not->toContain('18000000');
});

it('locks the opportunity page for visitors and for members waiting for approval, and opens it to members', function (): void {
    $listing = $this->opportunityListing();
    $url = '/api/v1/directory/opportunities/'.$listing->slug;

    $visitor = $this->getJson($url)->assertOk();
    foreach (['financials', 'risks', 'location', 'fact_sheet'] as $section) {
        expect(json_encode($visitor->json('data.'.$section)))->toContain('"locked":true');
    }
    expect(plain($visitor))->not->toContain('سكن كريم')->not->toContain('شركة ذات غرض خاص')->not->toContain('owner-secret@example.com');

    $registered = $this->registeredInvestor();
    $this->actingAs($registered);
    $this->getJson($url)->assertOk()->assertJsonPath('data.min_ticket.reason', 'members');
    $registered->membership()->update(['status' => 'under_review']);
    $this->actingAs($registered->fresh());
    $pending = $this->getJson($url)->assertOk()->assertJsonPath('data.viewer', 'registered');
    expect($pending->json('data.min_ticket.reason'))->toBe('pending')->and(plain($pending))->not->toContain('سكن كريم');

    $this->actingAs($this->member());
    $member = $this->getJson($url)->assertOk()->assertJsonPath('data.viewer', 'affiliate')->assertJsonPath('data.min_ticket', 1000000);
    expect(plain($member))->toContain('سكن كريم')->toContain('شركة ذات غرض خاص')->not->toContain('owner-secret@example.com');
});

it('hides partners-only opportunities from affiliates everywhere', function (): void {
    $hidden = $this->opportunityListing('waqf', ['name_ar' => 'وقف خاص بالمشاركين'], ['audience' => Listing::AUDIENCE_PARTNERS]);
    $this->opportunityListing();

    $this->actingAs($this->member());
    expect(plain($this->getJson('/api/v1/directory/opportunities')->assertJsonPath('meta.total', 1)))->not->toContain('وقف خاص');
    $this->getJson('/api/v1/directory/opportunities/'.$hidden->slug)->assertNotFound();
    expect(plain($this->getJson('/api/v1/directory/opportunities/summary')->assertOk()))->not->toContain('وقف خاص');
    $this->postJson('/api/v1/directory/listings/'.$hidden->uuid.'/requests', ['type' => 'interest'] + $this->consents())->assertNotFound();
    $this->putJson('/api/v1/directory/listings/'.$hidden->uuid.'/bookmark', ['kind' => 'save'])->assertNotFound();

    $this->actingAs($this->partner());
    $this->getJson('/api/v1/directory/opportunities')->assertJsonPath('meta.total', 2);
    $this->getJson('/api/v1/directory/opportunities/'.$hidden->slug)->assertOk()->assertJsonPath('data.partners_only', true);
});

it('opens a new opportunity to partners first and to everybody after the early-access days', function (): void {
    $listing = $this->opportunityListing('professional', [], ['early_access' => true]);
    expect($listing->early_access_until)->not->toBeNull();

    $this->getJson('/api/v1/directory/opportunities')->assertJsonPath('meta.total', 0);
    $this->actingAs($this->member());
    $this->getJson('/api/v1/directory/opportunities/'.$listing->slug)->assertNotFound();
    $this->actingAs($this->partner());
    $this->getJson('/api/v1/directory/opportunities/'.$listing->slug)->assertOk()->assertJsonPath('data.early_access', true);

    $this->travel(4)->days();
    $this->actingAs($this->member());
    $this->getJson('/api/v1/directory/opportunities/'.$listing->slug)->assertOk();
});

it('counts categories and filters by the query string', function (): void {
    $this->opportunityListing();
    $this->opportunityListing('waqf', ['name_ar' => 'أرض وقفية', 'region' => 'madinah', 'ticket' => 2_000_000]);
    $this->opportunityListing('professional', ['name_ar' => 'معهد', 'region' => 'eastern', 'ticket' => 300_000, 'days' => 5]);

    $summary = $this->getJson('/api/v1/directory/opportunities/summary')->assertOk()->json('data');
    expect(collect($summary['categories'])->firstWhere('key', 'waqf')['open_count'])->toBe(1)
        ->and(collect($summary['categories'])->firstWhere('key', 'heritage_tourism')['open_count'])->toBe(0);

    $total = fn (string $q): int => $this->getJson('/api/v1/directory/opportunities?'.$q)->assertOk()->json('meta.total');
    expect($total('category=waqf'))->toBe(1)->and($total('region=eastern'))->toBe(1)->and($total('status=closing_soon'))->toBe(1)->and($total('q=معهد'))->toBe(1)->and($total('q=سكن كريم'))->toBe(0);

    $this->actingAs($this->member());
    expect($total('min_ticket_lte=500000'))->toBe(1)->and($total('min_ticket_gte=1500000'))->toBe(1);
    expect($this->getJson('/api/v1/directory/opportunities?sort=min_ticket&dir=asc')->json('data.0.name'))->toBe('معهد');
});

// ------------------------------------------------------------------ startups

it('shows everybody the public part of a startup and keeps the numbers for members', function (): void {
    $listing = $this->startup();
    $base = '/api/v1/directory/startups/'.$listing->slug;

    $visitor = $this->getJson($base)->assertOk();
    expect($visitor->json('data.name'))->toBe('دواء قريب')->and($visitor->json('data.sector.key'))->toBe('health')
        ->and($visitor->json('data.total_raised.locked'))->toBeTrue()->and($visitor->json('data.ask.terms.locked'))->toBeTrue();
    expect($this->getJson($base.'/tabs/funding')->assertOk()->json('data.rounds.locked'))->toBeTrue();
    expect($this->getJson($base.'/tabs/results')->json('data.revenue.locked'))->toBeTrue();
    expect($this->getJson($base.'/tabs/team')->json('data.founders.0.name'))->toContain('نورة');
    $contact = $this->getJson($base.'/tabs/contact')->assertOk();
    expect(plain($contact))->toContain('hello@example.com');
    foreach (FOUNDER_SECRETS as $secret) {
        expect(plain($contact))->not->toContain($secret);
    }

    $this->actingAs($this->member());
    $member = $this->getJson($base)->assertOk();
    expect($member->json('data.total_raised'))->toEqual(2_400_000)->and($member->json('data.ask.terms.min_ticket'))->toEqual(250_000)
        ->and($member->json('data.ask.terms.committed_percent'))->toBe(35)
        ->and($member->json('data.ask.valuation'))->toBe(['locked' => true, 'reason' => 'request'])
        ->and($member->json('data.ask.committed_investors'))->toHaveCount(1);
    expect($this->getJson($base.'/tabs/funding')->json('data.cap_table'))->toBe(['locked' => true, 'reason' => 'request']);
    expect($this->getJson($base.'/tabs/results')->json('data.revenue.1.growth'))->toEqual(173.8);
    foreach (FOUNDER_SECRETS as $secret) {
        expect(plain($this->getJson($base.'/tabs/contact')))->not->toContain($secret);
    }
    // An investor who did not agree to be named is never named, only counted as undisclosed.
    expect(plain($member))->not->toContain('لم يوافق');
});

it('shows names of past investors only with their written consent', function (): void {
    $listing = $this->startup(['rounds' => [[2022, 'seed', 1_000_000, false]]]);
    $this->actingAs($this->member());
    $round = $this->getJson('/api/v1/directory/startups/'.$listing->slug.'/tabs/funding')->assertOk();
    expect($round->json('data.rounds.0.undisclosed'))->toBeTrue()->and($round->json('data.rounds.0.lead_investor'))->toBeNull()->and(plain($round))->not->toContain('صندوق أثر');
});

it('tags each number group as verified by the council or declared by the company', function (): void {
    $listing = $this->startup([], ['verified' => ['funding']]);
    $this->actingAs($this->member());
    expect($this->getJson('/api/v1/directory/startups/'.$listing->slug.'/tabs/funding')->json('data.meta.verified'))->toBeTrue()
        ->and($this->getJson('/api/v1/directory/startups/'.$listing->slug.'/tabs/results')->json('data.meta.verified'))->toBeFalse();
});

it('searches, filters and sorts the startup table without leaking amounts to visitors', function (): void {
    $this->startup();
    $this->startup(['name_ar' => 'تدوير', 'name_en' => 'Tadweer', 'sector' => 'circular_economy', 'stage' => 'expansion', 'raising' => false, 'rounds' => [[2023, 'series_b', 20_000_000]]]);
    $names = fn (string $q): array => array_column($this->getJson('/api/v1/directory/startups?'.$q)->assertOk()->json('data'), 'name');

    expect($names('q=tadweer'))->toBe(['تدوير'])->and($names('raising=1'))->toBe(['دواء قريب'])->and($names('stage=expansion'))->toBe(['تدوير'])->and($names('sector=health'))->toBe(['دواء قريب']);
    // A money filter or sort of a visitor is ignored: the order would give the amounts away.
    expect($names('amount_gte=1000000'))->toHaveCount(2);
    $this->actingAs($this->member());
    expect($names('sort=total_raised&dir=desc')[0])->toBe('تدوير')->and($names('min_ticket_lte=300000'))->toBe(['دواء قريب']);
});

it('keeps startup names for members when the council turns the public directory off', function (): void {
    $listing = $this->startup();
    app(SettingsService::class)->set('directory.startups_public', false);

    $res = $this->getJson('/api/v1/directory/startups')->assertOk();
    expect($res->json('data.0.name.locked'))->toBeTrue()->and(plain($res))->not->toContain('دواء قريب')->not->toContain($listing->slug);
    // Searching for the name must not confirm that the company is listed.
    expect($this->getJson('/api/v1/directory/startups?q=دواء')->json('meta.total'))->toBe($this->getJson('/api/v1/directory/startups?q=لا يوجد')->json('meta.total'));
    $this->getJson('/api/v1/directory/startups/'.$listing->slug)->assertNotFound();
    $this->actingAs($this->member());
    $this->getJson('/api/v1/directory/startups/'.$listing->slug)->assertOk();
});

it('answers 404 for drafts, unlisted entries, unknown slugs and modules that are off', function (): void {
    $listing = $this->startup();
    $this->getJson('/api/v1/directory/startups/nothing-here')->assertNotFound();
    $this->getJson('/api/v1/directory/opportunities/'.$listing->slug)->assertNotFound();
    $listing->forceFill(['status' => ListingStatus::Unlisted])->save();
    $this->getJson('/api/v1/directory/startups/'.$listing->slug)->assertNotFound();
    app(SettingsService::class)->set('modules.startups', false);
    $this->getJson('/api/v1/directory/startups')->assertNotFound();
    $this->getJson('/api/v1/directory/home')->assertOk()->assertJsonPath('data.startups', []);
});

it('lists linked media-centre articles in the news tab and links the article back to the profile', function (): void {
    $listing = $this->startup();
    $post = NewsPost::query()->create(['slug' => 'dawa-award', 'title_ar' => 'جائزة', 'title_en' => 'Award', 'body_ar' => 'نص', 'body_en' => 'Text', 'is_published' => true, 'published_at' => now(), 'listing_id' => $listing->id]);
    expect($this->getJson('/api/v1/directory/startups/'.$listing->slug.'/tabs/news')->assertOk()->json('data.items.0.url'))->toBe('/news/'.$post->slug);
    $this->getJson('/api/v1/public/news/'.$post->slug)->assertOk()->assertJsonPath('data.listing.path', '/startups/'.$listing->slug);
});

it('counts one view per viewer and day and never the owner or the council', function (): void {
    $listing = $this->startup();
    $url = '/api/v1/directory/startups/'.$listing->slug.'/view';
    $this->postJson($url)->assertNoContent();
    $this->postJson($url)->assertNoContent();
    $this->actingAs($listing->opportunity->owner);
    $this->postJson($url)->assertNoContent();
    $this->actingAs($this->staff('super_admin'));
    $this->postJson($url)->assertNoContent();
    expect(ListingView::query()->count())->toBe(1);
    $this->actingAs($this->member());
    $this->postJson($url)->assertNoContent();
    expect(ListingView::query()->count())->toBe(2)->and(ListingView::query()->latest('id')->first()->tier)->toBe('affiliate');
});

// ------------------------------------------------------------------ what a member does with it

it('saves, follows, notes, dismisses and matches', function (): void {
    $startup = $this->startup();
    $opportunity = $this->opportunityListing();
    $user = $this->member();
    $user->investorProfile()->firstOrCreate([])->update(['focus_areas' => ['tech', 'real_estate'], 'annual_amount' => 5_000_000, 'stage_preference' => 'growth']);
    $this->actingAs($user->refresh());

    $this->putJson('/api/v1/directory/listings/'.$startup->uuid.'/bookmark', ['kind' => 'follow'])->assertOk();
    $this->putJson('/api/v1/directory/listings/'.$opportunity->uuid.'/bookmark', ['kind' => 'save'])->assertOk();
    $this->getJson('/api/v1/investor/directory/saved')->assertOk()->assertJsonCount(1, 'data.startups')->assertJsonCount(1, 'data.opportunities');

    $matches = $this->getJson('/api/v1/investor/directory/matches')->assertOk();
    expect($matches->json('data.startups.0.match_reasons.*.key'))->toContain('sector', 'stage', 'ticket');
    $this->postJson('/api/v1/directory/listings/'.$startup->uuid.'/dismiss', ['reason' => 'ticket'])->assertOk();
    $this->getJson('/api/v1/investor/directory/matches')->assertJsonCount(0, 'data.startups')->assertJsonPath('data.dismissed', 1);

    $this->putJson('/api/v1/directory/listings/'.$startup->uuid.'/note', ['body' => 'أسأل عن التوسع'])->assertOk()->assertJsonPath('data.body', 'أسأل عن التوسع');
    $this->actingAs($this->member());
    $this->getJson('/api/v1/directory/listings/'.$startup->uuid.'/note')->assertJsonPath('data.body', '');

    $this->postJson('/api/v1/investor/directory/match-count', ['focus' => ['tech'], 'stage' => 'growth', 'amount' => 1_000_000])->assertOk()->assertJsonPath('data.startups', 1);
});

it('keeps member actions away from visitors, pending members and entrepreneurs', function (): void {
    $listing = $this->startup();
    $url = '/api/v1/directory/listings/'.$listing->uuid.'/requests';
    $this->postJson($url, ['type' => 'deck'])->assertUnauthorized();
    $this->actingAs($this->registeredInvestor());
    $this->postJson($url, ['type' => 'deck'] + $this->consents())->assertForbidden();
    $this->actingAs($this->entrepreneur());
    $this->postJson($url, ['type' => 'deck'] + $this->consents())->assertForbidden();
    signOut();
    $this->getJson('/api/v1/investor/directory/matches')->assertUnauthorized();
});

it('changes the content version when a profile is published, so prerendered pages refresh', function (): void {
    $before = $this->getJson('/api/v1/public/content-version')->json('data.version');
    $this->startup();
    expect($this->getJson('/api/v1/public/content-version')->json('data.version'))->not->toBe($before);
});

it('serves the labels of the directory forms', function (): void {
    $this->getJson('/api/v1/directory/options')->assertOk()->assertJsonCount(4, 'data.categories')->assertJsonCount(6, 'data.focus_areas')->assertJsonPath('data.founding', ['seats' => 7, 'min' => 5, 'taken' => 0]);
    expect(Setting::query()->where('key', 'requests.affiliate_deck_quota')->exists())->toBeTrue();
});
