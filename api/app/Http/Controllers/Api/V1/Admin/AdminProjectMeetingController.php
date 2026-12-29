<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\PortfolioProject;
use App\Models\ProjectMeetingRequest;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → «طلبات اللقاءات التعريفية»: the visitors who asked for a meeting about one of the projects of «مشاريعنا», with
 * the number and e-mail each left. The team records what happened (called, met, closed), keeps a note, and deletes what
 * is not a real request. Open to the people who run the site's content and to the call desk.
 */
class AdminProjectMeetingController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /admin/project-meetings?status=&project= — unanswered requests first, then the latest. */
    public function index(Request $request): JsonResponse
    {
        $this->assertCan($request);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(ProjectMeetingRequest::STATUSES)],
            'project' => ['nullable', 'integer'],
        ]);
        $project = isset($filters['project']) ? (int) $filters['project'] : null;

        $paginator = ProjectMeetingRequest::query()
            ->with(['project', 'handler'])
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($project, fn (Builder $q, int $id) => $q->where('portfolio_project_id', $id))
            ->orderByRaw("CASE WHEN status = 'new' THEN 0 ELSE 1 END")
            ->orderByDesc('requested_at')->orderByDesc('id')
            ->paginate($this->perPage($request));

        // how many requests each state holds, for the project chosen (the tabs of the screen)
        $counts = ProjectMeetingRequest::query()
            ->when($project, fn (Builder $q, int $id) => $q->where('portfolio_project_id', $id))
            ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        // the projects somebody asked about, for the filter
        $asked = ProjectMeetingRequest::query()->whereNotNull('portfolio_project_id')->distinct()->pluck('portfolio_project_id');

        return response()->json([
            'data' => collect($paginator->items())->map(fn (ProjectMeetingRequest $m): array => $this->one($m))->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total(), 'per_page' => $paginator->perPage(),
                'counts' => collect(ProjectMeetingRequest::STATUSES)->mapWithKeys(fn (string $s): array => [$s => (int) ($counts[$s] ?? 0)])->all(),
                'projects' => PortfolioProject::query()->whereIn('id', $asked)->ordered()->get()
                    ->map(fn (PortfolioProject $p): array => ['id' => $p->id, 'name' => $p->localized('name')])->all(),
            ],
        ]);
    }

    /** GET /admin/project-meetings/count — how many requests nobody answered yet (the side menu's badge). */
    public function count(Request $request): JsonResponse
    {
        $this->assertCan($request);

        return $this->ok(['new' => ProjectMeetingRequest::query()->where('status', 'new')->count()]);
    }

    /** PATCH /admin/project-meetings/{meeting} {status?, note?} */
    public function update(Request $request, ProjectMeetingRequest $meeting): JsonResponse
    {
        $this->assertCan($request);
        $data = $request->validate([
            'status' => ['sometimes', 'required', Rule::in(ProjectMeetingRequest::STATUSES)],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $was = $meeting->status;
        $meeting->fill($data);
        if (array_key_exists('status', $data) && $data['status'] !== $was) {
            // whoever moves a request is the one who dealt with it; back to «new», nobody has yet
            $meeting->handled_by = $data['status'] === 'new' ? null : $request->user()->id;
            $meeting->handled_at = $data['status'] === 'new' ? null : now();
        }
        $meeting->save();

        // the trail keeps what changed, not the words of the note
        $this->audit->log('project_meeting.updated', $meeting, ['status' => $was], ['status' => $meeting->status, 'note' => array_key_exists('note', $data)], $request->user());

        return response()->json(['data' => $this->one($meeting->load(['project', 'handler'])), 'message' => __('messages.saved')]);
    }

    /** DELETE /admin/project-meetings/{meeting} — a request that is not real, or one the visitor asked to remove. */
    public function destroy(Request $request, ProjectMeetingRequest $meeting): JsonResponse
    {
        $this->assertCan($request);
        $this->audit->log('project_meeting.deleted', $meeting, ['project' => $meeting->project_name, 'status' => $meeting->status, 'requested_at' => $meeting->requested_at?->toIso8601String()], null, $request->user());
        $meeting->delete();

        return $this->message(__('messages.deleted'));
    }

    /** @return array<string, mixed> */
    private function one(ProjectMeetingRequest $m): array
    {
        $project = $m->project;

        return [
            'id' => $m->id,
            // the project as it is named now; the name it had when asked if it was deleted since
            'project' => $project === null ? null : ['id' => $project->id, 'slug' => $project->slug, 'name' => $project->localized('name'), 'logo' => $project->logo, 'is_visible' => $project->is_visible],
            'project_name' => $project?->localized('name') ?? $m->project_name,
            'phone' => $m->phone,
            'email' => $m->email,
            'locale' => $m->locale,
            'status' => $m->status,
            'note' => $m->note,
            'times' => $m->times,
            'requested_at' => $m->requested_at?->toIso8601String(),
            'handled_by' => $m->handler?->name,
            'handled_at' => $m->handled_at?->toIso8601String(),
        ];
    }

    private function assertCan(Request $request): void
    {
        if (! $request->user()->canAny(ProjectMeetingRequest::PERMISSIONS)) {
            abort(403, __('messages.errors.forbidden'));
        }
    }
}
