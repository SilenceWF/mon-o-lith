<?php

namespace App\Notifications;

use App\Mail\Planner\ReminderMail;
use App\Models\Reminder;
use App\Support\MailStatus;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;

/** A reminder came due: shown in the bell, and by email when the person asked for it and the Hub may send email. */
class ReminderDue extends Notification
{
    public function __construct(public Reminder $reminder) {}

    /** @return string[] */
    public function via(object $notifiable): array
    {
        return ['database'] + ($this->reminder->send_email && $notifiable->email && app(MailStatus::class)->canSend() ? [1 => 'mail'] : []);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'reminder', 'title' => $this->reminder->title, 'body' => $this->reminder->notes,
            'url' => route('planner.reminders', [], false), 'reminder_id' => $this->reminder->id,
        ];
    }

    public function toMail(object $notifiable): Mailable
    {
        return (new ReminderMail($this->reminder, $notifiable->preferredLocale()))->to($notifiable->email);
    }
}
