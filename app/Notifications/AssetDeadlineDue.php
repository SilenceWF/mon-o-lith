<?php

namespace App\Notifications;

use App\Models\AssetDeadline;
use App\Services\Rooms\Zone;
use Illuminate\Notifications\Notification;

/** "The Fiat Panda's KTEO is due in 7 days": in the bell (and pushed to phones) of the people who look after the item. */
class AssetDeadlineDue extends Notification
{
    public function __construct(public AssetDeadline $deadline) {}

    /** @return string[] */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $locale = method_exists($notifiable, 'preferredLocale') ? $notifiable->preferredLocale() : null;
        $this->deadline->loadMissing('asset');
        $left = $this->deadline->daysLeft(Zone::now()->format('Y-m-d'));
        $when = match (true) {
            $left < 0 => __('assets.deadlines.notify.overdue', ['days' => abs($left)], $locale),
            $left === 0 => __('assets.deadlines.notify.today', [], $locale),
            $left === 1 => __('assets.deadlines.notify.tomorrow', [], $locale),
            default => __('assets.deadlines.notify.in_days', ['days' => $left], $locale),
        };

        return [
            'kind' => 'asset_deadline',
            'title' => __('assets.deadlines.notify.title', ['asset' => $this->deadline->asset->name, 'what' => $this->deadline->label(), 'when' => $when], $locale),
            'body' => __('assets.deadlines.notify.body', ['date' => $this->deadline->due_on->format('d/m/Y')], $locale),
            'url' => route('assets.deadlines', [], false), 'deadline_id' => $this->deadline->id,
        ];
    }
}
