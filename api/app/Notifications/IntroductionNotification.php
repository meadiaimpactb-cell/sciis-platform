<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\MemberIntroduction;
use App\Notifications\Concerns\RespectsPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** INV — bilateral meeting asked for through the members' directory: requested (council) | updated (the member who asked). */
class IntroductionNotification extends Notification implements ShouldQueue
{
    use Queueable, RespectsPreferences {
        via as private preferredChannels;
    }

    public function __construct(private readonly MemberIntroduction $introduction, private readonly string $event)
    {
        $this->onQueue('notifications');
    }

    public function category(): string
    {
        return 'meeting';
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return array_values(array_diff($this->preferredChannels($notifiable), ['sms', 'whatsapp']));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__("notifications.introduction.{$this->event}.subject"))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name ?? '']))
            ->line(__("notifications.introduction.{$this->event}.line", $this->params()));
        if ($this->event === 'updated' && filled($this->introduction->council_note)) {
            $mail->line((string) $this->introduction->council_note);
        }

        return $mail->action(__('notifications.introduction.action'), $this->frontendUrl($this->path()));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'introduction.'.$this->event,
            'title' => __("notifications.introduction.{$this->event}.title"),
            'body' => __("notifications.introduction.{$this->event}.line", $this->params()),
            'link' => $this->path(),
        ];
    }

    /** @return array<string, string> */
    private function params(): array
    {
        return ['status' => __('notifications.introduction.statuses.'.$this->introduction->status)];
    }

    private function path(): string
    {
        return $this->event === 'requested' ? '/app/admin/listing-requests?tab=introductions' : '/app/investor/network';
    }
}
