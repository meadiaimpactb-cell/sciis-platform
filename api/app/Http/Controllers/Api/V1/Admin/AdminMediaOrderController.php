<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsPost;
use App\Services\AuditLogger;
use App\Services\MediaOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin → content → «المركز الإعلامي»: the articles dragged into the order visitors see. */
class AdminMediaOrderController extends Controller
{
    private const REF = 'regex:/^(news|events)\/[1-9]\d{0,17}$/';

    public function __construct(private readonly MediaOrder $order, private readonly AuditLogger $audit) {}

    /** PUT /admin/content/media/order {item: "news/5", and one of after: "news/7" | before: "events/2" | place: 1; state?} */
    public function update(Request $request): JsonResponse
    {
        $this->assertCan($request);
        $data = $request->validate([
            'item' => ['required', 'string', self::REF],
            'after' => ['nullable', 'string', self::REF, 'different:item', 'required_without_all:before,place', 'prohibits:before,place'],
            'before' => ['nullable', 'string', self::REF, 'different:item', 'prohibits:after,place'],
            'place' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'state' => ['nullable', Rule::in(NewsPost::STATES)],
        ]);

        $moved = $this->order->move($data['item'], $data['after'] ?? null, $data['before'] ?? null, isset($data['place']) ? (int) $data['place'] : null, $data['state'] ?? null);
        $this->audit->log('content.reordered', MediaOrder::find($data['item']), ['place' => $moved['from']], ['place' => $moved['place'], 'section' => $moved['section']], $request->user());

        return response()->json(['data' => $moved, 'message' => __('messages.content.reordered')]);
    }

    /** DELETE /admin/content/media/order/{section} — the newest first again. */
    public function destroy(Request $request, string $section): JsonResponse
    {
        $this->assertCan($request);
        $n = $this->order->reset($section);
        if ($n > 0) {
            $this->audit->log('content.order_reset', null, null, ['section' => $section, 'articles' => $n], $request->user());
        }

        return $this->message(__('messages.content.order_reset'));
    }

    private function assertCan(Request $request): void
    {
        abort_unless($request->user()->can('settings.manage'), 403, __('messages.errors.forbidden'));
    }
}
