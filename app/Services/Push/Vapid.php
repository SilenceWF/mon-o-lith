<?php

namespace App\Services\Push;

use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;
use Minishlink\WebPush\VAPID as Keys;

/**
 * The Hub's identity towards the browsers' push services (VAPID keys). Made the first time they are needed and kept in the
 * settings, the private half encrypted. Move the Hub to another server with its database and nothing has to be redone.
 * (Set PUSH_VAPID_PUBLIC and PUSH_VAPID_PRIVATE to use keys of your own.)
 */
class Vapid
{
    public function __construct(private Settings $settings) {}

    /** @return array{publicKey: string, privateKey: string} */
    public function keys(): array
    {
        if (config('portal.push.vapid_public') && config('portal.push.vapid_private')) {
            return ['publicKey' => (string) config('portal.push.vapid_public'), 'privateKey' => (string) config('portal.push.vapid_private')];
        }

        $stored = (array) $this->settings->get('push.vapid', []);
        if (! empty($stored['public']) && ! empty($stored['private'])) {
            try {
                return ['publicKey' => $stored['public'], 'privateKey' => Crypt::decryptString($stored['private'])];
            } catch (\Throwable) {
                // the app key changed: the stored private key cannot be read any more, make new ones
            }
        }

        $made = Keys::createVapidKeys();
        $this->settings->set('push.vapid', ['public' => $made['publicKey'], 'private' => Crypt::encryptString($made['privateKey'])]);

        return $made;
    }

    public function publicKey(): string
    {
        return $this->keys()['publicKey'];
    }

    /** Who a push service may contact about this sender. */
    public function subject(): string
    {
        $email = (string) setting('company.contact_email', '');

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$email : (string) config('app.url');
    }
}
