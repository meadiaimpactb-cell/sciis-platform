<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\MembershipStatus;
use App\Exports\DatasetExport;
use App\Http\Controllers\Controller;
use App\Models\CallAttempt;
use App\Models\CallLead;
use App\Models\CallMark;
use App\Models\InvestorProfile;
use App\Services\AuditLogger;
use App\Services\Calls\CallDesk;
use App\Services\Calls\CallGuideService;
use App\Services\Calls\LeadImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/** CALL — the call desk: the organisations of a programme, what they said on the phone, each caller's shortlist. */
class AdminCallController extends Controller
{
    /** Platform sector → the sector's name in the application form; any other sector is SECTOR_OTHER. */
    private const SECTORS = [
        'education' => 'تعليمي', 'health' => 'صحي', 'housing' => 'إسكان', 'environment' => 'بيئي',
        'employment' => 'اقتصادي وريادة أعمال', 'financial_inclusion' => 'اقتصادي وريادة أعمال',
    ];

    private const SECTOR_OTHER = 'اجتماعي وتنموي';

    public function __construct(private readonly CallDesk $desk, private readonly CallGuideService $guide, private readonly AuditLogger $audit) {}

    /** GET /admin/calls — the guide in use and every lead. */
    public function index(Request $request): JsonResponse
    {
        return $this->ok([
            'guide' => $this->guide->current(),
            'leads' => $this->desk->rows($request->user()),
            'fields' => array_map(fn (string $key): array => ['key' => $key, 'label' => __('calls.fields.'.$key), 'max' => CallLead::COLUMNS[$key] ?? CallLead::TEXT_MAX, 'long' => ! isset(CallLead::COLUMNS[$key])], array_keys(CallLead::FIELDS)),
            'can_edit_guide' => $request->user()->can('settings.manage'),
        ]);
    }

    /** GET /admin/calls/{lead} */
    public function show(Request $request, CallLead $lead): JsonResponse
    {
        $this->audit->logThrottled('call_lead.viewed', $lead, $request->user());

        return $this->lead($request, $lead);
    }

    /** POST /admin/calls {name, …fields} — an organisation that did not come through a file. */
    public function store(Request $request): JsonResponse
    {
        $lead = (new CallLead(['status' => 'new', 'origin' => 'manual']))->fillFields($this->fields($request));
        $lead->save();
        $this->audit->log('call_lead.created', $lead, null, ['name' => $lead->name], $request->user());

        return $this->lead($request, $lead, 201);
    }

    /** PUT /admin/calls/{lead}/fields {…fields} — corrects what the application form said. */
    public function updateFields(Request $request, CallLead $lead): JsonResponse
    {
        $lead->fillFields($this->fields($request));
        $changed = array_keys($lead->getDirty());
        $lead->save();
        $this->audit->log('call_lead.updated', $lead, null, ['fields' => $changed], $request->user());

        return $this->lead($request, $lead);
    }

    /** PATCH /admin/calls/{lead} {answers?: {question: value}, status?, next_on?, notes?} — only what changed, so two people can work on one lead. */
    public function update(Request $request, CallLead $lead): JsonResponse
    {
        $data = $request->validate([
            'answers' => ['sometimes', 'array', 'max:200'],
            'status' => ['sometimes', 'required', Rule::in(array_column($this->guide->current()['statuses'], 'id'))],
            'next_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:'.CallLead::TEXT_MAX],
        ], [], (array) __('calls.attributes'));
        $questions = array_column($this->guide->questions(), null, 'id');
        $changes = [];
        foreach ($data['answers'] ?? [] as $id => $value) {
            if (! isset($questions[$id])) {
                throw ValidationException::withMessages(['answers.'.$id => [__('calls.errors.question')]]);
            }
            $changes[$id] = $this->guide->clean($questions[$id], $value);
        }

        $before = $lead->only(['status']);
        $lead = DB::transaction(function () use ($lead, $data, $changes, $request): CallLead {
            $fresh = CallLead::query()->lockForUpdate()->findOrFail($lead->id);
            $fresh->fill(array_diff_key($data, ['answers' => 1]));
            if ($changes !== []) {
                $fresh->answers = array_filter([...(array) $fresh->answers, ...$changes], fn (mixed $v): bool => $v !== null);
            }
            $this->worked($fresh, $request);

            return $fresh;
        });
        if ($before['status'] !== $lead->status) {
            $this->audit->log('call_lead.status_changed', $lead, $before, $lead->only(['status']), $request->user());
        } else {
            $this->audit->logThrottled('call_lead.answered', $lead, $request->user());
        }

        return $this->lead($request, $lead);
    }

    /** DELETE /admin/calls/{lead} */
    public function destroy(Request $request, CallLead $lead): JsonResponse
    {
        $this->audit->log('call_lead.deleted', $lead, ['name' => $lead->name, 'licence_no' => $lead->licence_no], null, $request->user());
        $lead->delete();

        return $this->ok();
    }

    /** POST /admin/calls/{lead}/attempts — a call was made just now. */
    public function attempt(Request $request, CallLead $lead): JsonResponse
    {
        $lead->attempts()->create(['user_id' => $request->user()->id, 'created_at' => now()]);
        $this->worked($lead, $request);

        return $this->lead($request, $lead, 201);
    }

    /** DELETE /admin/calls/{lead}/attempts/{attempt} — one's own, pressed by mistake. */
    public function undoAttempt(Request $request, CallLead $lead, CallAttempt $attempt): JsonResponse
    {
        abort_unless($attempt->call_lead_id === $lead->id, 404);
        abort_unless($attempt->user_id === $request->user()->id, 403);
        $attempt->delete();

        return $this->lead($request, $lead);
    }

    /** PUT /admin/calls/{lead}/mark {value: 1 on my list | -1 left out | 0 undecided} */
    public function mark(Request $request, CallLead $lead): JsonResponse
    {
        $value = (int) $request->validate(['value' => ['required', 'integer', 'in:-1,0,1']])['value'];
        $value === 0
            ? $lead->marks()->where('user_id', $request->user()->id)->delete()
            : CallMark::query()->upsert([['call_lead_id' => $lead->id, 'user_id' => $request->user()->id, 'value' => $value]], ['call_lead_id', 'user_id'], ['value']);

        return $this->ok(['mark' => $value]);
    }

    /** POST /admin/calls/import {file, save?, update?} — without `save` it only says what would come in. */
    public function import(Request $request, LeadImporter $importer): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'extensions:'.implode(',', LeadImporter::EXTENSIONS)],
            'save' => ['sometimes', 'boolean'], 'update' => ['sometimes', 'boolean'],
        ], [], (array) __('calls.attributes'));
        $result = $importer->run($request->file('file'), $request->user(), $request->boolean('save'), $request->boolean('update'));
        if ($request->boolean('save')) {
            $this->audit->log('call_lead.imported', null, null, array_diff_key($result, ['sample' => 1]), $request->user());
        }

        return $this->ok($result);
    }

    /** GET /admin/calls/template.xlsx — an empty sheet with the headings the import knows. */
    public function template(): Response
    {
        $columns = array_map(fn (string $key): array => ['key' => $key, 'label' => __('calls.fields.'.$key)], array_keys(CallLead::FIELDS));

        return Excel::download(new DatasetExport(['title' => __('calls.export.title'), 'columns' => $columns, 'rows' => []]), 'sciis-calls-template.xlsx');
    }

    /** GET /admin/calls/export.xlsx — everything recorded, one row per organisation. */
    public function export(Request $request): Response
    {
        $questions = $this->guide->questions();
        $columns = [];
        foreach (['name', 'contact_name', 'phone', 'email', 'sector', 'city'] as $key) {
            $columns[] = ['key' => $key, 'label' => __('calls.fields.'.$key)];
        }
        foreach (['priority', 'status', 'next_on', 'attempts', 'worked_by', 'verdict', 'readiness', 'feasibility', 'impact', 'score', 'application_score', 'blockers'] as $key) {
            $columns[] = ['key' => $key, 'label' => __('calls.export.'.$key)];
        }
        foreach ($questions as $q) {
            $columns[] = ['key' => 'q_'.$q['id'], 'label' => $q['text']];
        }
        $columns[] = ['key' => 'notes', 'label' => __('calls.export.notes')];

        $leads = CallLead::query()->get(['uuid', 'answers', 'notes'])->keyBy('uuid');
        $rows = array_map(function (array $row) use ($leads, $questions): array {
            $lead = $leads[$row['id']];
            $answers = (array) $lead->answers;
            $line = [
                ...$row, ...($row['started'] ? $row['axes'] : []),
                'score' => $row['started'] ? $row['score'] : null,
                'status' => $this->guide->statusLabel($row['status']),
                'verdict' => $row['verdict_label'],
                'blockers' => implode('، ', $row['blockers']),
                'notes' => $lead->notes,
            ];
            foreach ($questions as $q) {
                $line['q_'.$q['id']] = CallGuideService::visible($q, $answers) ? CallGuideService::words($q, $answers[$q['id']] ?? null) : null;
            }

            // Text someone typed that begins like a formula must stay text in Excel.
            return array_map(fn (mixed $v): mixed => is_string($v) && preg_match('/^[=+\-@]/', $v) === 1 ? "'".$v : $v, $line);
        }, $this->desk->rows($request->user()));
        $this->audit->log('call_lead.exported', null, null, ['count' => count($rows)], $request->user());

        return Excel::download(new DatasetExport(['title' => __('calls.export.title'), 'columns' => $columns, 'rows' => $rows]), 'sciis-calls-'.now()->format('Y-m-d').'.xlsx');
    }

    /** GET /admin/calls/investors — approved members with the preferences matching starts from. */
    public function investors(Request $request): JsonResponse
    {
        if (! $request->user()->canAny(['nominations.manage', 'memberships.review'])) {
            return $this->ok([]);
        }

        return $this->ok(InvestorProfile::query()
            ->whereHas('user.membership', fn ($q) => $q->where('status', MembershipStatus::Approved->value))
            ->with(['user:id,name', 'sectors', 'regions', 'investmentRange'])->get()
            ->map(fn (InvestorProfile $p): array => [
                'id' => $p->user_id, 'name' => $p->user->name,
                'sectors' => $p->sectors->map(fn ($s): string => self::SECTORS[$s->key] ?? self::SECTOR_OTHER)->unique()->values()->all(),
                'regions' => $p->regions->map(fn ($r): ?string => $this->desk->regionId($r->label_ar))->filter()->unique()->values()->all(),
                'min' => $p->investmentRange?->meta['min'] ?? null, 'max' => $p->investmentRange?->meta['max'] ?? null,
            ])->sortBy('name')->values()->all());
    }

    /** @return array<string, ?string> */
    private function fields(Request $request): array
    {
        $rules = [];
        foreach (array_keys(CallLead::FIELDS) as $key) {
            $rules[$key] = ['sometimes', 'nullable', 'string', 'max:'.(CallLead::COLUMNS[$key] ?? CallLead::TEXT_MAX)];
        }
        $rules['name'] = [$request->isMethod('POST') ? 'required' : 'sometimes', 'required', 'string', 'min:2', 'max:'.CallLead::COLUMNS['name']];
        $rules['email'][] = 'email';

        return $request->validate($rules, [], (array) __('calls.fields'));
    }

    private function worked(CallLead $lead, Request $request): void
    {
        $lead->fill(['worked_by' => $request->user()->id, 'worked_at' => now()])->save();
        $lead->unsetRelation('worker');
    }

    private function lead(Request $request, CallLead $lead, int $status = 200): JsonResponse
    {
        return $this->ok($this->desk->show($lead, $request->user()), $status);
    }
}
