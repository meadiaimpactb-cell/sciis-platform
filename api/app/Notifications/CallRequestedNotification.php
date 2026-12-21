<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\CallLead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** CALL — tells the call desk that an organisation asked on the site to be called. In-app only: the desk is where it is answered. */
class CallRequestedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly CallLead $lead)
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
            'type' => 'call.requested',
            'title' => __('notifications.call_requested.title'),
            'body' => __('notifications.call_requested.line', ['name' => $this->lead->name, 'ref' => $this->lead->reference_no]),
            'link' => '/app/admin/calls?org='.$this->lead->uuid,
        ];
    }
}
