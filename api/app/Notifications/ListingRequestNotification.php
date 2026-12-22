<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\ListingRequestType;
use App\Models\ListingRequest;
use App\Notifications\Concerns\RespectsPreferences;
use App\Support\Ics;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * REQ — one step of a deck / pitch / interest request, told to the investor, the company or the council. The company's
 * message never names the investor. SMS only for: accepted, meeting confirmed or moved, meeting reminders.
 */
class ListingRequestNotification extends Notification implements ShouldQueue
{
    use Queueable, RespectsPreferences {
        via as private preferredChannels;
    }

    private const SMS = ['accepted', 'scheduled', 'rescheduled', 'reminder_24h', 'reminder_1h'];

    private const WITH_ICS = ['scheduled', 'rescheduled'];

    public function __construct(private readonly ListingRequest $request, private readonly string $event, private readonly string $audience)
    {
        $this->onQueue('notifications');
    }

    public function category(): string
    {
        return in_array($this->event, ['scheduled', 'rescheduled', 'slot_proposed', 'reminder_24h', 'reminder_1h', 'feedback_due'], true) ? 'meeting' : 'interest';
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $channels = $this->preferredChannels($notifiable);

        return array_values(in_array($this->event, self::SMS, true) ? array_diff($channels, ['whatsapp']) : array_diff($channels, ['sms', 'whatsapp']));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $key = "notifications.listing_request.{$this->event}";
        $mail = (new MailMessage)
            ->subject(__($key.'.subject', $this->params()))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name ?? '']))
            ->line(__($key.'.line', $this->params()))
            ->action(__('notifications.listing_request.action'), $this->frontendUrl($this->path()));

        $meeting = in_array($this->event, self::WITH_ICS, true) ? $this->request->meeting()->with(['participants.user', 'organizer', 'opportunity'])->first() : null;
        if ($meeting !== null) {
            $attendees = $meeting->participants->map(fn ($p): ?array => $p->user ? ['name' => $p->user->name, 'email' => $p->user->email] : null)->filter()->values()->all();
            $mail->attachData(Ics::forMeeting($meeting, $attendees), 'meeting-'.$meeting->id.'.ics', ['mime' => 'text/calendar; charset=utf-8; method=REQUEST']);
        }

        return $mail;
    }

    public function toSms(object $notifiable): string
    {
        return __("notifications.listing_request.sms.{$this->event}", $this->params());
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'listing_request.'.$this->event,
            'title' => __("notifications.listing_request.{$this->event}.title", $this->params()),
            'body' => __("notifications.listing_request.{$this->event}.line", $this->params()),
            'request_uuid' => $this->request->uuid,
            'link' => $this->path(),
        ];
    }

    /** @return array<string, string> */
    private function params(): array
    {
        $date = fn ($d): string => $d?->timezone('Asia/Riyadh')->format('Y-m-d') ?? '';
        $when = $this->event === 'slot_proposed' ? $this->request->proposed_start : $this->request->starts_at;

        return [
            'type' => $this->request->type->label(),
            'name' => $this->request->listing->displayName(),
            'due' => $date($this->request->expires_at),
            'when' => $when?->timezone('Asia/Riyadh')->format('Y-m-d H:i') ?? '',
        ] + ListingRequestType::pitchParams();
    }

    private function path(): string
    {
        $id = $this->request->uuid;

        return match ($this->audience) {
            'council' => '/app/admin/listing-requests?request='.$id,
            'company' => '/app/'.$this->request->listing->type->workspace().'/requests?request='.$id,
            default => '/app/investor/requests?request='.$id,
        };
    }
}
