<?php

declare(strict_types=1);

use App\Http\Middleware\PlatformTime;
use App\Models\Event;
use App\Models\Meeting;
use App\Models\Opportunity;
use Illuminate\Support\Facades\Notification;

/**
 * Every time the platform keeps is Riyadh wall time. A browser sends 12:00 in Riyadh as "…T09:00:00.000Z"; stored
 * as it came it became 09:00, three hours early. The moment must survive whatever offset it arrives with.
 */
beforeEach(function (): void {
    config(['sciis.two_factor.enforce_for_staff' => false]);
});

it('rewrites a moment to the platform offset and leaves everything else alone', function (): void {
    expect(PlatformTime::toPlatform('2027-01-04T09:00:00.000Z'))->toBe('2027-01-04T12:00:00+03:00')
        ->and(PlatformTime::toPlatform('2027-01-04T09:00Z'))->toBe('2027-01-04T12:00:00+03:00')
        ->and(PlatformTime::toPlatform('2027-01-04T12:00:00+03:00'))->toBe('2027-01-04T12:00:00+03:00')
        ->and(PlatformTime::toPlatform('2027-01-04T23:30:00-05:00'))->toBe('2027-01-05T07:30:00+03:00')
        ->and(PlatformTime::toPlatform('2027-02-30T09:00:00Z'))->toBeNull();

    // no offset: already Riyadh time, so the request keeps it as typed; so does plain text and a date alone
    $this->actingAs($this->staff('super_admin'), 'api');
    $this->postJson('/api/v1/admin/content/events', ['title_ar' => 'لقاء بلا إزاحة', 'title_en' => 'Plain time', 'starts_at' => '2027-01-04T12:00', 'location' => '2027-01-04T09:00:00Z قاعة'])->assertCreated();
    $event = Event::query()->where('slug', 'plain-time')->firstOrFail();
    expect($event->getRawOriginal('starts_at'))->toBe('2027-01-04 12:00:00')->and($event->location)->toBe('2027-01-04T09:00:00Z قاعة');
});

it('keeps the hour of an event and of its registration deadline when the browser sends UTC', function (): void {
    $this->actingAs($this->staff('super_admin'), 'api');

    // 16:00 in Riyadh, sent the way a browser's toISOString() sends it
    $this->postJson('/api/v1/admin/content/events', ['title_ar' => 'لقاء المساء', 'title_en' => 'Evening meeting', 'is_published' => true, 'starts_at' => '2027-01-05T13:00:00.000Z', 'ends_at' => '2027-01-05T15:00:00.000Z'])
        ->assertCreated()->assertJsonPath('data.starts_at', '2027-01-05T16:00:00+03:00')->assertJsonPath('data.ends_at', '2027-01-05T18:00:00+03:00');
    $event = Event::query()->where('slug', 'evening-meeting')->firstOrFail();
    expect($event->getRawOriginal('starts_at'))->toBe('2027-01-05 16:00:00');

    $this->putJson("/api/v1/admin/events/{$event->id}/registration-settings", ['enabled' => true, 'deadline' => '2027-01-04T09:00:00.000Z'])->assertOk();
    expect($event->refresh()->getRawOriginal('registration_deadline'))->toBe('2027-01-04 12:00:00');

    // an end that is earlier than the start in real time is still refused, whatever the offsets say
    $this->patchJson("/api/v1/admin/content/events/{$event->id}", ['starts_at' => '2027-01-05T16:00:00+03:00', 'ends_at' => '2027-01-05T12:30:00.000Z'])
        ->assertStatus(422)->assertJsonValidationErrors(['ends_at']);
});

it('schedules a meeting at the hour the organiser chose', function (): void {
    Notification::fake();
    $owner = $this->entrepreneur();
    $investor = $this->approvedInvestor();
    $opportunity = Opportunity::factory()->eligible()->create(['owner_user_id' => $owner->id]);
    $day = now()->addDays(20)->format('Y-m-d');

    $this->actingAs($this->staff('super_admin'), 'api');
    $this->postJson('/api/v1/admin/meetings', [
        'opportunity_uuid' => $opportunity->uuid, 'title' => 'اجتماع تعارف', 'participant_user_ids' => [$owner->id, $investor->id],
        'starts_at' => "{$day}T09:00:00.000Z", 'ends_at' => "{$day}T10:00:00.000Z", // 12:00 to 13:00 in Riyadh
    ])->assertCreated();

    $meeting = Meeting::query()->latest('id')->firstOrFail();
    expect($meeting->getRawOriginal('starts_at'))->toBe("{$day} 12:00:00")->and($meeting->getRawOriginal('ends_at'))->toBe("{$day} 13:00:00")
        ->and($meeting->starts_at->toIso8601String())->toBe("{$day}T12:00:00+03:00");
});
