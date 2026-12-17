<?php

namespace App\Mail\Rooms;

use App\Models\Booking;
use App\Services\Rooms\Ics;
use App\Support\MailBrand;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class BookingNotice extends Mailable
{
    /**
     * @param  string  $kind  confirmed | pending | approval | approved | rejected | cancelled
     */
    public function __construct(public string $kind, public Booking $booking, public ?string $note = null, ?string $locale = null)
    {
        $this->locale($locale ?: (string) setting('default_locale', config('app.locale')));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('rooms.mail.subject.'.$this->kind, ['title' => $this->booking->title]));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.rooms.notice', text: 'emails.rooms.plain', with: [
            'kind' => $this->kind, 'booking' => $this->booking, 'note' => $this->note, 'brand' => app(MailBrand::class)->data(),
            'when' => long_date($this->booking->starts_at->copy()->setTimezone(setting('timezone', 'Europe/Athens'))),
            'time' => local_dt($this->booking->starts_at, 'H:i').' – '.local_dt($this->booking->ends_at, 'H:i'),
            'link' => route('rooms.index', ['date' => $this->booking->localStart()->format('Y-m-d')]),
        ]);
    }

    /** @return Attachment[] */
    public function attachments(): array
    {
        $ics = app(Ics::class)->booking($this->booking, in_array($this->kind, ['cancelled', 'rejected'], true) ? 'CANCEL' : 'PUBLISH');

        return [Attachment::fromData(fn () => $ics, 'booking.ics')->withMime('text/calendar; charset=UTF-8')];
    }
}
