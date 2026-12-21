<?php

namespace App\Mail\Visitors;

use App\Models\Visitor;
use App\Services\Assets\Qr;
use App\Support\MailBrand;
use Carbon\Carbon;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "You are expected on …": the date, where to go, and a QR code to show at the front desk. Replies go to the host. */
class VisitorInvitation extends Mailable
{
    public function __construct(public Visitor $visitor, public string $link)
    {
        $allowed = ui_locales();
        $locale = $visitor->locale ?: $visitor->host?->locale;
        $this->locale(in_array($locale, $allowed, true) ? $locale : (string) setting('default_locale', config('app.locale')));
    }

    public function envelope(): Envelope
    {
        $host = $this->visitor->host;

        return new Envelope(
            replyTo: $host?->email ? [new Address($host->email, $host->name)] : [],
            subject: __('visitors.mail.subject', ['company' => (string) setting('company.name', config('app.product'))]),
        );
    }

    public function content(): Content
    {
        $qr = app(Qr::class);

        return new Content(html: 'emails.visitors.invitation', text: 'emails.visitors.plain', with: [
            'visitor' => $this->visitor, 'host' => $this->visitor->host, 'link' => $this->link, 'brand' => app(MailBrand::class)->data(),
            'png' => $qr->png($this->link), 'when' => $this->visitText(),
            'address' => loc(setting('company.address')), 'info' => loc(setting('company.visitor_info')),
        ]);
    }

    private function visitText(): string
    {
        $locale = $this->locale ?: app()->getLocale();
        if ($this->visitor->isPass()) {
            $first = $this->visitor->days()->min('expected_on');
            $fmt = fn ($d) => Carbon::parse($d)->locale($locale)->isoFormat('dddd D MMMM YYYY');
            $range = __('visitors.mail.when_range', ['from' => $fmt($first), 'until' => $fmt($this->visitor->pass_until)]);

            return $this->visitor->expected_time ? __('visitors.mail.when_range_time', ['range' => $range, 'time' => $this->visitor->expected_time]) : $range;
        }
        $date = $this->visitor->expected_on->copy()->locale($locale)->isoFormat('dddd D MMMM YYYY');

        return $this->visitor->expected_time ? __('visitors.mail.when_time', ['date' => $date, 'time' => $this->visitor->expected_time]) : $date;
    }
}
