<?php

namespace App\Notifications;

use App\Models\Visitor;

/** Someone the person was expecting has been checked in at the front desk: shown in the bell (and pushed to their devices). */
class VisitorArrived extends HubNotification
{
    public const KIND = 'visitor_arrived';

    public function __construct(public Visitor $visitor) {}

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $locale = method_exists($notifiable, 'preferredLocale') ? $notifiable->preferredLocale() : null;

        return [
            'kind' => 'visitor_arrived',
            'title' => __('visitors.arrived.title', ['name' => $this->visitor->name], $locale),
            'body' => $this->visitor->company
                ? __('visitors.arrived.body_company', ['company' => $this->visitor->company], $locale)
                : __('visitors.arrived.body', [], $locale),
            'url' => route('visitors.index', [], false), 'visitor_id' => $this->visitor->id,
        ];
    }
}
