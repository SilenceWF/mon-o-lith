<?php

namespace App\Notifications;

use App\Models\AppAlert;

/** A connected app says that something waits for the person: in the bell (and on the phone if they like), once per notice. */
class AppAlertRaised extends HubNotification
{
    public const KIND = 'app_alert';

    public function __construct(public AppAlert $alert) {}

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $locale = method_exists($notifiable, 'preferredLocale') ? $notifiable->preferredLocale() : null;
        $this->alert->loadMissing('app');
        $title = $this->alert->title;

        return [
            'kind' => self::KIND,
            'title' => (string) ($title[$locale] ?? loc($title)),
            'body' => $this->alert->due_on
                ? __('integrations.notify.body_due', ['app' => $this->alert->app->name, 'date' => $this->alert->due_on->format('d/m/Y')], $locale)
                : __('integrations.notify.body', ['app' => $this->alert->app->name], $locale),
            'url' => $this->alert->url ?: route('home', [], false), 'app_alert_id' => $this->alert->id,
        ];
    }
}
