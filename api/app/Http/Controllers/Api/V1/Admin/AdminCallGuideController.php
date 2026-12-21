<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\CallGuide;
use App\Services\Calls\CallGuideService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CALL — editing the call guide. Every save is a new version; an earlier one, or the original, can be put back. */
class AdminCallGuideController extends Controller
{
    public function __construct(private readonly CallGuideService $guide) {}

    /** GET /admin/call-guide */
    public function show(): JsonResponse
    {
        return $this->ok($this->payload());
    }

    /** PUT /admin/call-guide {guide} */
    public function update(Request $request): JsonResponse
    {
        $this->guide->publish((array) $request->input('guide'), $request->user());

        return $this->ok($this->payload());
    }

    /** POST /admin/call-guide/restore {version} — 0 is the guide the council first wrote. */
    public function restore(Request $request): JsonResponse
    {
        $version = (int) $request->validate(['version' => ['required', 'integer', 'min:0']])['version'];
        $this->guide->publish($version === 0 ? CallGuideService::default() : CallGuide::query()->findOrFail($version)->content, $request->user());

        return $this->ok($this->payload());
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'guide' => $this->guide->current(),
            'system' => ['questions' => CallGuideService::SYSTEM, 'statuses' => CallGuideService::SYSTEM_STATUSES],
            'versions' => CallGuide::query()->with('publisher:id,name')->latest('id')->limit(20)->get(['id', 'published_by', 'created_at'])
                ->map(fn (CallGuide $g): array => ['id' => $g->id, 'by' => $g->publisher?->name, 'at' => $g->created_at?->toIso8601String()])->all(),
        ];
    }
}
