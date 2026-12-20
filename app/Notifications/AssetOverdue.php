<?php

namespace App\Notifications;

use App\Models\AssetLoan;
use Illuminate\Notifications\Notification;

/** An item that should have come back has not: shown in the holder's bell. */
class AssetOverdue extends Notification
{
    public function __construct(public AssetLoan $loan) {}

    /** @return string[] */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $this->loan->loadMissing('asset');

        return [
            'kind' => 'asset_overdue', 'title' => __('assets.overdue.title', ['name' => $this->loan->asset->name]),
            'body' => __('assets.overdue.body', ['when' => local_dt($this->loan->expected_return_at, 'd/m H:i')]),
            'url' => route('assets.mine', [], false), 'loan_id' => $this->loan->id,
        ];
    }
}
