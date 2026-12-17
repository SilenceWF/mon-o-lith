<?php

namespace App\Services\Rooms;

use App\Mail\Rooms\BookingNotice;
use App\Models\Booking;
use App\Models\User;
use App\Support\MailStatus;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Emails about bookings. Only when the server can really send (Admin → Settings → email); never stops a booking. */
class Notifier
{
    public function __construct(private MailStatus $status) {}

    /**
     * @param  string  $kind  confirmed | pending | approved | rejected | cancelled
     */
    public function booking(string $kind, Booking $booking, ?string $note = null, ?User $actor = null): void
    {
        if (! $this->status->canSend()) {
            return;
        }

        try {
            $owner = $booking->owner;
            if ($owner?->email && ! ($kind === 'cancelled' && $actor && $actor->id === $owner->id)) {
                Mail::to($owner->email)->send(new BookingNotice($kind, $booking, $note, $owner->preferredLocale()));
            }
            // The people who decide (and the room's contact) hear about requests and cancellations.
            $copy = match ($kind) {
                'pending' => $this->deciders($booking),
                'cancelled' => array_filter([$booking->room->admin_email]),
                default => [],
            };
            foreach (array_diff($copy, [$owner?->email]) as $address) {
                Mail::to($address)->send(new BookingNotice($kind === 'pending' ? 'approval' : $kind, $booking, $note, (string) setting('default_locale', config('app.locale'))));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return string[] */
    private function deciders(Booking $booking): array
    {
        $room = $booking->room;
        if ($room->admin_email) {
            return [$room->admin_email];
        }

        return $room->department?->notifyAddresses() ?? [];
    }
}
