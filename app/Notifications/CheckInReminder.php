<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;

/** The meeting has started and nobody has checked in: do it before the room is given away. */
class CheckInReminder extends Notification
{
    public function __construct(public Booking $booking, public CarbonImmutable $deadline) {}

    /** @return string[] */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $locale = method_exists($notifiable, 'preferredLocale') ? $notifiable->preferredLocale() : null;

        return [
            'kind' => 'checkin_reminder',
            'title' => __('rooms.checkin.reminder_title', ['room' => $this->booking->room->label()], $locale),
            'body' => __('rooms.checkin.reminder_body', ['title' => $this->booking->title, 'time' => Zone::local($this->deadline)->format('H:i')], $locale),
            'url' => route('rooms.mine', [], false), 'booking_id' => $this->booking->id,
        ];
    }
}
