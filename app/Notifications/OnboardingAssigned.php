<?php

namespace App\Notifications;

use App\Models\Onboarding;

/** "Maria Nikolaou starts on 4 January: 3 steps are for you." Once per person when a checklist is started. */
class OnboardingAssigned extends HubNotification
{
    public const KIND = 'onboarding_task';

    public function __construct(public Onboarding $onboarding, public int $count) {}

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $locale = method_exists($notifiable, 'preferredLocale') ? $notifiable->preferredLocale() : null;
        $this->onboarding->loadMissing('user');

        return [
            'kind' => self::KIND,
            'title' => __('onboarding.notify.title', ['name' => $this->onboarding->user->name, 'date' => $this->onboarding->start_date->format('d/m/Y')], $locale),
            'body' => trans_choice('onboarding.notify.body', $this->count, ['count' => $this->count], $locale),
            'url' => route('onboarding.show', $this->onboarding, false), 'onboarding_id' => $this->onboarding->id,
        ];
    }
}
