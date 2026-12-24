<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PortfolioProjectRequest;
use App\Http\Resources\PortfolioProjectResource;
use App\Models\PortfolioProject;
use App\Services\AuditLogger;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Admin → content → «مشاريعنا»: the projects of the showcase — add, edit, show or hide, choose the ones of the home
 * page, order by dragging, delete. Images are uploaded through POST /admin/content/media and sent here as
 * {url, path, width, height}. Same permission as the rest of the site's content (settings.manage).
 */
class AdminPortfolioController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /admin/portfolio — every project in the council's order, hidden ones included. */
    public function index(Request $request, SettingsService $settings): JsonResponse
    {
        $this->assertCan($request);
        $items = PortfolioProject::query()->ordered()->get();

        return response()->json([
            'data' => $items->map(fn (PortfolioProject $p): array => $this->one($p, $request))->all(),
            'meta' => [
                'home_limit' => PortfolioProject::HOME_LIMIT,
                'page_open' => $settings->bool('modules.portfolio', true),
                'home_open' => $settings->bool('modules.portfolio_home', true),
            ],
        ]);
    }

    /** POST /admin/portfolio — a new project goes to the end of the list. */
    public function store(PortfolioProjectRequest $request): JsonResponse
    {
        $this->assertCan($request);
        $data = $this->payload($request->validated());
        $data['slug'] = $this->uniqueSlug($data['slug'] ?? null, $data['name_en'] ?? null);
        $data['sort'] = (int) PortfolioProject::query()->max('sort') + 1;

        $project = PortfolioProject::query()->create($data + ['created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);
        $this->audit->log('portfolio.created', $project, null, ['slug' => $project->slug, 'name' => $project->name_ar], $request->user());

        return response()->json(['data' => $this->one($project, $request)], 201);
    }

    /** PATCH /admin/portfolio/{project} — any of its fields, the switches included. */
    public function update(PortfolioProjectRequest $request, PortfolioProject $project): JsonResponse
    {
        $this->assertCan($request);
        $data = $this->payload($request->validated());
        if (array_key_exists('slug', $data)) {
            if ($data['slug'] === null || $data['slug'] === '' || $data['slug'] === $project->slug) {
                unset($data['slug']); // never blank an existing slug
            } else {
                $data['slug'] = $this->uniqueSlug($data['slug'], null);
            }
        }

        $before = $project->only(array_keys($data));
        $project->fill($data + ['updated_by' => $request->user()->id])->save();
        $this->audit->log('portfolio.updated', $project, $before, $project->only(array_keys($data)), $request->user());

        return $this->ok($this->one($project, $request));
    }

    /** DELETE /admin/portfolio/{project} */
    public function destroy(Request $request, PortfolioProject $project): JsonResponse
    {
        $this->assertCan($request);
        $this->audit->log('portfolio.deleted', $project, $project->toArray(), null, $request->user());
        $project->delete();

        return $this->message(__('messages.deleted'));
    }

    /**
     * PUT /admin/portfolio/order {ids: [...]} — the order visitors see. Projects left out of the list (added by a
     * colleague meanwhile) keep their place after the listed ones.
     */
    public function reorder(Request $request): JsonResponse
    {
        $this->assertCan($request);
        $ids = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'distinct'],
        ])['ids'];

        $known = PortfolioProject::query()->ordered()->pluck('id')->all();
        $order = [...array_values(array_intersect($ids, $known)), ...array_values(array_diff($known, $ids))];

        DB::transaction(function () use ($order): void {
            foreach ($order as $position => $id) {
                // a plain update: only rows whose place changed get a new `updated_at`
                PortfolioProject::query()->whereKey($id)->where('sort', '!=', $position + 1)->update(['sort' => $position + 1, 'updated_at' => now()]);
            }
        });
        $this->audit->log('portfolio.reordered', null, ['ids' => $known], ['ids' => $order], $request->user());

        return response()->json([
            'data' => PortfolioProject::query()->ordered()->get()->map(fn (PortfolioProject $p): array => $this->one($p, $request))->all(),
            'message' => __('messages.portfolio.reordered'),
        ]);
    }

    /** @return array<string, mixed> */
    private function one(PortfolioProject $project, Request $request): array
    {
        return (new PortfolioProjectResource($project))->forEditing()->resolve($request);
    }

    /**
     * Empty texts are stored as nothing, images keep only their known keys.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $data[$key] = $value === '' && $key !== 'name_ar' ? null : $value;
            }
        }
        foreach (['logo', 'cover'] as $image) {
            if (is_array($data[$image] ?? null)) {
                $img = $data[$image];
                $data[$image] = [
                    'url' => (string) $img['url'],
                    'path' => $img['path'] ?? null,
                    'width' => isset($img['width']) ? (int) $img['width'] : null,
                    'height' => isset($img['height']) ? (int) $img['height'] : null,
                ];
            }
        }
        if (isset($data['brand_color'])) {
            $data['brand_color'] = strtoupper($data['brand_color']);
        }

        return $data;
    }

    /** Explicit slug → the English name → `project-{n}`; always unique. */
    private function uniqueSlug(?string $slug, ?string $nameEn): string
    {
        $base = Str::limit($slug !== null && $slug !== '' ? $slug : Str::slug((string) $nameEn), 150, '');
        if ($base === '') {
            $n = PortfolioProject::query()->count() + 1;
            while (PortfolioProject::query()->where('slug', "project-{$n}")->exists()) {
                $n++;
            }

            return "project-{$n}";
        }
        $candidate = $base;
        $i = 2;
        while (PortfolioProject::query()->where('slug', $candidate)->exists()) {
            $candidate = $base.'-'.$i++;
        }

        return $candidate;
    }

    private function assertCan(Request $request): void
    {
        if (! $request->user()->can('settings.manage')) {
            abort(403, __('messages.errors.forbidden'));
        }
    }
}
