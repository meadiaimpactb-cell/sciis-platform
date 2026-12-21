<?php

declare(strict_types=1);

use App\Enums\ListingRequestType;
use App\Enums\ListingType;
use App\Enums\MembershipStatus;
use App\Enums\MembershipTier;
use App\Enums\OpportunityStatus;
use App\Models\ContactMessage;
use App\Models\Event;
use App\Models\Listing;
use App\Models\ListingAlert;
use App\Models\ListingUpdate;
use App\Models\MemberIntroduction;
use App\Models\Membership;
use App\Models\NewsPost;
use App\Models\Opportunity;
use App\Models\User;
use App\Notifications\ListingNotification;
use App\Services\SettingsService;
use Database\Seeders\DirectoryDemoSeeder;
use Database\Seeders\Support\DirectorySamples;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsListings;

uses(BuildsListings::class);

beforeEach(fn () => Notification::fake());

function registration(array $over = []): array
{
    return $over + [
        'type' => 'investor_partner', 'account_kind' => 'family_office', 'name' => 'مستثمر جديد', 'email' => 'new@example.com', 'phone' => '+966501112233', 'password' => 'Str0ng-Passw0rd!x', 'organization_name' => 'مكتب العائلة',
        'consents' => ['privacy_policy', 'terms', 'data_accuracy'],
    ];
}

// ------------------------------------------------------------------ registration and tiers

it('registers the four types of the site', function (): void {
    $this->postJson('/api/v1/auth/register', registration())->assertCreated()->assertJsonPath('data.membership.tier_requested', 'partner')->assertJsonPath('data.type', 'investor_institutional');
    expect(User::query()->where('email', 'new@example.com')->first()->investorProfile->investor_kind->value)->toBe('family_office');

    $this->postJson('/api/v1/auth/register', registration(['type' => 'investor_affiliate', 'account_kind' => 'individual', 'email' => 'b@example.com', 'phone' => '+966501112234']))->assertCreated()->assertJsonPath('data.type', 'investor_individual')->assertJsonPath('data.membership.tier_requested', 'affiliate');

    $startup = registration(['type' => 'startup', 'email' => 'c@example.com', 'phone' => '+966501112235', 'organization_name' => 'شركة ناشئة']);
    $this->postJson('/api/v1/auth/register', $startup)->assertStatus(422)->assertJsonValidationErrors('organization.cr_number');
    $this->postJson('/api/v1/auth/register', $startup + ['organization' => ['cr_number' => '1010101010']])->assertCreated()->assertJsonPath('data.workspace', 'startup');
    $listing = Listing::query()->latest('id')->first();
    expect($listing->type->value)->toBe('startup')->and($listing->opportunity->status)->toBe(OpportunityStatus::Draft)->and($listing->draft['basics']['name_ar'])->toBe('شركة ناشئة');

    $owner = registration(['type' => 'opportunity_owner', 'email' => 'd@example.com', 'phone' => '+966501112236', 'organization' => ['cr_number' => '55']]);
    $this->postJson('/api/v1/auth/register', $owner)->assertStatus(422)->assertJsonValidationErrors('category');
    $this->postJson('/api/v1/auth/register', $owner + ['category' => 'waqf'])->assertCreated()->assertJsonPath('data.workspace', 'owner');
    expect(Listing::query()->latest('id')->first()->category->value)->toBe('waqf');
});

it('opens submission at 80% and gives the requested tier on approval', function (): void {
    $user = $this->registeredInvestor();
    $user->membership()->update(['tier_requested' => 'partner']);
    $profile = $user->investorProfile()->firstOrCreate([]);
    $this->actingAs($user->refresh());
    $this->putJson('/api/v1/investor/profile', ['interests' => ['focus_areas' => ['tech', 'waqf'], 'annual_amount' => 1_200_000, 'stage_preference' => 'growth']])->assertOk()
        ->assertJsonPath('data.interests.focus_areas', ['tech', 'waqf']);
    $profile->refresh();
    // The chips also fill the lists the council's matching works with.
    expect($profile->investmentRange->key)->toBe('r3')->and($profile->stages->pluck('key')->all())->toBe(['early_stage'])->and($profile->sectors)->not->toBeEmpty();
    $profile->update(['completion_percent' => 79]);
    $this->postJson('/api/v1/investor/membership/submit', ['accept_terms' => true])->assertStatus(422);

    $membership = $user->membership;
    $membership->update(['status' => MembershipStatus::UnderReview, 'submitted_at' => now()]);
    $home = $this->getJson('/api/v1/investor/home')->assertOk()->assertJsonPath('data.membership.status', 'under_review');
    expect($home->json('data.membership.expected_by'))->not->toBeNull()->and($home->json('data.matches'))->toBe([]);

    $this->actingAs($this->staff('super_admin'));
    $this->postJson('/api/v1/admin/memberships/'.$membership->id.'/transition', ['to' => 'approved'])->assertOk()->assertJsonPath('data.tier', 'partner');
});

it('keeps the founding partner seats within the limit', function (): void {
    app(SettingsService::class)->set('membership.founding_seats', 1);
    $this->actingAs($this->staff('super_admin'));
    $a = $this->member()->membership;
    $b = $this->member()->membership;
    $this->patchJson("/api/v1/admin/memberships/{$a->id}/tier", ['tier' => 'partner', 'is_founding_partner' => true])->assertOk()->assertJsonPath('data.is_founding_partner', true);
    $this->patchJson("/api/v1/admin/memberships/{$b->id}/tier", ['tier' => 'partner', 'is_founding_partner' => true])->assertStatus(422)->assertJsonPath('code', 'founding_seats_full');
    $this->getJson('/api/v1/directory/options')->assertJsonPath('data.founding', ['seats' => 1, 'min' => 5, 'taken' => 1]);
    // Moving down to affiliate frees the seat.
    $this->patchJson("/api/v1/admin/memberships/{$a->id}/tier", ['tier' => 'affiliate'])->assertOk()->assertJsonPath('data.is_founding_partner', false);
    $this->actingAs($this->member());
    $this->patchJson("/api/v1/admin/memberships/{$b->id}/tier", ['tier' => 'partner'])->assertForbidden();
});

// ------------------------------------------------------------------ profile editor and publication

it('edits a draft section by section, submits it with consent and publishes it after review', function (): void {
    $owner = $this->entrepreneur();
    $this->actingAs($owner);
    $created = $this->postJson('/api/v1/me/listings', ['type' => 'startup', 'name' => 'شركة جديدة'])->assertCreated();
    $id = $created->json('data.id');
    $doc = DirectorySamples::startup(['name_ar' => 'شركة جديدة', 'name_en' => 'New Co']);
    foreach ($doc as $section => $data) {
        $this->putJson("/api/v1/me/listings/{$id}/sections/{$section}", $data)->assertOk();
    }
    $this->putJson("/api/v1/me/listings/{$id}/sections/basics", ['sector' => 'not-a-sector'])->assertStatus(422);
    $this->putJson("/api/v1/me/listings/{$id}/sections/unknown", [])->assertNotFound();
    $state = $this->getJson("/api/v1/me/listings/{$id}")->assertOk();
    expect($state->json('data.completeness.percent'))->toBe(100)->and($state->json('data.can.submit'))->toBeFalse(); // not evaluated yet
    $this->postJson("/api/v1/me/listings/{$id}/submit", ['consent' => true])->assertStatus(422)->assertJsonPath('code', 'listing_not_eligible');

    $listing = Listing::query()->where('uuid', $id)->first();
    $listing->opportunity->forceFill(['status' => OpportunityStatus::Eligible])->save();
    $this->postJson("/api/v1/me/listings/{$id}/submit")->assertStatus(422)->assertJsonPath('code', 'consent_required');
    $this->postJson("/api/v1/me/listings/{$id}/submit", ['consent' => true])->assertOk()->assertJsonPath('data.review_state', 'in_review');
    $this->postJson('/api/v1/admin/listings/'.$id.'/publish')->assertForbidden();

    $staff = $this->staff('super_admin');

    $this->actingAs($staff);
    $this->getJson('/api/v1/admin/listings?state=in_review')->assertOk()->assertJsonPath('meta.counts.in_review', 1);
    $this->postJson('/api/v1/admin/listings/'.$id.'/publish', ['verified' => ['ask']])->assertOk()->assertJsonPath('data.path', '/startups/new-co');
    $this->getJson('/api/v1/directory/startups/new-co')->assertOk();
});

it('keeps the published version online while an edit waits, and drops the verified tag of a changed number', function (): void {
    $listing = $this->startup([], ['verified' => ['ask', 'funding']]);
    $owner = $listing->opportunity->owner;
    $this->actingAs($owner);
    $ask = DirectorySamples::startup()['ask'];
    $this->putJson('/api/v1/me/listings/'.$listing->uuid.'/sections/ask', ['min_ticket' => 400_000] + $ask)->assertOk()->assertJsonPath('data.review_state', 'draft');
    $this->getJson('/api/v1/me/listings/'.$listing->uuid.'/preview?as=affiliate')->assertOk()->assertJsonPath('data.ask.terms.min_ticket', 400000);
    expect($this->getJson('/api/v1/me/listings/'.$listing->uuid.'/preview?as=visitor')->json('data.ask.terms.locked'))->toBeTrue();

    $member = $this->member();
    $this->actingAs($member);
    $this->getJson('/api/v1/directory/startups/'.$listing->slug)->assertJsonPath('data.min_ticket', 250000);

    $this->actingAs($owner);
    $this->postJson('/api/v1/me/listings/'.$listing->uuid.'/submit', ['consent' => true])->assertOk();
    $this->actingAs($this->staff('super_admin'));
    $this->postJson('/api/v1/admin/listings/'.$listing->uuid.'/request-changes', ['note' => 'أرفق ما يثبت المبلغ'])->assertOk()->assertJsonPath('data.review_state', 'changes_requested')->assertJsonPath('data.status', 'published');
    $this->actingAs($owner);
    $this->postJson('/api/v1/me/listings/'.$listing->uuid.'/submit', ['consent' => true])->assertOk();
    $this->actingAs($this->staff('super_admin'));
    $this->postJson('/api/v1/admin/listings/'.$listing->uuid.'/publish')->assertOk();

    $this->actingAs($member);
    $res = $this->getJson('/api/v1/directory/startups/'.$listing->slug)->assertJsonPath('data.min_ticket', 400000);
    expect($res->json('data.ask_verified'))->toBeFalse()->and($this->getJson('/api/v1/directory/startups/'.$listing->slug.'/tabs/funding')->json('data.meta.verified'))->toBeTrue();
});

it('never lets a company open a field further than the council allows', function (): void {
    $listing = $this->startup();
    $this->actingAs($listing->opportunity->owner);
    $this->putJson('/api/v1/me/listings/'.$listing->uuid.'/visibility', ['levels' => ['results.revenue' => 'public', 'contact.founder' => 'public', 'team.members' => 'members']])->assertOk();
    Auth::forgetGuards();
    expect($this->getJson('/api/v1/directory/startups/'.$listing->slug.'/tabs/results')->json('data.revenue.locked'))->toBeTrue()
        ->and(plain($this->getJson('/api/v1/directory/startups/'.$listing->slug.'/tabs/contact')))->not->toContain('founder-secret')
        ->and($this->getJson('/api/v1/directory/startups/'.$listing->slug.'/tabs/team')->json('data.founders.locked'))->toBeTrue();
});

it('closes a round at once and reopens it through the council', function (): void {
    $listing = $this->startup();
    $this->actingAs($listing->opportunity->owner);
    $this->postJson('/api/v1/me/listings/'.$listing->uuid.'/close-round')->assertOk()->assertJsonPath('data.is_raising', false);
    $this->actingAs($this->member());
    $this->getJson('/api/v1/directory/startups/'.$listing->slug)->assertJsonPath('data.is_raising', false)->assertJsonPath('data.ask.terms', null);
    $this->getJson('/api/v1/directory/startups/'.$listing->slug)->assertJsonPath('data.actions.items.1.state', 'available');
});

it('stores files with versions and images under the folder of the profile only', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    $listing = $this->startup();
    $this->actingAs($listing->opportunity->owner);
    $pdf = fn (): UploadedFile => UploadedFile::fake()->createWithContent('deck.pdf', DirectoryDemoSeeder::simplePdf(['One']));
    $url = '/api/v1/me/listings/'.$listing->uuid.'/documents';
    $this->postJson($url, ['file' => $pdf(), 'type' => 'deck'])->assertCreated()->assertJsonPath('data.version', 1);
    $this->postJson($url, ['file' => $pdf(), 'type' => 'deck', 'allow_download' => true])->assertCreated()->assertJsonPath('data.version', 2);
    expect(collect($this->getJson($url)->json('data.documents'))->where('is_current', true))->toHaveCount(1);
    $this->postJson($url, ['file' => UploadedFile::fake()->create('deck.docx', 10, 'application/msword'), 'type' => 'deck'])->assertStatus(422);

    $path = $this->postJson('/api/v1/me/listings/'.$listing->uuid.'/images', ['image' => UploadedFile::fake()->image('logo.png', 300, 300)])->assertCreated()->json('data.path');
    expect($path)->toStartWith('listings/'.$listing->uuid.'/');
    $basics = DirectorySamples::startup()['basics'];
    $this->putJson('/api/v1/me/listings/'.$listing->uuid.'/sections/basics', ['logo' => $path] + $basics)->assertOk();
    $this->putJson('/api/v1/me/listings/'.$listing->uuid.'/sections/basics', ['logo' => 'avatars/someone-else.png'] + $basics)->assertStatus(422);
});

it('reviews company news and sends it to the media centre as an unpublished article', function (): void {
    $listing = $this->startup();
    $follower = $this->member();
    $this->actingAs($follower);
    $this->putJson('/api/v1/directory/listings/'.$listing->uuid.'/bookmark', ['kind' => 'follow'])->assertOk();
    $this->actingAs($listing->opportunity->owner);
    $url = '/api/v1/me/listings/'.$listing->uuid.'/updates';
    $this->postJson($url, ['type' => 'press', 'title_ar' => 'خبر صحفي', 'published_on' => today()->toDateString()])->assertStatus(422); // a press item needs its outlet and link
    $update = $this->postJson($url, ['type' => 'update', 'title_ar' => 'توقيع عقد جديد', 'body_ar' => 'نص', 'published_on' => today()->toDateString()])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
    expect(plain($this->getJson('/api/v1/directory/startups/'.$listing->slug.'/tabs/news')))->not->toContain('توقيع عقد');

    $this->actingAs($this->staff('super_admin'));
    $this->postJson("/api/v1/admin/listing-updates/{$update}/review", ['status' => 'published', 'to_media_centre' => true])->assertOk()->assertJsonPath('data.in_media_centre', true);
    expect(NewsPost::query()->latest('id')->first()->is_published)->toBeFalse()->and(ListingUpdate::query()->first()->status)->toBe('published')
        ->and(ListingAlert::query()->where('user_id', $follower->id)->count())->toBe(1);
    expect(plain($this->getJson('/api/v1/directory/startups/'.$listing->slug.'/tabs/news')))->toContain('توقيع عقد');
});

it('publishes weekly availability and turns it into meeting times', function (): void {
    $this->travelTo(now()->next('Sunday')->setTime(8, 0)); // slots closer than a day are not offered, so the day is fixed
    $listing = $this->startup();
    $this->actingAs($listing->opportunity->owner);
    $url = '/api/v1/me/listings/'.$listing->uuid.'/availability';
    $this->getJson($url)->assertJsonPath('data.is_default', true);
    $this->putJson($url, ['days' => [['weekday' => 2, 'from' => '13:00', 'to' => '12:00']], 'formats' => ['video']])->assertStatus(422);
    $this->putJson($url, ['days' => [['weekday' => 2, 'from' => '10:00', 'to' => '11:00']], 'formats' => ['in_person']])->assertStatus(422); // an address is needed
    $saved = $this->putJson($url, ['days' => [['weekday' => 2, 'from' => '10:00', 'to' => '11:00']], 'formats' => ['video']])->assertOk()->assertJsonPath('data.is_default', false);
    expect(count($saved->json('data.next_slots.0.slots')))->toBe(2);
    $this->actingAs($this->member());
    $days = $this->getJson('/api/v1/directory/startups/'.$listing->slug.'/slots')->assertOk()->json('data.days');
    expect(collect($days)->every(fn (array $d): bool => Carbon\Carbon::parse($d['date'])->dayOfWeek === 2))->toBeTrue();
    Auth::forgetGuards();
    $this->getJson('/api/v1/directory/startups/'.$listing->slug.'/slots')->assertForbidden();
});

it('reports anonymous insights and hides small groups', function (): void {
    $listing = $this->startup();
    foreach ([1, 2, 3] as $_) {
        $this->actingAs($this->member());
        $this->postJson('/api/v1/directory/startups/'.$listing->slug.'/view')->assertNoContent();
    }
    $this->actingAs($this->partner());
    $this->postJson('/api/v1/directory/startups/'.$listing->slug.'/view')->assertNoContent();
    $this->actingAs($listing->opportunity->owner);
    $report = $this->getJson('/api/v1/me/listings/'.$listing->uuid.'/insights?days=30')->assertOk()->assertJsonPath('data.totals.views', 4);
    $tiers = collect($report->json('data.by_tier'));
    expect($tiers->firstWhere('key', 'affiliate')['count'])->toBe(3)->and($tiers->firstWhere('key', 'partner')['count'])->toBeNull();
    $this->getJson('/api/v1/me/listings/'.$listing->uuid.'/dashboard')->assertOk()->assertJsonPath('data.views.this_month', 4);
});

it('reminds a company of old numbers once and announces an opportunity when it opens to all', function (): void {
    $listing = $this->startup();
    $listing->forceFill(['data_updated_at' => now()->subDays(200)])->save();
    $this->artisan('sciis:listing-upkeep')->assertSuccessful();
    $this->artisan('sciis:listing-upkeep')->assertSuccessful();
    Notification::assertSentToTimes($listing->opportunity->owner, ListingNotification::class, 2); // published + stale
    $this->getJson('/api/v1/directory/startups/'.$listing->slug)->assertJsonPath('data.stale', true);
    $this->actingAs($listing->opportunity->owner);
    $this->postJson('/api/v1/me/listings/'.$listing->uuid.'/confirm-data')->assertOk()->assertJsonPath('data.is_stale', false);
});

// ------------------------------------------------------------------ members' network and closed events

it('lists only members who agreed, hides contacts and passes introductions through the council', function (): void {
    $listed = $this->member();
    $listed->investorProfile()->firstOrCreate([])->update(['directory_opt_in' => true, 'directory_bio' => 'مهتم بالتعليم', 'focus_areas' => ['education']]);
    $this->member(); // did not agree
    $me = $this->partner();
    $this->actingAs($me);
    $res = $this->getJson('/api/v1/investor/network/members')->assertOk()->assertJsonCount(1, 'data');
    expect(plain($res))->not->toContain($listed->email);
    $this->postJson('/api/v1/investor/network/introductions', ['member_id' => $listed->uuid])->assertStatus(422)->assertJsonPath('code', 'not_listed');
    $this->putJson('/api/v1/investor/directory/settings', ['directory_opt_in' => true])->assertOk();
    $this->actingAs($me->refresh());
    $this->postJson('/api/v1/investor/network/introductions', ['member_id' => $listed->uuid, 'note' => 'تعارف'])->assertCreated();
    $this->postJson('/api/v1/investor/network/introductions', ['member_id' => $listed->uuid])->assertStatus(422);
    $intro = MemberIntroduction::query()->first();
    $this->actingAs($this->staff('super_admin'));
    $this->getJson('/api/v1/admin/introductions')->assertOk()->assertJsonPath('data.0.target.email', $listed->email);
    $this->patchJson('/api/v1/admin/introductions/'.$intro->uuid, ['status' => 'arranged', 'council_note' => 'الأحد 10 صباحًا'])->assertOk();
    $this->actingAs($me);
    $this->getJson('/api/v1/investor/network/introductions')->assertJsonPath('data.0.status', 'arranged');

    app(SettingsService::class)->set('network.affiliate_limit', 1);
    $this->actingAs($this->member());
    $this->getJson('/api/v1/investor/network/members')->assertJsonCount(1, 'data')->assertJsonPath('meta.limited', true);
});

it('shows closed events to the members they are for and to nobody else', function (): void {
    $event = fn (string $slug, string $audience): Event => Event::query()->create(['slug' => $slug, 'title_ar' => 'لقاء '.$slug, 'title_en' => $slug, 'is_published' => true, 'published_at' => now(), 'starts_at' => now()->addDays(9), 'audience' => $audience, 'registration_enabled' => true]);
    $event('open', 'public');
    $event('closed', 'members');
    $event('top', 'partners');

    expect($this->getJson('/api/v1/public/events')->assertOk()->json('data.*.slug'))->toBe(['open']);
    $this->getJson('/api/v1/public/events/closed')->assertNotFound();
    $this->getJson('/api/v1/public/events/closed/registration')->assertNotFound();
    $this->postJson('/api/v1/public/events/top/registrations', ['name' => 'زائر الموقع', 'email' => 'x@example.com', 'phone' => '+966501112299'])->assertNotFound();

    $this->actingAs($this->member());
    expect($this->getJson('/api/v1/investor/network/events')->assertOk()->json('data.*.slug'))->toBe(['open', 'closed']);
    $this->getJson('/api/v1/public/events/closed/registration')->assertOk();
    $this->getJson('/api/v1/public/events/top/registration')->assertNotFound();
    $this->actingAs($this->partner());
    expect($this->getJson('/api/v1/investor/network/events')->json('data.*.slug'))->toBe(['open', 'closed', 'top']);
});

it('answers the static shell for published profiles and never confirms a partners-only opportunity', function (): void {
    $startup = $this->startup();
    $open = $this->opportunityListing();
    $hidden = $this->opportunityListing('waqf', ['name_ar' => 'خاص', 'name_en' => 'Private'], ['audience' => Listing::AUDIENCE_PARTNERS]);
    $this->get('/startups/'.$startup->slug)->assertOk();
    $this->get('/en/startups/'.$startup->slug)->assertOk();
    $this->get('/startups/none')->assertNotFound();
    $this->get('/opportunities/real-estate/'.$open->slug)->assertOk();
    $this->get('/en/opportunities/real-estate/'.$open->slug)->assertOk();
    $this->get('/opportunities/waqf/'.$open->slug)->assertNotFound();
    $this->get('/opportunities/waqf/'.$hidden->slug)->assertNotFound();
});

it('creates a directory profile from an existing application for the council', function (): void {
    $application = Opportunity::factory()->eligible()->create();
    $this->actingAs($this->staff('super_admin'));
    $this->getJson('/api/v1/admin/listings/candidates')->assertOk()->assertJsonPath('data.0.id', $application->uuid);
    $this->postJson('/api/v1/admin/listings', ['application_id' => $application->uuid, 'type' => 'opportunity', 'category' => 'real_estate'])->assertCreated()->assertJsonPath('data.status', 'draft');
    $this->getJson('/api/v1/admin/listings/candidates')->assertJsonCount(0, 'data');
    $this->actingAs($this->member());
    $this->getJson('/api/v1/admin/listings')->assertForbidden();
    expect(Membership::query()->count())->toBeGreaterThan(0)->and(MembershipTier::cases())->toHaveCount(2);
});

it('tags a contact message sent from a listing and ignores unknown listings', function (): void {
    $listing = $this->startup();
    $payload = ['category' => 'other', 'name' => 'زائر', 'email' => 'v@example.test', 'message' => 'أرغب بمعرفة المزيد عن هذه الشركة.'];

    $ref = $this->postJson('/api/v1/public/contact', $payload + ['listing' => $listing->uuid])->assertCreated()->json('data.reference_no');
    expect(ContactMessage::query()->where('reference_no', $ref)->value('message'))->toStartWith(__('listings.contact_message', ['name' => $listing->displayName()]));

    $ref2 = $this->postJson('/api/v1/public/contact', $payload + ['listing' => (string) Str::uuid()])->assertCreated()->json('data.reference_no');
    expect(ContactMessage::query()->where('reference_no', $ref2)->value('message'))->toBe($payload['message']);

    $this->postJson('/api/v1/public/contact', $payload + ['listing' => 'not-a-uuid'])->assertStatus(422)->assertJsonValidationErrors('listing');
});

it('publishes the membership terms and founding seats in the directory options', function (): void {
    app(SettingsService::class)->set('membership.affiliate_fee', 12000);
    $this->getJson('/api/v1/directory/options')->assertOk()
        ->assertJsonPath('data.membership.affiliate_fee', 12000)
        ->assertJsonStructure(['data' => ['membership' => ['affiliate_fee', 'partner_minimum', 'founding_free', 'benefits_approved'], 'founding' => ['seats', 'min', 'taken']]]);
});

it('labels opportunity requests as memo and meeting', function (): void {
    expect(ListingRequestType::Deck->labelFor(ListingType::Opportunity))->toBe(__('enums.listing_request_type_opportunity.deck'))
        ->and(ListingRequestType::Deck->labelFor(ListingType::Startup))->toBe(ListingRequestType::Deck->label())
        ->and(ListingRequestType::Interest->labelFor(ListingType::Opportunity))->toBe(ListingRequestType::Interest->label());
});
