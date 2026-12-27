<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\NewsPost;
use App\Services\MediaPublishers;
use App\Services\SettingsService;
use App\Support\SearchText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Admin → content → news → «ترتيب الجهات»: whose news comes first in the media centre. */
class AdminMediaPublishersController extends Controller
{
    public function __construct(private readonly MediaPublishers $publishers, private readonly SettingsService $settings) {}

    /** GET /admin/content/publishers — the order, the articles behind each company, and the author names not in it yet. */
    public function show(Request $request): JsonResponse
    {
        $this->assertCan($request);
        $counts = $others = [];
        foreach ([NewsPost::class, Event::class] as $model) {
            foreach ($model::query()->toBase()->select('author_name')->selectRaw('COUNT(*) as n')->groupBy('author_name')->get() as $row) {
                $key = $this->publishers->keyOf($row->author_name);
                $counts[$key] = ($counts[$key] ?? 0) + (int) $row->n;
                if ($key === MediaPublishers::COUNCIL && filled($row->author_name)) {
                    $others[$row->author_name] = ($others[$row->author_name] ?? 0) + (int) $row->n;
                }
            }
        }
        arsort($others);

        return $this->ok([
            'items' => array_map(fn (array $p): array => $p + ['count' => $counts[$p['key']] ?? 0], $this->publishers->all()),
            'others' => array_map(fn (string $name, int $n): array => ['name' => $name, 'count' => $n], array_keys($others), $others),
        ]);
    }

    /** PUT /admin/content/publishers {items: [{key?, name, name_en}]} in the order visitors will see. */
    public function update(Request $request): JsonResponse
    {
        $this->assertCan($request);
        $data = $request->validate([
            'items' => ['required', 'array', 'list', 'min:1', 'max:'.MediaPublishers::MAX],
            'items.*.key' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'distinct'],
            'items.*.name' => ['nullable', 'string', 'max:120'],
            'items.*.name_en' => ['nullable', 'string', 'max:120'],
        ]);

        // validated data comes back grouped by field: an entry without a key would lose its place
        ksort($data['items']);
        $names = [];
        foreach ($data['items'] as $i => $item) {
            if (($item['key'] ?? null) === MediaPublishers::COUNCIL) {
                continue;
            }
            $name = SearchText::plain((string) ($item['name'] ?? ''));
            if ($name === '' || in_array($name, $names, true)) {
                throw ValidationException::withMessages(["items.{$i}.name" => __($name === '' ? 'messages.content.publisher_name' : 'messages.content.publisher_twice')]);
            }
            $names[] = $name;
        }

        $this->settings->set(MediaPublishers::SETTING, $this->publishers->keyed($data['items']), $request->user(), 'content');

        return $this->show($request);
    }

    private function assertCan(Request $request): void
    {
        abort_unless($request->user()->can('settings.manage'), 403, __('messages.errors.forbidden'));
    }
}
