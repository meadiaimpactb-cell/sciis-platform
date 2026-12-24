<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Directory;

use App\Enums\FocusArea;
use App\Enums\MembershipStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\InvestorProfile;
use App\Models\MemberIntroduction;
use App\Models\User;
use App\Notifications\IntroductionNotification;
use App\Services\AuditLogger;
use App\Services\Listings\ListingViewer;
use App\Services\NotificationService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** INV — members who agreed to be listed (name, short bio, interests only), bilateral meetings and members' events. */
class NetworkController extends Controller
{
    public function __construct(private readonly SettingsService $settings) {}

    /** GET /investor/network/members?focus=&q= */
    public function members(Request $request): JsonResponse
    {
        $this->assertOn();
        $viewer = ListingViewer::forUser($request->user());
        $query = InvestorProfile::query()->with(['user.membership'])->where('directory_opt_in', true)->where('user_id', '!=', $request->user()->id)
            ->whereHas('user', fn ($q) => $q->active()->whereHas('membership', fn ($m) => $m->where('status', MembershipStatus::Approved->value)))
            ->when($request->filled('focus'), fn ($q) => $q->whereJsonContains('focus_areas', $request->string('focus')->toString()))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('directory_bio', 'like', '%'.$request->string('q')->toString().'%')->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$request->string('q')->toString().'%'))))
            ->orderBy('id');
        $total = (clone $query)->count();
        $limit = $viewer->isPartner() ? null : max(0, $this->settings->int('network.affiliate_limit', 12));
        $open = MemberIntroduction::query()->where('requester_user_id', $request->user()->id)->where('status', 'requested')->pluck('target_user_id');

        return response()->json([
            'data' => $query->limit($limit ?? 200)->get()->map(fn (InvestorProfile $p): array => [
                'id' => $p->user->uuid, 'name' => $p->user->name, 'bio' => $p->directory_bio, 'tier' => $p->user->membership?->effectiveTier()->label(),
                'interests' => array_values(array_filter(array_map(fn ($f): ?string => FocusArea::tryFrom((string) $f)?->label(), (array) $p->focus_areas))),
                'introduction_open' => $open->contains($p->user_id),
            ])->all(),
            'meta' => ['total' => $total, 'shown' => $limit === null ? $total : min($total, $limit), 'limited' => $limit !== null && $total > $limit, 'listed' => (bool) $request->user()->investorProfile?->directory_opt_in],
        ]);
    }

    /** POST /investor/network/introductions {member_id, note?} — the council arranges the meeting, no contact is shown. */
    public function introduce(Request $request, NotificationService $notifications, AuditLogger $audit): JsonResponse
    {
        $this->assertOn();
        // Only a listed member can ask: the other side must be able to see who is asking.
        if (! $request->user()->investorProfile?->directory_opt_in) {
            throw new DomainException(__('listings.errors.network_off'), 'not_listed', 422);
        }
        $data = $request->validate(['member_id' => ['required', 'uuid'], 'note' => ['nullable', 'string', 'max:500']]);
        $target = User::query()->where('uuid', $data['member_id'])->whereHas('investorProfile', fn ($q) => $q->where('directory_opt_in', true))->firstOrFail();
        abort_if($target->id === $request->user()->id, 422);
        if (MemberIntroduction::query()->where('requester_user_id', $request->user()->id)->where('target_user_id', $target->id)->where('status', 'requested')->exists()) {
            throw new DomainException(__('listings.errors.intro_open'), 'introduction_open', 422);
        }
        $row = MemberIntroduction::query()->create(['requester_user_id' => $request->user()->id, 'target_user_id' => $target->id, 'note' => $data['note'] ?? null]);
        $audit->log('introduction.requested', $row, null, ['target' => $target->id], $request->user());
        $notifications->sendToMany(User::query()->staff()->active()->permission('nominations.manage')->get(), new IntroductionNotification($row, 'requested'));

        return $this->ok(['id' => $row->uuid, 'status' => $row->status], 201);
    }

    /** GET /investor/network/introductions — the ones I asked for. */
    public function introductions(Request $request): JsonResponse
    {
        $rows = MemberIntroduction::query()->with('target')->where('requester_user_id', $request->user()->id)->latest('id')->limit(50)->get();

        return response()->json(['data' => $rows->map(fn (MemberIntroduction $i): array => [
            'id' => $i->uuid, 'member' => $i->target?->name, 'note' => $i->note, 'status' => $i->status, 'status_label' => __('notifications.introduction.statuses.'.$i->status), 'council_note' => $i->council_note, 'created_at' => $i->created_at?->toIso8601String(),
        ])->all()]);
    }

    /** GET /investor/network/events — public and members' events; partners also see partners' events. */
    public function events(Request $request): JsonResponse
    {
        $viewer = ListingViewer::forUser($request->user());
        $events = Event::query()->published()->whereIn('audience', $viewer->isPartner() ? ['public', 'members', 'partners'] : ['public', 'members'])
            ->where(fn ($q) => $q->where('starts_at', '>=', now()->subDays(90)))->orderBy('starts_at')->limit(100)->get();
        $mine = EventRegistration::query()->active()->where('user_id', $request->user()->id)->pluck('event_id');

        return response()->json(['data' => $events->map(fn (Event $e): array => [
            'slug' => $e->slug, 'title' => $e->title(), 'summary' => ($e->shows('summary') ? $e->localized('summary') : null) ?: $e->body(),
            'starts_at' => $e->shows('date') ? $e->starts_at?->toIso8601String() : null, 'ends_at' => $e->shows('date') ? $e->ends_at?->toIso8601String() : null, 'location' => $e->shows('location') ? $e->place() : null,
            'audience' => $e->audience, 'audience_label' => __('listings.event_audience.'.$e->audience), 'registration_enabled' => $e->shows('registration') && $e->registration_enabled, 'registration_url' => $e->shows('registration') ? $e->registration_url : null,
            'registered' => $mine->contains($e->id), 'is_past' => $e->isPast(),
        ])->all()]);
    }

    private function assertOn(): void
    {
        if (! $this->settings->bool('modules.network', true)) {
            throw new DomainException(__('listings.errors.module_off'), 'module_off', 404);
        }
    }
}
