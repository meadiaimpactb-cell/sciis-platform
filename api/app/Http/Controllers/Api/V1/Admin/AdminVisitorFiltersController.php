<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Calls\CallRequests;
use App\Services\Listings\DirectoryFilters;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admin → content → «التصفية وطلب الاتصال»: the filters visitors see in each directory, and the «request a call» form. */
class AdminVisitorFiltersController extends Controller
{
    public function __construct(private readonly DirectoryFilters $filters, private readonly SettingsService $settings, private readonly CallRequests $requests) {}

    /** GET /admin/visitor-filters */
    public function show(): JsonResponse
    {
        $defaults = fn (string $kind): array => array_map(fn (string $key, string $place): array => ['key' => $key, 'place' => $place], array_keys(DirectoryFilters::DEFAULTS[$kind]), DirectoryFilters::DEFAULTS[$kind]);

        return $this->ok([
            'call_request_open' => $this->requests->open(),
            'directories' => array_combine(array_keys(DirectoryFilters::DEFAULTS), array_map(fn (string $kind): array => $this->filters->config($kind) + ['defaults' => $defaults($kind)], array_keys(DirectoryFilters::DEFAULTS))),
            'bar_only' => DirectoryFilters::BAR_ONLY,
            'max_quick' => DirectoryFilters::MAX_QUICK,
        ]);
    }

    /** PUT /admin/visitor-filters {call_request_open, directories: {kind: {quick_open, items: [{key, place}]}}} */
    public function update(Request $request): JsonResponse
    {
        $rules = ['call_request_open' => ['required', 'boolean'], 'directories' => ['required', 'array:'.implode(',', array_keys(DirectoryFilters::DEFAULTS))]];
        foreach (DirectoryFilters::DEFAULTS as $kind => $keys) {
            $rules += [
                "directories.$kind" => ['required', 'array'],
                "directories.$kind.quick_open" => ['required', 'boolean'],
                "directories.$kind.items" => ['required', 'array', 'size:'.count($keys)],
                "directories.$kind.items.*.key" => ['required', 'distinct', Rule::in(array_keys($keys))],
                "directories.$kind.items.*.place" => ['required', Rule::in(DirectoryFilters::PLACES)],
            ];
        }
        $data = $request->validate($rules);
        foreach ($data['directories'] as $kind => $directory) {
            $quick = array_column(array_filter($directory['items'], fn (array $i): bool => $i['place'] === 'quick'), 'key');
            if (count($quick) > DirectoryFilters::MAX_QUICK || array_intersect($quick, DirectoryFilters::BAR_ONLY) !== []) {
                throw ValidationException::withMessages(["directories.$kind.items" => [__('listings.filters.quick_limit', ['max' => DirectoryFilters::MAX_QUICK])]]);
            }
        }
        foreach ($data['directories'] as $kind => $directory) {
            $this->settings->set('directory.filters.'.$kind, [
                'quick_open' => (bool) $directory['quick_open'],
                'items' => array_map(fn (array $i): array => ['key' => $i['key'], 'place' => $i['place']], array_values($directory['items'])),
            ], $request->user(), 'directory');
        }
        $this->settings->set(CallRequests::SETTING, (bool) $data['call_request_open'], $request->user(), 'calls');

        return $this->show();
    }
}
