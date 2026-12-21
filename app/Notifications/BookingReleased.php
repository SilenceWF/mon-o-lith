<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Notification;

/** Nobody checked in, so the booking was cancelled and the room is free again. */
class BookingReleased extends Notification
{
    public function __construct(public Booking $booking) {}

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
            'kind' => 'booking_released',
            'title' => __('rooms.checkin.released_title', ['title' => $this->booking->title], $locale),
            'body' => __('rooms.checkin.released_body', ['room' => $this->booking->room->label(), 'minutes' => $this->booking->room->checkin_minutes], $locale),
            'url' => route('rooms.mine', ['tab' => 'past'], false), 'booking_id' => $this->booking->id,
        ];
    }
}
