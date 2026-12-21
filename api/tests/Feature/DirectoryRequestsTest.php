<?php

declare(strict_types=1);

use App\Enums\ListingDocumentType;
use App\Enums\MembershipTier;
use App\Models\Consent;
use App\Models\DocumentShare;
use App\Models\Interest;
use App\Models\Listing;
use App\Models\ListingRequest;
use App\Models\Meeting;
use App\Models\TaxonomyTerm;
use App\Models\User;
use App\Notifications\ListingRequestNotification;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsListings;

uses(BuildsListings::class);

beforeEach(function (): void {
    Notification::fake();
    // Sunday morning: working days and slots are the same on every run.
    $this->travelTo(now('Asia/Riyadh')->next('Sunday')->setTime(9, 0));
    $this->listing = $this->startup();
    $this->owner = $this->listing->opportunity->owner;
    $this->investor = $this->member();
});

function deckRequest($test, ?User $by = null, ?Listing $listing = null): string
{
    $test->actingAs($by ?? $test->investor);

    return $test->postJson('/api/v1/directory/listings/'.($listing ?? $test->listing)->uuid.'/requests', ['type' => 'deck', 'note' => 'مهتم'] + ['consent_confidentiality' => true, 'consent_identity' => true])->assertCreated()->json('data.id');
}

function pitchRequest($test, ?User $by = null): string
{
    $test->actingAs($by ?? $test->investor);

    return $test->postJson('/api/v1/directory/listings/'.$test->listing->uuid.'/requests', ['type' => 'pitch', 'format' => 'video', 'slots' => $test->slots($test->listing), 'topics' => ['impact'], 'consent_confidentiality' => true, 'consent_identity' => true])->assertCreated()->json('data.id');
}

it('keeps the investor anonymous until the company accepts, then shows each side the other', function (): void {
    $this->deck($this->listing);
    $id = deckRequest($this);

    $this->actingAs($this->owner);
    $inbox = $this->getJson('/api/v1/me/listings/'.$this->listing->uuid.'/requests')->assertOk()->assertJsonPath('meta.waiting.deck', 1);
    expect($inbox->json('data.0.investor.identity'))->toBeNull()->and($inbox->json('data.0.investor.summary.tier.key'))->toBe('affiliate');
    expect(plain($inbox))->not->toContain($this->investor->name)->not->toContain($this->investor->email);

    $accepted = $this->postJson("/api/v1/me/listing-requests/{$id}/accept", ['access_days' => 7])->assertOk()->assertJsonPath('data.status', 'accepted');
    expect($accepted->json('data.investor.identity.email'))->toBe($this->investor->email);
    Notification::assertSentTo($this->investor, ListingRequestNotification::class);

    $this->actingAs($this->investor);
    $mine = $this->getJson("/api/v1/investor/directory/requests/{$id}")->assertOk();
    expect($mine->json('data.company_contact.email'))->toBe('founder-secret@example.com')->and($mine->json('data.deck.active'))->toBeTrue();
    expect(plain($this->getJson('/api/v1/directory/startups/'.$this->listing->slug.'/tabs/contact')))->toContain('founder-secret@example.com');
    // …and only to this investor.
    $this->actingAs($this->member());
    expect(plain($this->getJson('/api/v1/directory/startups/'.$this->listing->slug.'/tabs/contact')))->not->toContain('founder-secret');
    $this->getJson("/api/v1/investor/directory/requests/{$id}")->assertNotFound();
});

it('needs both consents once per company and keeps them with their version', function (): void {
    $this->actingAs($this->investor);
    $url = '/api/v1/directory/listings/'.$this->listing->uuid.'/requests';
    $this->postJson($url, ['type' => 'deck'])->assertStatus(422);
    $this->postJson($url, ['type' => 'deck', 'consent_confidentiality' => true])->assertStatus(422);
    $id = $this->postJson($url, ['type' => 'deck'] + $this->consents())->assertCreated()->json('data.id');
    expect(Consent::query()->where('user_id', $this->investor->id)->whereIn('type', ['deck_confidentiality', 'identity_share'])->pluck('version')->all())->toBe(['1.0', '1.0']);
    expect(collect($this->getJson("/api/v1/investor/directory/requests/{$id}")->json('data.timeline'))->whereNotNull('consent'))->toHaveCount(2);

    // Already given for this company: the pitch does not ask again.
    $this->postJson($url, ['type' => 'pitch', 'format' => 'video', 'slots' => $this->slots($this->listing, 1)])->assertCreated();
    app(SettingsService::class)->set('requests.consent_version', '2.0');
    $this->getJson('/api/v1/directory/startups/'.$this->listing->slug)->assertJsonPath('data.consents', ['confidentiality' => true, 'identity' => true]);
});

it('limits affiliates per month and leaves partners without a limit', function (): void {
    app(SettingsService::class)->set('requests.affiliate_deck_quota', 1);
    $second = $this->startup(['name_ar' => 'شركة ثانية', 'name_en' => 'Second']);
    deckRequest($this);
    $this->postJson('/api/v1/directory/listings/'.$second->uuid.'/requests', ['type' => 'deck'] + $this->consents())->assertStatus(422)->assertJsonPath('code', 'quota');
    $this->getJson('/api/v1/directory/startups/'.$second->slug)->assertJsonPath('data.actions.items.0.state', 'quota')->assertJsonPath('data.actions.items.0.quota.remaining', 0);

    $partner = $this->partner();
    deckRequest($this, $partner);
    deckRequest($this, $partner, $second);
    $this->getJson('/api/v1/directory/startups/'.$second->slug)->assertJsonPath('data.actions.items.0.state', 'open');

    $this->travel(1)->months();
    $this->actingAs($this->investor);
    $this->getJson('/api/v1/directory/startups/'.$second->slug)->assertJsonPath('data.actions.items.0.quota.remaining', 1);
});

it('refuses a second open request and a new one too soon after a decline', function (): void {
    $id = deckRequest($this);
    $url = '/api/v1/directory/listings/'.$this->listing->uuid.'/requests';
    $this->postJson($url, ['type' => 'deck'] + $this->consents())->assertStatus(409)->assertJsonPath('code', 'already_open');
    $this->actingAs($this->owner);
    $reason = TaxonomyTerm::query()->group('decline_reasons')->first();
    $this->postJson("/api/v1/me/listing-requests/{$id}/decline", ['reason_id' => $reason->id])->assertOk()->assertJsonPath('data.status', 'declined')->assertJsonPath('data.investor.identity', null);

    $this->actingAs($this->investor);
    $this->postJson($url, ['type' => 'deck'] + $this->consents())->assertStatus(422)->assertJsonPath('code', 'wait');
    $this->getJson("/api/v1/investor/directory/requests/{$id}")->assertJsonPath('data.next.key', 'rerequest_after')->assertJsonPath('data.decline.reason', $reason->label());
    $this->travel(91)->days();
    $this->postJson($url, ['type' => 'deck'] + $this->consents())->assertCreated();
});

it('streams the deck only through a signed short session, stamped with the viewer, and stops after revocation', function (): void {
    $this->deck($this->listing);
    $id = deckRequest($this);
    $this->actingAs($this->owner);
    $share = $this->postJson("/api/v1/me/listing-requests/{$id}/accept")->assertOk()->json('data.deck.id');

    // Somebody else, even a partner, gets nothing.
    $this->actingAs($this->partner());
    $this->postJson("/api/v1/directory/shares/{$share}/session")->assertNotFound();

    $this->actingAs($this->investor);
    $session = $this->postJson("/api/v1/directory/shares/{$share}/session")->assertOk()->assertJsonPath('data.download_url', null);
    expect($session->json('data.watermark'))->toContain($this->investor->name);
    $url = $session->json('data.url');
    $stream = $this->get($url)->assertOk()->assertHeader('X-Watermarked', '1')->assertHeader('Content-Type', 'application/pdf');
    expect($stream->getContent())->toStartWith('%PDF')->and($stream->headers->get('Cache-Control'))->toContain('no-store');
    $this->get($url.'&dl=1')->assertForbidden(); // the signature covers the parameters
    $this->postJson("/api/v1/directory/shares/{$share}/pages", ['pages' => [1, 2, 2]])->assertNoContent();

    $this->actingAs($this->owner);
    $docs = $this->getJson('/api/v1/me/listings/'.$this->listing->uuid.'/documents')->assertOk();
    expect($docs->json('data.shares.0.open_count'))->toBe(1)->and($docs->json('data.shares.0.pages_viewed'))->toBe(2)->and($docs->json('data.shares.0.page_views_total'))->toBe(3)->and($docs->json('data.shares.0'))->not->toHaveKey('page_views');
    $this->postJson("/api/v1/me/document-shares/{$share}/revoke")->assertOk()->assertJsonPath('data.active', false);

    $this->get($url)->assertForbidden();
    $this->actingAs($this->investor);
    $this->postJson("/api/v1/directory/shares/{$share}/session")->assertStatus(410);
});

it('gives a download address only when the company allows it, and ends access after the agreed days', function (): void {
    $this->deck($this->listing, download: true);
    $id = deckRequest($this);
    $this->actingAs($this->owner);
    $share = $this->postJson("/api/v1/me/listing-requests/{$id}/accept", ['access_days' => 3])->json('data.deck.id');
    $this->actingAs($this->investor);
    $download = $this->postJson("/api/v1/directory/shares/{$share}/session")->assertOk()->json('data.download_url');
    expect($this->get($download)->assertOk()->headers->get('Content-Disposition'))->toContain('attachment');

    $this->travel(4)->days();
    $this->postJson("/api/v1/directory/shares/{$share}/session")->assertStatus(410);
    $this->getJson("/api/v1/investor/directory/requests/{$id}")->assertJsonPath('data.status', 'completed');
});

it('asks the company for a deck before a deck request can be accepted', function (): void {
    $id = deckRequest($this);
    $this->actingAs($this->owner);
    $this->postJson("/api/v1/me/listing-requests/{$id}/accept")->assertStatus(422)->assertJsonPath('code', 'no_deck');
});

it('opens a members-only file to members and nobody else', function (): void {
    $document = $this->deck($this->listing, type: ListingDocumentType::Summary, access: 'members');
    $url = '/api/v1/directory/listings/'.$this->listing->uuid.'/documents/'.$document->uuid.'/session';
    $this->postJson($url)->assertUnauthorized();
    $this->actingAs($this->registeredInvestor());
    $this->postJson($url)->assertForbidden();
    $this->actingAs($this->investor);
    $this->get($this->postJson($url)->assertOk()->json('data.url'))->assertOk();
    $request = $this->deck($this->listing);
    $this->postJson('/api/v1/directory/listings/'.$this->listing->uuid.'/documents/'.$request->uuid.'/session')->assertNotFound();
});

it('sends a pitch to the council first, then to the company, and books the chosen time', function (): void {
    $id = pitchRequest($this);
    $this->actingAs($this->owner);
    $this->getJson('/api/v1/me/listings/'.$this->listing->uuid.'/requests')->assertJsonPath('meta.total', 0);
    $this->getJson("/api/v1/me/listing-requests/{$id}")->assertNotFound();

    $coordinator = $this->staff('super_admin');
    $this->actingAs($coordinator);
    $this->getJson('/api/v1/admin/listing-requests?status=in_review')->assertOk()->assertJsonPath('meta.counts.in_review', 1)->assertJsonPath('data.0.investor.identity.email', $this->investor->email);
    $this->postJson("/api/v1/admin/listing-requests/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'awaiting_startup');

    $this->actingAs($this->owner);
    $slot = $this->getJson("/api/v1/me/listing-requests/{$id}")->assertOk()->json('data.slots.1');
    $this->postJson("/api/v1/me/listing-requests/{$id}/accept", ['slot' => now()->addDays(40)->toIso8601String()])->assertStatus(422);
    $booked = $this->postJson("/api/v1/me/listing-requests/{$id}/accept", ['slot' => $slot])->assertOk()->assertJsonPath('data.status', 'scheduled');
    expect($booked->json('data.investor.identity.name'))->toBe($this->investor->name);
    expect(Meeting::query()->count())->toBe(1)->and(Meeting::query()->first()->participants()->pluck('user_id')->all())->toContain($this->investor->id, $this->owner->id);
    // The booked time is no longer offered to others.
    expect($this->slots($this->listing, 500))->not->toContain($slot);
});

it('lets the council stop a pitch, with the reason, without counting it', function (): void {
    $id = pitchRequest($this);
    $this->actingAs($this->staff('super_admin'));
    $this->postJson("/api/v1/admin/listing-requests/{$id}/reject", ['reason' => 'ملف المستثمر غير مكتمل'])->assertOk()->assertJsonPath('data.status', 'rejected');
    $this->actingAs($this->investor);
    $this->getJson('/api/v1/investor/directory/requests')->assertJsonPath('meta.quotas.pitch.used', 0)->assertJsonPath('data.0.decline.note', 'ملف المستثمر غير مكتمل');
});

it('negotiates another time, reschedules inside the window and cancels', function (): void {
    app(SettingsService::class)->set('requests.pitch_review', 'none');
    $id = pitchRequest($this);
    $slots = $this->slots($this->listing, 40);

    $this->actingAs($this->owner);
    $this->postJson("/api/v1/me/listing-requests/{$id}/propose", ['start' => $slots[20]])->assertOk()->assertJsonPath('data.can.accept', false);
    $this->actingAs($this->investor);
    $this->getJson("/api/v1/investor/directory/requests/{$id}")->assertJsonPath('data.next.key', 'awaiting_investor')->assertJsonPath('data.can.confirm', true);
    $this->postJson("/api/v1/investor/directory/requests/{$id}/confirm", ['accept' => true])->assertOk()->assertJsonPath('data.status', 'scheduled');

    // Rescheduling keeps the confirmed time until the other side agrees.
    $this->postJson("/api/v1/investor/directory/requests/{$id}/propose", ['start' => $slots[30]])->assertOk()->assertJsonPath('data.status', 'scheduled');
    $before = ListingRequest::query()->first()->starts_at;
    $this->actingAs($this->owner);
    $this->postJson("/api/v1/me/listing-requests/{$id}/confirm", ['accept' => true])->assertOk();
    expect(ListingRequest::query()->first()->starts_at->equalTo($before))->toBeFalse()->and(Meeting::query()->count())->toBe(1);

    $this->travelTo(ListingRequest::query()->first()->starts_at->copy()->subHours(2));
    $this->postJson("/api/v1/me/listing-requests/{$id}/cancel")->assertStatus(422)->assertJsonPath('code', 'too_late');
    $this->travelTo(ListingRequest::query()->first()->starts_at->copy()->subHours(30));
    $this->postJson("/api/v1/me/listing-requests/{$id}/cancel", ['note' => 'ظرف طارئ'])->assertOk()->assertJsonPath('data.status', 'cancelled');
});

it('records feedback on both sides, shares it by choice and connects two interested parties', function (): void {
    app(SettingsService::class)->set('requests.pitch_review', 'none');
    $id = pitchRequest($this);
    $this->actingAs($this->owner);
    $this->postJson("/api/v1/me/listing-requests/{$id}/accept", ['slot' => $this->getJson("/api/v1/me/listing-requests/{$id}")->json('data.slots.0')])->assertOk();

    $this->actingAs($this->investor);
    $this->postJson("/api/v1/investor/directory/requests/{$id}/feedback", ['outcome' => 'interested'])->assertStatus(422);
    $this->travelTo(ListingRequest::query()->first()->ends_at->copy()->addHour());
    $this->postJson("/api/v1/investor/directory/requests/{$id}/feedback", ['outcome' => 'interested', 'private_note' => 'ملاحظة خاصة بي', 'share_outcome' => false])->assertOk()->assertJsonPath('data.status', 'completed');

    $this->actingAs($this->owner);
    $seen = $this->getJson("/api/v1/me/listing-requests/{$id}")->assertOk();
    expect($seen->json('data.feedback.theirs'))->toBeNull()->and(plain($seen))->not->toContain('ملاحظة خاصة بي');
    $this->postJson("/api/v1/me/listing-requests/{$id}/feedback", ['outcome' => 'interested'])->assertOk()->assertJsonPath('data.feedback.theirs.outcome.key', 'interested');
    expect(ListingRequest::query()->first()->connected_at)->not->toBeNull();

    $this->actingAs($this->investor);
    $this->postJson("/api/v1/investor/directory/requests/{$id}/follow-up", ['format' => 'video', 'slots' => $this->slots($this->listing, 1)])->assertCreated()->assertJsonPath('data.status', 'awaiting_startup')->assertJsonPath('data.follow_up_of', $id);
    $this->getJson('/api/v1/investor/impact')->assertOk()->assertJsonPath('data.totals.projects', 1);
});

it('marks a missed meeting and expires unanswered requests after five working days', function (): void {
    app(SettingsService::class)->set('requests.pitch_review', 'none');
    $this->deck($this->listing);
    $deck = deckRequest($this);
    $pitch = pitchRequest($this);
    $this->actingAs($this->owner);
    $this->postJson("/api/v1/me/listing-requests/{$pitch}/accept", ['slot' => $this->getJson("/api/v1/me/listing-requests/{$pitch}")->json('data.slots.0')])->assertOk();

    // Sunday + 5 working days = next Sunday: Friday and Saturday do not count.
    $this->travel(6)->days();
    $this->artisan('sciis:listing-requests')->assertSuccessful();
    expect(ListingRequest::query()->where('uuid', $deck)->first()->status->value)->toBe('awaiting_startup');
    $this->postJson("/api/v1/me/listing-requests/{$pitch}/no-show")->assertOk()->assertJsonPath('data.status', 'no_show');
    $this->travel(2)->days();
    $this->artisan('sciis:listing-requests')->assertSuccessful();
    expect(ListingRequest::query()->where('uuid', $deck)->first()->status->value)->toBe('expired');
    $this->postJson("/api/v1/me/listing-requests/{$deck}/accept")->assertStatus(422);
});

it('turns an accepted interest into the existing interest file of the opportunity', function (): void {
    $listing = $this->opportunityListing();
    $this->actingAs($this->investor);
    $id = $this->postJson('/api/v1/directory/listings/'.$listing->uuid.'/requests', ['type' => 'interest', 'ticket_amount' => 1_500_000] + $this->consents())->assertCreated()->assertJsonPath('data.ticket_amount', 1500000)->json('data.id');
    $this->actingAs($listing->opportunity->owner);
    $this->postJson("/api/v1/me/listing-requests/{$id}/accept")->assertOk();
    expect(Interest::query()->where('investor_user_id', $this->investor->id)->where('opportunity_id', $listing->opportunity_id)->count())->toBe(1);
    $this->actingAs($this->investor);
    $this->getJson("/api/v1/investor/directory/requests/{$id}")->assertJsonPath('data.opportunity_file.path', '/app/opportunities/'.$listing->opportunity->uuid);
});

it('answers several requests at once and reports the ones that could not be answered', function (): void {
    $this->deck($this->listing);
    $one = deckRequest($this);
    $two = deckRequest($this, $this->partner());
    $pitch = pitchRequest($this, $partner = $this->partner());
    $this->actingAs($this->staff('super_admin'));
    $this->postJson("/api/v1/admin/listing-requests/{$pitch}/approve")->assertOk();
    $this->actingAs($this->owner);
    $res = $this->postJson('/api/v1/me/listings/'.$this->listing->uuid.'/requests/bulk', ['ids' => [$one, $two, $pitch], 'action' => 'accept'])->assertOk()->assertJsonPath('data.done', 2);
    expect($res->json('data.failed.0.id'))->toBe($pitch)->and(DocumentShare::query()->count())->toBe(2);
    expect($partner->membership->effectiveTier())->toBe(MembershipTier::Partner);
});

it('keeps requests of one company away from another company', function (): void {
    $id = deckRequest($this);
    $this->actingAs($this->entrepreneur());
    $this->getJson("/api/v1/me/listing-requests/{$id}")->assertNotFound();
    $this->postJson("/api/v1/me/listing-requests/{$id}/accept")->assertNotFound();
    $this->getJson('/api/v1/me/listings/'.$this->listing->uuid)->assertNotFound();
});

it('shows the company only what the investor agreed to share in the anonymous summary', function (): void {
    $this->investor->investorProfile()->firstOrCreate([])->update(['focus_areas' => ['tech'], 'annual_amount' => 700_000, 'investor_kind' => 'family_office']);
    $this->actingAs($this->investor->refresh());
    $this->putJson('/api/v1/investor/directory/settings', ['request_privacy' => ['ticket' => false, 'sectors' => true, 'regions' => true]])->assertOk()->assertJsonPath('data.company_sees.ticket', null)->assertJsonPath('data.company_sees.focus.0', 'تقني');
    $id = deckRequest($this, $this->investor);
    $this->actingAs($this->owner);
    $this->getJson("/api/v1/me/listing-requests/{$id}")->assertJsonPath('data.investor.summary.ticket', null)->assertJsonPath('data.investor.summary.kind', 'مكتب عائلي');
});
