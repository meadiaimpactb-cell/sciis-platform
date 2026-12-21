<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Listing;
use App\Models\User;
use App\Notifications\Concerns\RespectsPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * DIR — a directory profile: submitted | update_submitted (council), published | changes_requested | stale (owner),
 * match | new_listing | changed (members and followers). In-app and e-mail; never SMS.
 */
class ListingNotification extends Notification implements ShouldQueue
{
    use Queueable, RespectsPreferences {
        via as private preferredChannels;
    }

    private const ALERTS = ['match', 'new_listing', 'changed'];

    public function __construct(private readonly Listing $listing, private readonly string $event, private readonly string $note = '')
    {
        $this->onQueue('notifications');
    }

    public function category(): string
    {
        return in_array($this->event, self::ALERTS, true) ? 'alerts' : 'opportunity';
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return array_values(array_diff($this->preferredChannels($notifiable), ['sms', 'whatsapp']));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $key = "notifications.listing.{$this->event}";

        return (new MailMessage)
            ->subject(__($key.'.subject', $this->params()))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name ?? '']))
            ->line(__($key.'.line', $this->params()))
            ->action(__($key.'.action'), $this->frontendUrl($this->path($notifiable)));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'listing.'.$this->event,
            'title' => __("notifications.listing.{$this->event}.title", $this->params()),
            'body' => __("notifications.listing.{$this->event}.line", $this->params()),
            'listing_uuid' => $this->listing->uuid,
            'link' => $this->path($notifiable),
        ];
    }

    /** @return array<string, string> */
    private function params(): array
    {
        return ['name' => $this->listing->displayName(), 'note' => $this->note];
    }

    private function path(object $notifiable): string
    {
        $workspace = '/app/'.$this->listing->type->workspace();

        return match ($this->event) {
            'submitted', 'update_submitted' => '/app/admin/listings/'.$this->listing->uuid,
            'published', 'changes_requested', 'stale' => $workspace.'/profile',
            default => ($notifiable instanceof User && $notifiable->locale === 'en' ? '/en' : '').$this->listing->path(),
        };
    }
}
