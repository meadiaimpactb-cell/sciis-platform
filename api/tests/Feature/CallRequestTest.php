<?php

declare(strict_types=1);

use App\Models\CallGuide;
use App\Models\CallLead;
use App\Models\User;
use App\Services\Calls\CallGuideService;
use App\Services\SettingsService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;

beforeEach(fn () => $this->seed([RolePermissionSeeder::class, TaxonomySeeder::class]));

function siteStaff(string ...$permissions): User
{
    $user = User::factory()->create(['type' => 'staff']);
    $role = Role::create(['name' => 'site_'.$user->id, 'guard_name' => 'api']);
    $role->givePermissionTo($permissions);
    $user->assignRole($role);

    return $user;
}

function callRequest(array $over = []): array
{
    return $over + [
        'name' => 'جمعية الواحة التجريبية', 'contact_name' => 'نورة التجريبية', 'phone' => '0550000077', 'email' => 'oasis@example.com', 'sector' => 'education',
        'answers' => ['reg' => 'eastern', 'stage' => 'land', 'type' => ['lease', 'partnership'], 'amt' => 3000000], 'best_time' => 'evening', 'about' => 'أرض على شارع عام', 'consent' => true,
    ];
}

it('offers the questions of the published guide, and an English name for the original options', function (): void {
    config(['sciis.features.english' => true, 'app.locale' => 'ar']);
    $this->withHeader('Accept-Language', 'ar');
    $form = $this->getJson('/api/v1/public/call-request')->assertOk()->json('data');
    expect($form['open'])->toBeTrue()->and(array_column($form['questions'], 'id'))->toBe(['reg', 'stage', 'type', 'amt'])
        ->and($form['questions'][0]['options'])->toHaveCount(13)->and($form['sectors'])->toHaveCount(9);
    expect($this->getJson('/api/v1/public/call-request', ['Accept-Language' => 'en'])->json('data.questions.1.options.0.label'))->toBe('Vacant land');
});

it('follows an edit of the guide: a question off, an option reworded', function (): void {
    $guide = CallGuideService::default();
    foreach ($guide['sections'] as &$section) {
        foreach ($section['questions'] as &$q) {
            $q['active'] = $q['id'] !== 'type' && $q['active'];
            if ($q['id'] === 'stage') {
                $q['options'][0]['label'] = 'أرض خالية';
            }
        }
    }
    unset($section, $q);
    CallGuide::query()->create(['content' => $guide]);
    $form = $this->getJson('/api/v1/public/call-request', ['Accept-Language' => 'ar'])->json('data');
    expect(array_column($form['questions'], 'id'))->toBe(['reg', 'stage', 'amt'])->and($form['questions'][1]['options'][0]['label'])->toBe('أرض خالية');
});

it('puts a request at the top of the call desk with its matching criteria, and tells the callers', function (): void {
    $caller = siteStaff('calls.manage');
    $other = siteStaff('settings.manage');
    $ref = $this->postJson('/api/v1/public/call-request', callRequest())->assertCreated()->json('data.reference_no');
    expect($ref)->toMatch('/^T-\d{4}-000001$/')->and($caller->notifications()->count())->toBe(1)->and($other->notifications()->count())->toBe(0);

    $row = $this->actingAs($caller)->getJson('/api/v1/admin/calls')->assertOk()->json('data.leads.0');
    expect($row)->toMatchArray(['origin' => 'site', 'reference_no' => $ref, 'priority' => 1, 'region' => 'المنطقة الشرقية', 'sector' => 'تعليمي', 'phone' => '+966550000077'])
        ->and($row['match'])->toMatchArray(['region' => 'eastern', 'stage' => 'land', 'types' => ['lease', 'partnership'], 'amount' => 3000000]);
    $lead = $this->getJson('/api/v1/admin/calls/'.$row['id'])->json('data');
    expect($lead['flags'])->toHaveCount(1)->and($lead['flags'][0])->toContain('مساءً')->and($lead['fields']['top_asset'])->toBe('أرض على شارع عام');
});

it('keeps one row when the same number asks again, until somebody has worked on it', function (): void {
    $first = $this->postJson('/api/v1/public/call-request', callRequest())->json('data.reference_no');
    expect($this->postJson('/api/v1/public/call-request', callRequest(['name' => 'جمعية الواحة المعدلة']))->assertCreated()->json('data.reference_no'))->toBe($first)
        ->and(CallLead::query()->pluck('name')->all())->toBe(['جمعية الواحة المعدلة']);
    CallLead::query()->update(['worked_at' => now()]);
    expect($this->postJson('/api/v1/public/call-request', callRequest())->json('data.reference_no'))->not->toBe($first)->and(CallLead::query()->count())->toBe(2);
});

it('refuses what is missing or unknown, robots, and any request while the form is off', function (): void {
    $this->postJson('/api/v1/public/call-request', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'contact_name', 'phone', 'sector', 'answers', 'consent']);
    $this->postJson('/api/v1/public/call-request', callRequest(['answers' => ['reg' => 'riyadh']]))->assertUnprocessable()->assertJsonValidationErrors(['answers.stage']);
    $this->postJson('/api/v1/public/call-request', callRequest(['answers' => ['reg' => 'mars', 'stage' => 'land']]))->assertUnprocessable()->assertJsonValidationErrors(['answers.reg']);
    $this->postJson('/api/v1/public/call-request', callRequest(['answers' => ['reg' => 'riyadh', 'stage' => 'land', 'cons' => 'yes']]))->assertUnprocessable();
    $this->postJson('/api/v1/public/call-request', callRequest(['website' => 'x']))->assertUnprocessable();
    expect(CallLead::query()->count())->toBe(0);

    app(SettingsService::class)->set('calls.request_open', false);
    expect($this->getJson('/api/v1/public/call-request')->json('data'))->toMatchArray(['open' => false, 'questions' => []]);
    Cache::flush();
    $this->postJson('/api/v1/public/call-request', callRequest())->assertNotFound();
});

it('lets the council arrange the filters of each directory', function (): void {
    $this->getJson('/api/v1/admin/visitor-filters')->assertUnauthorized();
    $this->actingAs(siteStaff('calls.manage'))->getJson('/api/v1/admin/visitor-filters')->assertForbidden();

    $this->actingAs(siteStaff('settings.manage'));
    $now = $this->getJson('/api/v1/admin/visitor-filters')->assertOk()->json('data');
    expect($now['directories']['opportunities']['quick_open'])->toBeTrue()->and($now['call_request_open'])->toBeTrue();

    $body = ['call_request_open' => false, 'directories' => array_map(fn (array $d): array => ['quick_open' => $d['quick_open'], 'items' => $d['items']], $now['directories'])];
    $items = array_reverse($body['directories']['opportunities']['items']);
    $items = array_map(fn (array $i): array => ['key' => $i['key'], 'place' => ['stage' => 'hidden', 'category' => 'bar'][$i['key']] ?? $i['place']], $items);
    $body['directories']['opportunities']['items'] = $items;
    $this->putJson('/api/v1/admin/visitor-filters', $body)->assertOk()->assertJsonPath('data.call_request_open', false);

    $layout = $this->getJson('/api/v1/directory/opportunities/facets')->assertOk()->json('data.layout');
    expect(array_column($layout['quick'], 'key'))->toBe(['min_ticket_lte', 'instrument', 'region'])
        ->and($layout['bar'])->toBe(['matches', 'status', 'impact_area', 'return_gte', 'entity_type', 'amount_lte', 'category']);

    // a switch cannot be a criterion of the sentence, and a sentence has a limit
    $wrong = $body;
    $wrong['directories']['opportunities']['items'][0]['place'] = 'quick';
    $this->putJson('/api/v1/admin/visitor-filters', $wrong)->assertUnprocessable()->assertJsonValidationErrors(['directories.opportunities.items']);
});

it('offers every option while nothing is listed, and keeps members’ criteria from visitors', function (): void {
    $layout = $this->getJson('/api/v1/directory/opportunities/facets')->assertOk()->json('data.layout');
    $quick = array_column($layout['quick'], 'options', 'key');
    expect(array_keys($quick))->toBe(['category', 'region', 'stage', 'min_ticket_lte'])->and($quick['category'])->toHaveCount(4)->and(count($quick['region']))->toBeGreaterThan(5)
        ->and($layout['bar'])->not->toContain('amount_lte');
});
