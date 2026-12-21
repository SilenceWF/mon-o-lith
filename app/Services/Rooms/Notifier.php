<?php

namespace App\Services\Rooms;

use App\Mail\Rooms\BookingNotice;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\BookingUpdate;
use App\Services\Notifications\Kinds;
use App\Services\Notifications\Preferences;
use App\Support\MailStatus;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Tells people about bookings: the owner by bell, phone or email as they chose, the deciders by email. Never stops a booking. */
class Notifier
{
    public function __construct(private MailStatus $status) {}

    /**
     * @param  string  $kind  confirmed | pending | approved | rejected | cancelled
     */
    public function booking(string $kind, Booking $booking, ?string $note = null, ?User $actor = null): void
    {
        try {
            // The person the booking is for hears about it the way they chose (bell, phone, email: see Preferences),
            // except for a cancellation they made themselves.
            $owner = $booking->owner;
            if ($owner && ! ($kind === 'cancelled' && $actor && $actor->id === $owner->id)) {
                $owner->notify(new BookingUpdate($kind, $booking, $note));
                if ($this->status->canSend() && filled($owner->email) && app(Preferences::class)->wants($owner, BookingUpdate::KIND, Kinds::MAIL)) {
                    Mail::to($owner->email)->send(new BookingNotice($kind, $booking, $note, $owner->preferredLocale()));
                }
            }
            if (! $this->status->canSend()) {
                return;
            }
            // The people who decide (and the room's contact) hear about requests and cancellations, by email.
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
