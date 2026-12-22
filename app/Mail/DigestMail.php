<?php

namespace App\Mail;

use App\Models\User;
use App\Support\MailBrand;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The daily summary. See App\Services\Notifications\Digest. */
class DigestMail extends Mailable
{
    /** @param  array{notices: array<int, array<string, mixed>>, waiting: array<int, array<string, mixed>>, more: int}  $contents */
    public function __construct(public User $recipient, public array $contents)
    {
        $this->locale($recipient->preferredLocale());
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('notifications.digest.subject', ['count' => count($this->contents['notices']) + count($this->contents['waiting'])]));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.digest.summary', text: 'emails.digest.plain', with: [
            'contents' => $this->contents, 'brand' => app(MailBrand::class)->data(), 'name' => $this->recipient->name,
            'open' => route('home'), 'settings' => route('notifications.settings'),
        ]);
    }
}
