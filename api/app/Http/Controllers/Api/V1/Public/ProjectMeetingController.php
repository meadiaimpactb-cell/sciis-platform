<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StoreProjectMeetingRequest;
use App\Models\PortfolioProject;
use App\Models\ProjectMeetingRequest;
use App\Models\User;
use App\Notifications\ProjectMeetingRequestedNotification;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\SettingsService;
use App\Support\SiteState;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * «اطلب لقاءً تعريفيًا» — the form behind the button on every project of «مشاريعنا»: a visitor leaves a mobile number
 * and an e-mail, and the council's team finds the request in admin → «طلبات اللقاءات التعريفية».
 */
class ProjectMeetingController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly NotificationService $notifications) {}

    /** POST /public/portfolio/{slug}/meeting-requests {phone, email} (honeypot + throttle:meeting-request). */
    public function store(StoreProjectMeetingRequest $request, string $slug, SettingsService $settings): JsonResponse
    {
        // the form exists only where a visitor can reach it: the page is open, the button is shown, the project is visible
        abort_unless($settings->bool('modules.portfolio', true), 404);
        abort_if(in_array(ProjectMeetingRequest::BUTTON, SiteState::data()['hidden'], true), 404);
        $project = PortfolioProject::query()->visible()->where('slug', $slug)->firstOrFail();

        $data = $request->safe()->only(['phone', 'email']);
        $locale = app()->getLocale() === 'en' ? 'en' : 'ar';

        $meeting = DB::transaction(function () use ($project, $data, $locale): ProjectMeetingRequest {
            // Sent again before anyone answered: the same row comes back to the top, counted, instead of a second one.
            $again = ProjectMeetingRequest::query()
                ->where('portfolio_project_id', $project->id)->where('phone', $data['phone'])->where('status', 'new')
                ->lockForUpdate()->first();
            if ($again !== null) {
                $again->fill(['email' => $data['email'], 'locale' => $locale, 'times' => $again->times + 1, 'requested_at' => now()])->save();

                return $again;
            }

            return ProjectMeetingRequest::query()->create($data + [
                'portfolio_project_id' => $project->id,
                'project_name' => $project->name_ar,
                'locale' => $locale,
                'requested_at' => now(),
            ]);
        });

        $this->audit->log($meeting->wasRecentlyCreated ? 'project_meeting.requested' : 'project_meeting.requested_again', $meeting, null, ['project' => $project->slug]);
        if ($meeting->wasRecentlyCreated) {
            $this->notifications->sendToMany(
                User::query()->staff()->active()->permission(ProjectMeetingRequest::PERMISSIONS)->get(),
                new ProjectMeetingRequestedNotification($meeting),
            );
        }

        return $this->message(__('messages.project_meeting.received'), 201);
    }
}
