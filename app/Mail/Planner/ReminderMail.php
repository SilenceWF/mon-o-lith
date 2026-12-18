<?php

namespace App\Mail\Planner;

use App\Models\Reminder;
use App\Support\MailBrand;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ReminderMail extends Mailable
{
    public function __construct(public Reminder $reminder, ?string $locale = null)
    {
        $this->locale($locale ?: (string) setting('default_locale', config('app.locale')));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('planner.mail.subject', ['title' => $this->reminder->title]));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.planner.reminder', text: 'emails.planner.plain', with: [
            'reminder' => $this->reminder, 'brand' => app(MailBrand::class)->data(), 'link' => route('planner.reminders'),
        ]);
    }
}
