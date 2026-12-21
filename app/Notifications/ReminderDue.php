<?php

namespace App\Notifications;

use App\Mail\Planner\ReminderMail;
use App\Models\Reminder;
use App\Support\MailStatus;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** A reminder came due: shown in the bell, and by email when the person asked for it and the Hub may send email. */
class ReminderDue extends HubNotification
{
    public const KIND = 'reminder';

    public function __construct(public Reminder $reminder) {}

    /** The person's own choices for the bell and the phone; the email is what they asked for on this reminder, when the Hub can send one. */
    public function via(object $notifiable): array
    {
        $channels = parent::via($notifiable);

        return $this->reminder->send_email && $notifiable->email && app(MailStatus::class)->canSend() ? array_values(array_unique([...$channels, 'mail'])) : $channels;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'reminder', 'title' => $this->reminder->title, 'body' => $this->reminder->notes,
            'url' => route('planner.reminders', [], false), 'reminder_id' => $this->reminder->id,
        ];
    }

    /**
     * What the phone's notification adds: two buttons that act without opening the Hub. Each carries its own signed, relative,
     * single-use link (it travels inside the encrypted push message, so only this device has it); a repeating reminder has none.
     *
     * @return array{actions?: array<int, array{action: string, title: string, url: string}>}
     */
    public function toPush(object $notifiable): array
    {
        if ($this->reminder->repeat) {
            return [];
        }
        $locale = method_exists($notifiable, 'preferredLocale') ? $notifiable->preferredLocale() : null;
        $link = fn (string $do) => URL::temporarySignedRoute('push.act', now()->addHours(36), ['u' => $notifiable->id, 'r' => $this->reminder->id, 'do' => $do, 'n' => Str::random(16)], absolute: false);

        return ['actions' => [
            ['action' => 'snooze', 'title' => __('planner.push.snooze', [], $locale), 'url' => $link('snooze')],
            ['action' => 'done', 'title' => __('planner.push.done', [], $locale), 'url' => $link('done')],
        ]];
    }

    public function toMail(object $notifiable): Mailable
    {
        return (new ReminderMail($this->reminder, $notifiable->preferredLocale()))->to($notifiable->email);
    }
}
