<?php

namespace App\Mail;

use App\Models\User;
use App\Support\MailBrand;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Admin → Settings → Email → "Test email": the message people would receive, so what an admin sees is what is sent. */
class TestMail extends Mailable
{
    public function __construct(public User $user, public string $sender)
    {
        $this->locale($user->preferredLocale());
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('admin.mail.test_subject'));
    }

    public function content(): Content
    {
        $brand = app(MailBrand::class)->data();
        $mail = [
            'title' => __('admin.mail.test_title'),
            'intro' => __('admin.mail.test_intro', ['product' => $brand['product'], 'company' => $brand['company']]),
            'facts' => [
                [__('admin.mail.sender'), $this->sender],
                [__('admin.mail.test_address'), url('/')],
                [__('admin.mail.test_time'), local_dt(now())],
            ],
            'url' => url('/'),
            'button' => __('admin.mail.test_open', ['product' => $brand['product']]),
            'reason' => __('ui.mail.automatic'),
        ];

        return new Content(
            view: 'livewire.admin.system.mail-test',
            text: 'livewire.admin.system.mail-test-text',
            with: ['brand' => $brand, 'mail' => $mail],
        );
    }
}
