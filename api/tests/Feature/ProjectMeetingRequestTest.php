<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Page;
use App\Models\PortfolioProject;
use App\Models\ProjectMeetingRequest;
use App\Models\User;
use App\Services\SettingsService;
use Spatie\Permission\Models\Role;

/**
 * «اطلب لقاءً تعريفيًا» — a visitor of «مشاريعنا» asks for a meeting about one project and leaves a mobile number and an
 * e-mail; the council's team reads the requests in admin → «طلبات اللقاءات التعريفية». All numbers and addresses here
 * are invented.
 */
beforeEach(function (): void {
    config(['sciis.features.english' => true]);
    PortfolioProject::query()->delete();
    $this->project = PortfolioProject::query()->create(['slug' => 'craft-house', 'name_ar' => 'بيت الحرف التجريبي', 'name_en' => 'Trial Craft House', 'sort' => 1]);
    $this->other = PortfolioProject::query()->create(['slug' => 'trip-club', 'name_ar' => 'نادي الرحلات التجريبي', 'sort' => 2]);
    $this->url = '/api/v1/public/portfolio/craft-house/meeting-requests';
    $this->ask = ['phone' => '0550000071', 'email' => 'visitor@example.com'];
});

function meetingStaff(string ...$permissions): User
{
    $user = User::factory()->create(['type' => 'staff']);
    $role = Role::create(['name' => 'meet_'.$user->id, 'guard_name' => 'api']);
    $role->givePermissionTo($permissions);
    $user->assignRole($role);

    return $user;
}

it('keeps a visitor request with the number as the world dials it, and tells the team', function (): void {
    $content = meetingStaff('settings.manage');
    $desk = meetingStaff('calls.manage');
    $else = meetingStaff('reports.view');

    $this->postJson($this->url, $this->ask, ['Accept-Language' => 'ar'])->assertCreated()->assertJsonPath('message', __('messages.project_meeting.received', [], 'ar'));

    $row = ProjectMeetingRequest::query()->sole();
    expect($row->portfolio_project_id)->toBe($this->project->id)->and($row->project_name)->toBe('بيت الحرف التجريبي')
        ->and($row->phone)->toBe('+966550000071')->and($row->email)->toBe('visitor@example.com')
        ->and($row->status)->toBe('new')->and($row->times)->toBe(1)->and($row->locale)->toBe('ar')->and($row->requested_at)->not->toBeNull();

    // the people who run the content and the call desk hear of it; nobody else does
    expect($content->notifications()->count())->toBe(1)->and($desk->notifications()->count())->toBe(1)->and($else->notifications()->count())->toBe(0);
    $note = $content->notifications()->first()->data;
    expect($note['type'])->toBe('project_meeting.requested')->and($note['link'])->toBe('/app/admin/project-meetings')
        ->and($note['body'])->toContain('بيت الحرف التجريبي')
        // the number and the address stay on the requests screen
        ->and(json_encode($note, JSON_UNESCAPED_UNICODE))->not->toContain('550000071')->not->toContain('visitor@example.com');

    $trail = AuditLog::query()->where('action', 'project_meeting.requested')->sole();
    expect($trail->after)->toBe(['project' => 'craft-house']);
});

it('counts a visitor who asks again about the same project instead of adding a second row', function (): void {
    $staff = meetingStaff('settings.manage');
    $this->postJson($this->url, $this->ask)->assertCreated();
    $this->travel(2)->hours();
    $this->postJson($this->url, ['phone' => '+966 55 000 0071', 'email' => 'second@example.com'], ['Accept-Language' => 'en'])->assertCreated();

    $row = ProjectMeetingRequest::query()->sole();
    expect($row->times)->toBe(2)->and($row->email)->toBe('second@example.com')->and($row->locale)->toBe('en')
        ->and($row->requested_at->gt($row->created_at))->toBeTrue()
        ->and($staff->notifications()->count())->toBe(1);

    // another project, or a request the team already answered, is a request of its own
    $this->postJson('/api/v1/public/portfolio/trip-club/meeting-requests', $this->ask)->assertCreated();
    $row->update(['status' => 'contacted']);
    $this->postJson($this->url, $this->ask)->assertCreated();
    expect(ProjectMeetingRequest::query()->count())->toBe(3);
});

it('refuses a wrong number, a missing address and a filled trap', function (array $over, string $field): void {
    $this->postJson($this->url, $over + $this->ask)->assertStatus(422)->assertJsonValidationErrors([$field]);
    expect(ProjectMeetingRequest::query()->count())->toBe(0);
})->with([
    'a number that is not a mobile' => [['phone' => '12345'], 'phone'],
    'no number' => [['phone' => ''], 'phone'],
    'no e-mail' => [['email' => ''], 'email'],
    'a broken e-mail' => [['email' => 'visitor@'], 'email'],
    'the trap' => [['website' => 'https://spam.example'], 'website'],
]);

it('has no form where a visitor cannot reach the button', function (): void {
    // a project that is hidden, or does not exist
    $this->project->update(['is_visible' => false]);
    $this->postJson($this->url, $this->ask)->assertNotFound();
    $this->postJson('/api/v1/public/portfolio/no-such-project/meeting-requests', $this->ask)->assertNotFound();
    $this->project->update(['is_visible' => true]);

    // the button switched off in admin → «الأزرار»
    $buttons = Page::query()->create(['slug' => 'site-buttons', 'title_ar' => 'الأزرار', 'is_published' => true, 'meta' => ['buttons' => ['hidden' => [ProjectMeetingRequest::BUTTON]]]]);
    $this->postJson($this->url, $this->ask)->assertNotFound();
    $buttons->update(['meta' => ['buttons' => ['hidden' => ['portfolio.visit']]]]);

    // the whole page closed in the settings
    app(SettingsService::class)->set('modules.portfolio', false);
    $this->postJson($this->url, $this->ask)->assertNotFound();
    app(SettingsService::class)->set('modules.portfolio', true);

    expect(ProjectMeetingRequest::query()->count())->toBe(0);
    $this->postJson($this->url, $this->ask)->assertCreated();
});

it('shows the team the requests, the unanswered ones first, with what each state holds', function (): void {
    $make = fn (PortfolioProject $p, string $phone, string $status, int $hoursAgo): ProjectMeetingRequest => ProjectMeetingRequest::query()->create([
        'portfolio_project_id' => $p->id, 'project_name' => $p->name_ar, 'phone' => $phone, 'email' => 'v'.substr($phone, -2).'@example.com', 'status' => $status, 'requested_at' => now()->subHours($hoursAgo),
    ]);
    $oldNew = $make($this->project, '+966550000011', 'new', 30);
    $met = $make($this->project, '+966550000012', 'met', 1);
    $freshNew = $make($this->other, '+966550000013', 'new', 2);
    $closed = $make($this->other, '+966550000014', 'closed', 50);

    $this->actingAs(meetingStaff('calls.manage'));
    $res = $this->getJson('/api/v1/admin/project-meetings', ['Accept-Language' => 'en'])->assertOk();
    expect($res->json('data.*.id'))->toBe([$freshNew->id, $oldNew->id, $met->id, $closed->id])
        ->and($res->json('meta.counts'))->toBe(['new' => 2, 'contacted' => 0, 'met' => 1, 'closed' => 1])
        ->and($res->json('meta.total'))->toBe(4)
        ->and($res->json('meta.projects'))->toBe([['id' => $this->project->id, 'name' => 'Trial Craft House'], ['id' => $this->other->id, 'name' => 'نادي الرحلات التجريبي']])
        ->and($res->json('data.1'))->toMatchArray(['project_name' => 'Trial Craft House', 'phone' => '+966550000011', 'email' => 'v11@example.com', 'status' => 'new', 'times' => 1, 'handled_by' => null]);

    expect($this->getJson('/api/v1/admin/project-meetings?status=new')->json('data.*.id'))->toBe([$freshNew->id, $oldNew->id]);
    $one = $this->getJson('/api/v1/admin/project-meetings?project='.$this->project->id)->assertOk();
    expect($one->json('data.*.id'))->toBe([$oldNew->id, $met->id])->and($one->json('meta.counts'))->toBe(['new' => 1, 'contacted' => 0, 'met' => 1, 'closed' => 0]);
    $this->getJson('/api/v1/admin/project-meetings?status=unknown')->assertStatus(422);
    $this->getJson('/api/v1/admin/project-meetings/count')->assertOk()->assertJsonPath('data.new', 2);

    // a project deleted later leaves its requests, under the name it had
    $this->other->delete();
    $left = collect($this->getJson('/api/v1/admin/project-meetings')->json('data'))->firstWhere('id', $freshNew->id);
    expect($left['project'])->toBeNull()->and($left['project_name'])->toBe('نادي الرحلات التجريبي');
});

it('records what the team did with a request', function (): void {
    $this->postJson($this->url, $this->ask)->assertCreated();
    $row = ProjectMeetingRequest::query()->sole();
    $staff = meetingStaff('settings.manage');
    $this->actingAs($staff);

    $this->patchJson("/api/v1/admin/project-meetings/{$row->id}", ['status' => 'contacted', 'note' => 'اتصلنا، والموعد يوم الأحد'])
        ->assertOk()->assertJsonPath('data.status', 'contacted')->assertJsonPath('data.handled_by', $staff->name)->assertJsonPath('data.note', 'اتصلنا، والموعد يوم الأحد');
    expect($row->refresh()->handled_by)->toBe($staff->id)->and($row->handled_at)->not->toBeNull();
    $trail = AuditLog::query()->where('action', 'project_meeting.updated')->sole();
    expect($trail->before)->toBe(['status' => 'new'])->and($trail->after)->toBe(['status' => 'contacted', 'note' => true])
        // the trail says a note changed, never its words
        ->and(json_encode($trail->after, JSON_UNESCAPED_UNICODE))->not->toContain('الأحد');

    // a note alone leaves the state and who dealt with it
    $this->patchJson("/api/v1/admin/project-meetings/{$row->id}", ['note' => null])->assertOk()->assertJsonPath('data.note', null)->assertJsonPath('data.status', 'contacted');
    // back to «new»: nobody has dealt with it
    $this->patchJson("/api/v1/admin/project-meetings/{$row->id}", ['status' => 'new'])->assertOk()->assertJsonPath('data.handled_by', null)->assertJsonPath('data.handled_at', null);
    $this->patchJson("/api/v1/admin/project-meetings/{$row->id}", ['status' => 'done'])->assertStatus(422);
    $this->patchJson("/api/v1/admin/project-meetings/{$row->id}", ['note' => str_repeat('ن', 2001)])->assertStatus(422);

    $this->deleteJson("/api/v1/admin/project-meetings/{$row->id}")->assertOk();
    expect(ProjectMeetingRequest::query()->count())->toBe(0);
    $gone = AuditLog::query()->where('action', 'project_meeting.deleted')->sole();
    expect($gone->before['project'])->toBe('بيت الحرف التجريبي')->and(json_encode($gone->before))->not->toContain('550000071')->not->toContain('visitor@example.com');
    $this->deleteJson("/api/v1/admin/project-meetings/{$row->id}")->assertNotFound();
});

it('opens the requests only to the people who run the content and the call desk', function (): void {
    $row = ProjectMeetingRequest::query()->create(['portfolio_project_id' => $this->project->id, 'project_name' => 'بيت الحرف التجريبي', 'phone' => '+966550000015', 'email' => 'v15@example.com', 'requested_at' => now()]);
    $paths = fn (): array => [
        $this->getJson('/api/v1/admin/project-meetings'), $this->getJson('/api/v1/admin/project-meetings/count'),
        $this->patchJson("/api/v1/admin/project-meetings/{$row->id}", ['status' => 'closed']), $this->deleteJson("/api/v1/admin/project-meetings/{$row->id}"),
    ];

    foreach ($paths() as $res) {
        $res->assertUnauthorized();
    }
    $this->actingAs(meetingStaff('reports.view'));
    foreach ($paths() as $res) {
        $res->assertForbidden();
    }
    $this->actingAs($this->approvedInvestor());
    foreach ($paths() as $res) {
        $res->assertForbidden();
    }
    expect($row->refresh()->status)->toBe('new');

    // the public list of projects never carries a request
    expect(json_encode($this->getJson('/api/v1/public/portfolio')->json()))->not->toContain('550000015')->not->toContain('v15@example.com');
});
