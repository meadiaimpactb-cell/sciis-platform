<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ProjectMeetingRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * «طلبات اللقاءات التعريفية» — tells the team that a visitor asked for a meeting about one of the projects. In-app only:
 * the visitor's number and e-mail stay on the requests screen, where the request is answered.
 */
class ProjectMeetingRequestedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly ProjectMeetingRequest $meeting)
    {
        $this->onQueue('notifications');
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'project_meeting.requested',
            'title' => __('notifications.project_meeting_requested.title'),
            'body' => __('notifications.project_meeting_requested.line', ['name' => $this->meeting->project_name]),
            'link' => '/app/admin/project-meetings',
        ];
    }
}
