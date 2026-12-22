<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\CallGuide;
use App\Models\CallLead;
use App\Models\User;
use App\Services\Calls\ApplicationReader;
use App\Services\Calls\CallAssessment;
use App\Services\Calls\CallGuideService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;

beforeEach(fn () => $this->seed(RolePermissionSeeder::class));

/** The invented application the tests work with; `$over` changes fields of it. */
function applicationRow(array $over = []): array
{
    return $over + [
        'name' => 'جمعية النخيل التجريبية', 'licence_no' => '900', 'founded_on' => '2015-01-01', 'region' => 'منطقة الرياض', 'city' => 'الرياض', 'entity_type' => 'جمعية أهلية',
        'sector' => 'تعليمي', 'contact_name' => 'سالم التجريبي', 'contact_role' => 'المدير', 'phone' => '0550000001', 'email' => 'palm@example.com', 'team' => '',
        'ownership' => 'نعم، ملك للجهة', 'asset_types' => 'أرض', 'asset_count' => 'أصل واحد', 'total_value' => '30.000.000 ريال', 'description' => 'أرض على شارع عام',
        'liquidity' => 'لدينا استعداد كامل للشراكة', 'utilisation' => 'غير مستغل', 'top_asset' => 'أرض تجارية في الرياض', 'goals' => 'إيجاد مستثمرين أو شركاء',
        'team_commitment' => 'نعم', 'data_commitment' => 'نعم', 'reason' => 'أصل مميز',
    ];
}

function lead(array $over = []): CallLead
{
    $lead = (new CallLead(['status' => 'new']))->fillFields(applicationRow($over));
    $lead->save();

    return $lead;
}

function caller(string ...$permissions): User
{
    $user = User::factory()->create(['type' => 'staff']);
    $role = Role::create(['name' => 'desk_'.$user->id, 'guard_name' => 'api']); // staff hold their permissions through a role
    $role->givePermissionTo($permissions === [] ? ['calls.manage'] : $permissions);
    $user->assignRole($role);

    return $user;
}

/** Answers that leave nothing missing and score every axis in full. */
function fullAnswers(): array
{
    return [
        'dec' => 'approved', 'asset' => 'أرض حي النرجس', 'title' => 'electronic', 'enc' => ['none'], 'appr' => 'complete',
        'reg' => 'riyadh', 'loc' => 'رابط', 'use' => 'تجاري', 'stage' => 'land', 'l1' => ['permit', 'design'], 'val' => 9000000, 'valb' => 'certified',
        'idea' => 'مركز تدريب', 'amt' => 4000000, 'uses' => 'البناء', 'type' => ['lease'], 'give' => 'الأرض', 'rev' => 'إيجار', 'revb' => 'actual',
        'ben' => '500 شاب', 'how' => 'service', 'kpi' => 'عدد المتدربين', 'kpib' => 'full',
        'docs' => ['licence', 'deck', 'cvs', 'mandate'], 'own' => 'سالم', 'when' => '2027-01-10', 'cons' => 'yes',
    ];
}

/** The council's one-page file with invented rows. @param list<array<string, string>> $rows */
function councilPage(array $rows): UploadedFile
{
    $data = array_map(function (array $row, int $i): array {
        $out = ['_r' => $i + 2];
        foreach (CallLead::FIELDS as $field => $letter) {
            $out[$letter] = $row[$field];
        }

        return $out;
    }, $rows, array_keys($rows));

    return UploadedFile::fake()->createWithContent('guide.html', '<html><script id="data" type="application/json">'.json_encode($data, JSON_UNESCAPED_UNICODE).'</script></html>');
}

it('keeps the desk to the staff who were given it', function (): void {
    $lead = lead();
    $this->getJson('/api/v1/admin/calls')->assertUnauthorized();
    $this->actingAs(caller('opportunities.view'))->getJson('/api/v1/admin/calls')->assertForbidden();
    $this->actingAs(caller('opportunities.view'))->getJson("/api/v1/admin/calls/{$lead->uuid}")->assertForbidden();
    $this->actingAs(caller())->getJson('/api/v1/admin/calls')->assertOk()->assertJsonPath('data.leads.0.name', $lead->name)->assertJsonPath('data.can_edit_guide', false);
    $this->actingAs(caller())->getJson('/api/v1/admin/call-guide')->assertForbidden();
});

it('has a default guide that passes its own rules', function (): void {
    $guide = CallGuideService::default();
    app(CallGuideService::class)->publish($guide, caller());

    expect(array_sum(array_map(fn (array $s): int => count($s['questions']), $guide['sections'])))->toBe(38)
        ->and(app(CallGuideService::class)->current())->toEqual($guide);
    $ids = array_column(array_merge(...array_column($guide['sections'], 'questions')), null, 'id');
    foreach (fullAnswers() as $id => $value) {
        expect(app(CallGuideService::class)->clean($ids[$id], $value))->toEqual($value);
    }
});

it('scores the answers and says what is missing or blocking', function (): void {
    $of = fn (array $a): array => app(CallAssessment::class)->of($a);

    expect($of([]))->toMatchArray(['started' => false, 'verdict' => 'idle', 'score' => 0])
        ->and($of(fullAnswers()))->toMatchArray(['verdict' => 'ready', 'score' => 100, 'missing' => [], 'blockers' => []])
        ->and($of(['title' => 'none'] + fullAnswers())['verdict'])->toBe('blocked')
        ->and($of(['title' => 'none'] + fullAnswers())['blockers'])->toHaveCount(1)
        ->and($of(array_diff_key(fullAnswers(), ['amt' => 1]))['missing'])->toHaveCount(1)
        // a weak judgement on every impact question keeps it out of matching even with nothing missing
        ->and($of(['how' => 'unclear', 'kpib' => 'none'] + fullAnswers())['verdict'])->toBe('weak');

    // questions of another stage neither count nor are missing
    $building = ['stage' => 'none', 'n1' => 'شراء مبنى'] + array_diff_key(fullAnswers(), ['use' => 1, 'val' => 1, 'valb' => 1, 'l1' => 1]);
    expect($of($building)['missing'])->toBe([]);
});

it('reads the application before the call', function (): void {
    $reader = app(ApplicationReader::class);
    $none = ['licence' => [], 'phone' => []];

    expect(ApplicationReader::priority(lead()))->toBe(1)
        ->and($reader->score(lead())['score'])->toBe(100)
        ->and(ApplicationReader::priority(lead(['team_commitment' => 'لا'])))->toBe(2)
        ->and(ApplicationReader::priority(lead(['ownership' => 'لا يوجد'])))->toBe(3)
        ->and(ApplicationReader::flags(lead(), $none))->toBe([])
        ->and(ApplicationReader::flags(lead(['phone' => '12', 'total_value' => 'لا نعلم', 'liquidity' => 'نعم', 'ownership' => 'نعم، وقف']), $none))->toHaveCount(4);

    foreach (['60مليون' => 6e7, '30.000.000' => 3e7, 'مليون ونصف' => 1.5e6, '850 ألف' => 8.5e5, '2500000' => 2.5e6, 'ملياران' => 1e9, 'لا نعلم' => 0.0] as $said => $amount) {
        expect(ApplicationReader::money((string) $said))->toBe($amount);
    }
});

it('imports the council file once, and shows first what would come in', function (): void {
    $me = caller();
    $rows = [applicationRow(), applicationRow(['name' => 'جمعية الواحة التجريبية', 'licence_no' => '٩٠٠', 'phone' => '٠٥٥٠٠٠٠٠٠٢', 'total_value' => '٣ مليون']), applicationRow(['name' => ''])];
    $this->actingAs($me)->post('/api/v1/admin/calls/import', ['file' => councilPage($rows)])->assertOk()->assertJsonPath('data.new', 2)->assertJsonPath('data.skipped', 1);
    expect(CallLead::query()->count())->toBe(0);

    $this->post('/api/v1/admin/calls/import', ['file' => councilPage($rows), 'save' => '1'])->assertOk()->assertJsonPath('data.new', 2);
    $this->post('/api/v1/admin/calls/import', ['file' => councilPage($rows), 'save' => '1'])->assertOk()->assertJsonPath('data.new', 0)->assertJsonPath('data.existing', 2);
    expect(CallLead::query()->count())->toBe(2)->and(CallLead::query()->latest('id')->first()->phone)->toBe('0550000002')
        ->and(AuditLog::query()->where('action', 'call_lead.imported')->count())->toBe(2);

    // the same licence written in other digits is recognised as the same organisation
    $flags = collect($this->getJson('/api/v1/admin/calls')->json('data.leads'));
    expect($flags->pluck('duplicate_of')->all())->toBe(['900', '900']);
});

it('updates the application on request without touching the call', function (): void {
    $me = caller();
    $this->actingAs($me)->post('/api/v1/admin/calls/import', ['file' => councilPage([applicationRow()]), 'save' => '1'])->assertOk();
    $lead = CallLead::query()->sole();
    $this->patchJson("/api/v1/admin/calls/{$lead->uuid}", ['answers' => ['idea' => 'مركز'], 'status' => 'done'])->assertOk();

    $this->post('/api/v1/admin/calls/import', ['file' => councilPage([applicationRow(['city' => 'الخرج'])]), 'save' => '1'])->assertOk();
    expect($lead->refresh()->city)->toBe('الرياض');
    $this->post('/api/v1/admin/calls/import', ['file' => councilPage([applicationRow(['city' => 'الخرج'])]), 'save' => '1', 'update' => '1'])->assertOk();
    expect($lead->refresh())->city->toBe('الخرج')->status->toBe('done')->answers->toBe(['idea' => 'مركز']);
});

it('imports its own template and refuses files it cannot read', function (): void {
    $me = $this->actingAs(caller());
    Excel::store(new class(applicationRow()) implements FromArray
    {
        public function __construct(private readonly array $row) {}

        public function array(): array
        {
            $row = array_reverse($this->row, true); // the order of the columns does not matter

            return [array_map(fn (string $f): string => __('calls.fields.'.$f, [], 'ar'), array_keys($row)), array_values($row)];
        }
    }, 'calls-test.xlsx', 'local');
    $path = Storage::disk('local')->path('calls-test.xlsx');
    $me->post('/api/v1/admin/calls/import', ['file' => new UploadedFile($path, 'a.xlsx', null, null, true), 'save' => '1'])->assertOk()->assertJsonPath('data.new', 1);
    Storage::disk('local')->delete('calls-test.xlsx');
    expect(CallLead::query()->sole()->field('goals'))->toBe('إيجاد مستثمرين أو شركاء');

    $headers = ['Accept' => 'application/json'];
    $me->post('/api/v1/admin/calls/import', ['file' => UploadedFile::fake()->createWithContent('a.html', '<p>x</p>')], $headers)->assertStatus(422)->assertJsonValidationErrors('file');
    $me->post('/api/v1/admin/calls/import', ['file' => UploadedFile::fake()->createWithContent('a.csv', "a,b\n1,2")], $headers)->assertStatus(422)->assertJsonValidationErrors('file');
    $me->post('/api/v1/admin/calls/import', ['file' => UploadedFile::fake()->createWithContent('a.json', '{oops')], $headers)->assertStatus(422)->assertJsonValidationErrors('file');
    $me->post('/api/v1/admin/calls/import', ['file' => UploadedFile::fake()->create('a.pdf', 5)], $headers)->assertStatus(422)->assertJsonValidationErrors('file');
});

it('brings answers over from a backup of the earlier tool without replacing newer ones', function (): void {
    $me = caller();
    $this->actingAs($me)->post('/api/v1/admin/calls/import', ['file' => councilPage([applicationRow()]), 'save' => '1'])->assertOk();
    $lead = CallLead::query()->sole();
    $this->patchJson("/api/v1/admin/calls/{$lead->uuid}", ['answers' => ['idea' => 'الأحدث']])->assertOk();
    $backup = fn (): UploadedFile => UploadedFile::fake()->createWithContent('b.json', json_encode(['caller' => 'x', 'star' => ['2' => 1], 'rec' => [
        '2' => ['a' => ['idea' => 'الأقدم', 'enc' => ['لا يوجد'], 'docs' => ['العرض التعريفي *'], 'amt' => '500000', 'title' => 'صك وقفية'], 'status' => 'اكتملت المكالمة', 'next' => '2027-01-05', 'notes' => 'ملاحظة', 'log' => ['2026-12-20 10:15']],
        '99' => ['a' => []],
    ]], JSON_UNESCAPED_UNICODE));

    $this->post('/api/v1/admin/calls/import', ['file' => $backup(), 'save' => '1'])->assertOk()->assertJsonPath('data.kind', 'answers')->assertJsonPath('data.answers', 4)->assertJsonPath('data.skipped', 1);
    $this->post('/api/v1/admin/calls/import', ['file' => $backup(), 'save' => '1'])->assertOk()->assertJsonPath('data.answers', 0);
    $lead->refresh();
    expect($lead->answers)->toEqual(['idea' => 'الأحدث', 'enc' => ['none'], 'docs' => ['deck'], 'amt' => 500000, 'title' => 'waqf'])
        ->and($lead->status)->toBe('done')->and($lead->next_on->format('Y-m-d'))->toBe('2027-01-05')->and($lead->notes)->toBe('ملاحظة')
        ->and($lead->attempts()->count())->toBe(1)->and($lead->marks()->sole()->value)->toBe(1);
});

it('brings classifications, notes and hand-added opportunities over from a backup', function (): void {
    $me = caller();
    $this->actingAs($me)->post('/api/v1/admin/calls/import', ['file' => councilPage([applicationRow()]), 'save' => '1'])->assertOk();
    $backup = fn (): UploadedFile => UploadedFile::fake()->createWithContent('b.json', json_encode(['caller' => 'خالد', 'star' => ['1001' => 1], 'rec' => [
        '2' => ['a' => [], 'out' => 'ready', 'exc' => true, 'am' => 'هند ٠٥٥٠٠٠٠٠٠٣', 'mnotes' => '<b>مهم</b><script>x()</script>', 'mnAt' => '2026-12-21 09:30', 'todo' => 'اتصل غدًا'],
        '1001' => ['a' => ['idea' => 'مركز صحي'], 'out' => 'info', 'exc' => false, 'log' => []],
    ], 'custom' => [[
        'r' => 1001, '_r' => 1001, 'B' => 'وقف التجربة', 'G' => 'جهة وقفية / مؤسسة وقفية', 'H' => 'صحي', 'E' => 'منطقة تبوك', 'F' => 'تبوك', 'I' => 'ريم التجريبية', 'K' => '0550000004',
        'N' => 'نعم، أصل مملوك للجهة.', 'S1' => 'ملاءة مالية محدودة', 'S2' => 'مستعدون للمشاركة مع مستثمر', 'S' => "ملاءة مالية محدودة\nمستعدون للمشاركة مع مستثمر",
        'added' => '2026-12-20 08:00', 'by' => 'خالد',
    ], ['r' => 1002, 'B' => '']]], JSON_UNESCAPED_UNICODE));

    $this->post('/api/v1/admin/calls/import', ['file' => $backup()])->assertOk()->assertJsonPath('data.new', 1)->assertJsonPath('data.existing', 2);
    expect(CallLead::query()->count())->toBe(1);
    $this->post('/api/v1/admin/calls/import', ['file' => $backup(), 'save' => '1'])->assertOk()->assertJsonPath('data.new', 1)->assertJsonPath('data.answers', 1);
    $this->post('/api/v1/admin/calls/import', ['file' => $backup(), 'save' => '1'])->assertOk()->assertJsonPath('data.new', 0)->assertJsonPath('data.answers', 0);

    $first = CallLead::query()->where('origin', 'file')->sole();
    expect($first)->outcome->toBe('ready')->exceptional->toBeTrue()->account_manager->toBe('هند 0550000003')->meeting_notes->toBe('<b>مهم</b>')->todo->toBe('اتصل غدًا')
        ->and($first->meeting_notes_at->format('Y-m-d H:i'))->toBe('2026-12-21 09:30');
    $own = CallLead::query()->where('origin', 'manual')->sole();
    expect($own)->name->toBe('وقف التجربة')->region->toBe('منطقة تبوك')->outcome->toBe('info')->exceptional->toBeFalse()->source_row->toBeNull()
        ->and($own->answers)->toBe(['idea' => 'مركز صحي'])->and($own->field('solvency'))->toBe('ملاءة مالية محدودة')
        ->and($own->created_at->format('Y-m-d H:i'))->toBe('2026-12-20 08:00')->and($own->marks()->sole()->value)->toBe(1);
    $this->getJson("/api/v1/admin/calls/{$own->uuid}")->assertJsonPath('data.added_by', 'خالد')->assertJsonPath('data.mark', 1);

    // what was decided here since is not replaced by an older backup
    $first->update(['outcome' => 'info', 'todo' => 'الأحدث']);
    $this->post('/api/v1/admin/calls/import', ['file' => $backup(), 'save' => '1'])->assertOk();
    expect($first->refresh())->outcome->toBe('info')->todo->toBe('الأحدث');
});

it('saves only what changed, so two callers can share a lead', function (): void {
    $lead = lead();
    [$a, $b] = [caller(), caller()];
    $url = "/api/v1/admin/calls/{$lead->uuid}";
    $this->actingAs($a)->patchJson($url, ['answers' => ['idea' => 'مدرسة', 'type' => ['lease', 'grant']]])->assertOk()->assertJsonPath('data.answers.idea', 'مدرسة');
    $this->actingAs($b)->patchJson($url, ['answers' => ['amt' => '٢٥٠٠٠٠٠'], 'notes' => 'يفضل الصباح'])->assertOk()
        ->assertJsonPath('data.answers.idea', 'مدرسة')->assertJsonPath('data.answers.amt', 2500000)->assertJsonPath('data.worked_by', $b->name);
    $this->patchJson($url, ['answers' => ['idea' => '']])->assertOk()->assertJsonMissingPath('data.answers.idea');
    $this->patchJson($url, ['status' => 'callback', 'next_on' => '2027-02-01'])->assertOk()->assertJsonPath('data.next_on', '2027-02-01');
    expect(AuditLog::query()->where('action', 'call_lead.status_changed')->sole()->after)->toBe(['status' => 'callback']);

    $this->patchJson($url, ['answers' => ['nope' => 'x']])->assertStatus(422);
    $this->patchJson($url, ['answers' => ['title' => 'nope']])->assertStatus(422);
    $this->patchJson($url, ['answers' => ['title' => ['waqf', 'none']]])->assertStatus(422);
    $this->patchJson($url, ['answers' => ['amt' => 'كثير']])->assertStatus(422);
    $this->patchJson($url, ['answers' => ['when' => '2027-13-01']])->assertStatus(422);
    $this->patchJson($url, ['status' => 'nope'])->assertStatus(422);
    // «لا يوجد» beside a real encumbrance: the encumbrance is the fact
    $this->patchJson($url, ['answers' => ['enc' => ['none', 'mortgage']]])->assertOk()->assertJsonPath('data.answers.enc', ['mortgage']);
});

it('keeps attempts and a shortlist for each caller', function (): void {
    $lead = lead();
    [$a, $b] = [caller(), caller()];
    $url = "/api/v1/admin/calls/{$lead->uuid}";
    $id = $this->actingAs($a)->postJson("$url/attempts")->assertCreated()->assertJsonPath('data.attempts', 1)->json('data.attempt_log.0.id');
    $this->actingAs($b)->deleteJson("$url/attempts/$id")->assertForbidden();
    $this->actingAs($b)->putJson("$url/mark", ['value' => 1])->assertOk();
    $this->actingAs($b)->putJson("$url/mark", ['value' => 1])->assertOk();
    $this->actingAs($a)->getJson($url)->assertJsonPath('data.mark', 0)->assertJsonPath('data.team_marks', 1);
    $this->actingAs($b)->putJson("$url/mark", ['value' => -1])->assertOk();
    $this->actingAs($b)->getJson($url)->assertJsonPath('data.mark', -1);
    $this->actingAs($b)->putJson("$url/mark", ['value' => 0])->assertOk();
    $this->actingAs($b)->getJson($url)->assertJsonPath('data.mark', 0);
    $this->actingAs($a)->deleteJson("$url/attempts/$id")->assertOk()->assertJsonPath('data.attempts', 0);
});

it('writes the messages, and warns when the summary names the organisation', function (): void {
    $lead = lead();
    $url = "/api/v1/admin/calls/{$lead->uuid}";
    $this->actingAs(caller());
    $texts = $this->patchJson($url, ['answers' => fullAnswers()])->assertOk()->json('data.texts');
    expect($texts['intro'])->toContain('سالم التجريبي', '{caller}')
        ->and($texts['follow_up'])->toContain('الأصل: أرض حي النرجس', '2027-01-10')->not->toContain('العرض التعريفي')
        ->and($texts['summary']['text'])->toContain('المبلغ المطلوب (ريال): 4,000,000', 'القطاع: تعليمي')->not->toContain($lead->name)
        ->and($texts['summary']['reveals'])->toBeFalse();

    $this->patchJson($url, ['answers' => ['idea' => 'مدرسة تديرها جمعيه النخيل التجريبية']])->assertJsonPath('data.texts.summary.reveals', true);
    // an answer whose question no longer applies stays out of the summary
    $this->patchJson($url, ['answers' => ['idea' => 'مدرسة', 'stage' => 'none']]);
    expect($this->getJson($url)->json('data.texts.summary.text'))->not->toContain('الاستخدام النظامي', 'قيمة الأصل');
});

it('adds, corrects and deletes an opportunity of the team\'s own', function (): void {
    $me = caller();
    $this->actingAs($me);
    $this->postJson('/api/v1/admin/calls', ['name' => 'جهة جديدة', 'city' => 'حائل'])->assertStatus(422)
        ->assertJsonValidationErrors(['entity_type', 'sector', 'region', 'contact_name', 'phone', 'ownership'])->assertJsonMissingValidationErrors(['name', 'email']);
    $new = [
        'name' => 'جهة جديدة', 'entity_type' => 'جمعية أهلية', 'sector' => 'صحي', 'region' => 'منطقة حائل', 'contact_name' => 'نورة التجريبية', 'phone' => '٠٥٥٠٠٠٠٠٠٩',
        'ownership' => 'نعم، أصل مملوك للجهة.', 'goals' => 'الوصول إلى مستثمرين أو شركاء, تطوير مشروع استثمار اجتماعي عقاري', 'founded_on' => '2019-03-01',
        'solvency' => 'ملاءة مالية محدودة', 'partnership' => 'مستعدون للمشاركة مع مستثمر',
    ];
    $this->postJson('/api/v1/admin/calls', ['founded_on' => 'قبل سنوات'] + $new)->assertStatus(422)->assertJsonValidationErrors('founded_on');
    $id = $this->postJson('/api/v1/admin/calls', $new)->assertCreated()->assertJsonPath('data.whatsapp', '966550000009')->assertJsonPath('data.origin', 'manual')
        ->assertJsonPath('data.added_by', $me->name)->assertJsonPath('data.fields.liquidity', "ملاءة مالية محدودة\nمستعدون للمشاركة مع مستثمر")
        ->assertJsonPath('data.fields.partnership', 'مستعدون للمشاركة مع مستثمر')->json('data.id');
    $this->putJson("/api/v1/admin/calls/$id/fields", ['city' => 'حائل', 'partnership' => 'لا نرغب في إدخال شريك حاليًا', 'solvency' => 'ملاءة مالية محدودة'])->assertOk()
        ->assertJsonPath('data.city', 'حائل')->assertJsonPath('data.fields.goals', $new['goals'])->assertJsonPath('data.fields.liquidity', "ملاءة مالية محدودة\nلا نرغب في إدخال شريك حاليًا");
    $this->putJson("/api/v1/admin/calls/$id/fields", ['phone' => ''])->assertStatus(422)->assertJsonValidationErrors('phone');

    // an application that came in a file is corrected as it was written, and may lose an answer
    $file = lead();
    $this->putJson("/api/v1/admin/calls/{$file->uuid}/fields", ['contact_name' => '', 'founded_on' => 'عام 1436'])->assertOk()->assertJsonPath('data.contact_name', null)->assertJsonPath('data.added_by', null);
    $this->putJson("/api/v1/admin/calls/{$file->uuid}/fields", ['name' => ''])->assertStatus(422);

    $this->deleteJson("/api/v1/admin/calls/$id")->assertOk();
    expect(CallLead::query()->count())->toBe(1);
    $this->getJson("/api/v1/admin/calls/$id")->assertNotFound();
});

it('offers in the form what the applications answered', function (): void {
    lead(['entity_type' => 'مؤسسة أهلية', 'region' => 'منطقة عسير', 'asset_count' => 'أصلان']);
    lead(['entity_type' => 'مؤسسة أهلية', 'region' => 'منطقة عسير', 'asset_count' => 'أصلان', 'sector' => 'ديني']);
    lead(['entity_type' => 'جمعية أهلية', 'region' => 'منطقة نجران']);
    $form = $this->actingAs(caller())->getJson('/api/v1/admin/calls')->assertOk()->json('data.form');

    expect($form['required'])->toBe(['name', 'entity_type', 'sector', 'region', 'contact_name', 'phone', 'ownership'])
        ->and(array_slice($form['choices']['entity_type'], 0, 2))->toBe(['مؤسسة أهلية', 'جمعية أهلية'])
        ->and(array_slice($form['choices']['region'], 0, 2))->toBe(['منطقة عسير', 'منطقة نجران'])
        ->and($form['choices']['region'])->toHaveCount(13)->toContain('منطقة تبوك')
        ->and($form['choices']['asset_count'][0])->toBe('أصلان')
        ->and($form['choices']['sector'])->toHaveCount(9)
        ->and($form['choices']['ownership'])->toHaveCount(5)->and($form['choices']['goals'])->toHaveCount(9)->and($form['choices']['asset_types'])->toHaveCount(10)
        ->and($form['cities']['منطقة تبوك'])->toBe(['تبوك'])->and($form['many'])->toBe(['asset_types', 'goals']);
});

it('classifies an opportunity for the whole team', function (): void {
    $lead = lead();
    [$a, $b] = [caller(), caller()];
    $url = "/api/v1/admin/calls/{$lead->uuid}";
    $this->actingAs($a)->getJson($url)->assertJsonPath('data.outcome', null)->assertJsonPath('data.exceptional', false);
    $this->patchJson($url, ['outcome' => 'ready', 'exceptional' => true, 'account_manager' => 'هند التجريبية ٠٥٥٠٠٠٠٠٠٣'])->assertOk()
        ->assertJsonPath('data.outcome', 'ready')->assertJsonPath('data.exceptional', true)->assertJsonPath('data.account_manager', 'هند التجريبية 0550000003');
    expect(AuditLog::query()->where('action', 'call_lead.classified')->sole())->before->toBe(['outcome' => null, 'exceptional' => false])->after->toBe(['outcome' => 'ready', 'exceptional' => true]);

    // the shortlist is each caller's own; the classification is everyone's
    $this->putJson("$url/mark", ['value' => 1])->assertOk();
    $this->actingAs($b)->getJson('/api/v1/admin/calls')->assertJsonPath('data.leads.0.outcome', 'ready')->assertJsonPath('data.leads.0.exceptional', true)->assertJsonPath('data.leads.0.mark', 0);
    $this->patchJson($url, ['outcome' => null, 'todo' => 'اطلب صورة الصك'])->assertOk()->assertJsonPath('data.outcome', null)->assertJsonPath('data.exceptional', true)->assertJsonPath('data.todo', 'اطلب صورة الصك');
    $this->patchJson($url, ['exceptional' => false])->assertOk()->assertJsonPath('data.exceptional', false)->assertJsonPath('data.account_manager', 'هند التجريبية 0550000003');
    expect(AuditLog::query()->where('action', 'call_lead.classified')->count())->toBe(3);
    $this->patchJson($url, ['todo' => 'غدًا'])->assertOk();
    expect(AuditLog::query()->where('action', 'call_lead.classified')->count())->toBe(3);

    $this->patchJson($url, ['outcome' => 'exc'])->assertStatus(422);
    $this->patchJson($url, ['exceptional' => 'ربما'])->assertStatus(422);
    $this->patchJson($url, ['account_manager' => str_repeat('ا', 151)])->assertStatus(422);
});

it('keeps the meeting notes formatted and harmless', function (): void {
    $lead = lead();
    $me = caller();
    $url = "/api/v1/admin/calls/{$lead->uuid}";
    $typed = '<p style="color: #b3261e; position: fixed" onclick="x()">موعد <b>الاجتماع</b> ٥ يناير</p><script>alert(1)</script><img src=x onerror=alert(1)>'
        .'<a href="javascript:alert(1)">رابط</a><ul><li>بند</li></ul><iframe src="//x"></iframe><span style="background-image: url(//x); background-color: #fff59d">تظليل</span>';
    $this->actingAs($me)->patchJson($url, ['meeting_notes' => $typed])->assertOk()->assertJsonPath('data.meeting_notes_by', $me->name)
        ->assertJsonPath('data.meeting_notes', '<p style="color: #b3261e">موعد <b>الاجتماع</b> 5 يناير</p><a>رابط</a><ul><li>بند</li></ul><span style="background-color: #fff59d">تظليل</span>');
    expect($lead->refresh()->meeting_notes_at)->not->toBeNull();

    // answering a question leaves the notes alone; an emptied box stores nothing
    $this->patchJson($url, ['answers' => ['idea' => 'مركز']])->assertOk()->assertJsonPath('data.meeting_notes', $lead->meeting_notes);
    $this->patchJson($url, ['meeting_notes' => '<p><br></p><div>&nbsp;</div>'])->assertOk()->assertJsonPath('data.meeting_notes', null);
    $this->patchJson($url, ['meeting_notes' => '<hr>'])->assertOk()->assertJsonPath('data.meeting_notes', '<hr>');
});

it('exports the sheets', function (): void {
    $lead = lead(['name' => '=cmd()']);
    $lead->update(['outcome' => 'info', 'exceptional' => true, 'account_manager' => 'هند التجريبية', 'meeting_notes' => '<h3>عنوان</h3><ol><li>أول</li><li>ثان</li></ol>', 'todo' => 'اتصل غدًا']);
    $this->actingAs(caller());
    Excel::fake();
    $this->get('/api/v1/admin/calls/export.xlsx')->assertOk();
    Excel::assertDownloaded('sciis-calls-'.now()->format('Y-m-d').'.xlsx', function ($e) use ($lead): bool {
        $line = array_combine($e->headings(), $e->array()[0]);

        return $e->array()[0][0] === "'=cmd()" && count($e->headings()) === 7 + 15 + 38 + 3
            && $line[__('calls.export.source')] === __('calls.origins.file') && $line[__('calls.export.classification')] === __('calls.outcomes.info')
            && $line[__('calls.export.exceptional')] === __('calls.export.yes') && $line[__('calls.export.account_manager')] === 'هند التجريبية'
            && $line[__('calls.export.meeting_notes')] === "عنوان\nأول\nثان" && $line[__('calls.export.todo')] === 'اتصل غدًا';
    });
    $this->get('/api/v1/admin/calls/template.xlsx')->assertOk();
    Excel::assertDownloaded('sciis-calls-template.xlsx', fn ($e): bool => count($e->headings()) === count(CallLead::FIELDS));
});

it('writes a downloaded file in the language of the interface, not of the computer', function (): void {
    config(['sciis.features.english' => true]);
    lead();
    $this->actingAs(caller());
    Excel::fake();
    $name = 'sciis-calls-'.now()->format('Y-m-d').'.xlsx';
    $this->get('/api/v1/admin/calls/export.xlsx?lang=ar', ['Accept-Language' => 'en-US,en;q=0.9'])->assertOk();
    Excel::assertDownloaded($name, fn ($e): bool => $e->headings()[1] === trans('calls.export.source', [], 'ar'));
    $this->get('/api/v1/admin/calls/export.xlsx?lang=en', ['Accept-Language' => 'ar'])->assertOk();
    Excel::assertDownloaded($name, fn ($e): bool => $e->headings()[1] === trans('calls.export.source', [], 'en'));
    $this->get('/api/v1/admin/calls/export.xlsx?lang=fr', ['Accept-Language' => 'ar'])->assertOk();
});

it('lets the council change the guide, and keeps every version', function (): void {
    lead();
    $this->actingAs(caller('calls.manage', 'settings.manage'));
    $guide = $this->getJson('/api/v1/admin/call-guide')->assertOk()->json('data.guide');
    $guide['sections'][0]['title'] = 'البداية';
    $guide['sections'][0]['questions'][] = ['id' => 'q_new', 'text' => 'سؤال جديد؟', 'note' => null, 'type' => 'one', 'required' => true, 'active' => true, 'judge' => false, 'scoring' => 'options', 'show' => null, 'options' => [
        ['id' => 'a', 'label' => 'نعم', 'points' => 2, 'stop' => false, 'solo' => false, 'required' => false], ['id' => 'b', 'label' => 'لا', 'points' => 0, 'stop' => true, 'solo' => false, 'required' => false],
    ]];
    $this->putJson('/api/v1/admin/call-guide', ['guide' => $guide])->assertOk()->assertJsonPath('data.guide.sections.0.title', 'البداية')->assertJsonCount(1, 'data.versions');
    $id = CallLead::query()->sole()->uuid;
    $this->patchJson("/api/v1/admin/calls/$id", ['answers' => ['q_new' => 'b']])->assertOk()->assertJsonPath('data.verdict', 'blocked');

    $this->postJson('/api/v1/admin/call-guide/restore', ['version' => 0])->assertOk()->assertJsonPath('data.guide.sections.0.title', 'التأهيل السريع');
    expect(CallGuide::query()->count())->toBe(2);
    // the answer to a question that left the guide no longer counts
    $this->getJson("/api/v1/admin/calls/$id")->assertJsonPath('data.verdict', 'idle');
});

it('refuses a guide that would break the desk', function (Closure $break): void {
    lead();
    $guide = CallGuideService::default();
    $break($guide);
    $this->actingAs(caller('calls.manage', 'settings.manage'))->putJson('/api/v1/admin/call-guide', ['guide' => $guide])->assertStatus(422);
    expect(CallGuide::query()->count())->toBe(0);
})->with([
    'a question matching needs is gone' => function (array &$g): void {
        array_pop($g['sections'][3]['questions']);
        array_shift($g['sections'][3]['questions']);
    },
    'weights are not 100' => function (array &$g): void {
        $g['weights']['impact'] = 21;
    },
    'the first status is gone' => function (array &$g): void {
        array_shift($g['statuses']);
    },
    'a choice without options' => function (array &$g): void {
        $g['sections'][0]['questions'][0]['options'] = [];
    },
    'a condition on nothing' => function (array &$g): void {
        $g['sections'][0]['questions'][0]['show'] = ['question' => 'gone', 'options' => ['a'], 'when_empty' => false];
    },
    'an axis nobody scores' => function (array &$g): void {
        $g['sections'][3]['questions'] = array_map(fn (array $q): array => ['scoring' => null] + $q, $g['sections'][3]['questions']);
    },
]);
