<?php

namespace App\Notifications;

use App\Models\Booking;

/**
 * What happened to a room booking of this person: confirmed, waiting for approval, approved, rejected or cancelled.
 * The bell and the phone only hear about what somebody else decided, not about the booking the person has just made themselves;
 * the email (with the calendar entry) is sent by App\Services\Rooms\Notifier when the person wants it.
 */
class BookingUpdate extends HubNotification
{
    public const KIND = 'booking_update';

    /** @param  string  $kind  confirmed | pending | approved | rejected | cancelled */
    public function __construct(public string $bookingKind, public Booking $booking, public ?string $note = null) {}

    /** The bell and the phone, as the person chose. The email is sent by the Notifier (it carries the calendar entry). */
    public function via(object $notifiable): array
    {
        // Nothing for what the person did themselves, and nothing twice: a room given away has its own notice (BookingReleased).
        if (in_array($this->bookingKind, ['confirmed', 'pending'], true) || ($this->bookingKind === 'cancelled' && $this->booking->wasReleased())) {
            return [];
        }

        return array_values(array_filter(parent::via($notifiable), fn ($c) => $c !== 'mail'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $locale = method_exists($notifiable, 'preferredLocale') ? $notifiable->preferredLocale() : null;
        $this->booking->loadMissing('room');

        return [
            'kind' => self::KIND,
            'title' => __('rooms.mail.subject.'.$this->bookingKind, ['title' => $this->booking->title], $locale),
            'body' => trim($this->booking->room->label().' · '.local_dt($this->booking->starts_at, 'd/m H:i').($this->note ? ' · '.$this->note : '')),
            'url' => route('rooms.mine', [], false), 'booking_id' => $this->booking->id,
        ];
    }
}
