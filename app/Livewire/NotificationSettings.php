<?php

namespace App\Livewire;

use App\Services\Notifications\Digest;
use App\Services\Notifications\Kinds;
use App\Services\Notifications\Preferences;
use App\Services\Push\Push;
use App\Services\Rooms\Zone;
use App\Support\MailStatus;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * A person's own choices about what the Hub tells them and how: the bell, their phone, email, for each kind of notice, plus
 * quiet hours and a pause for the phone. See App\Services\Notifications.
 */
class NotificationSettings extends Component
{
    public bool $quietOn = false;

    public string $quietFrom = '22:00';

    public string $quietTo = '07:00';

    public bool $digestOn = false;

    public int $digestHour = Digest::DEFAULT_HOUR;

    public bool $digestWeekdays = true;

    public function mount(): void
    {
        $this->loadQuiet();
        $this->loadDigest();
    }

    public function updatedDigestOn(): void
    {
        $this->saveDigest();
    }

    public function updatedDigestHour(): void
    {
        $this->saveDigest();
    }

    public function updatedDigestWeekdays(): void
    {
        $this->saveDigest();
    }

    private function saveDigest(): void
    {
        $this->validate(['digestHour' => ['required', 'integer', Rule::in(Digest::HOURS)]]);
        app(Digest::class)->save(auth()->user(), $this->digestOn, $this->digestHour, $this->digestWeekdays);
        $this->dispatch('toast', text: __('ui.saved'));
    }

    private function loadDigest(): void
    {
        ['on' => $this->digestOn, 'hour' => $this->digestHour, 'weekdays' => $this->digestWeekdays] = app(Digest::class)->settings(auth()->user());
    }

    public function toggle(string $kind, string $channel): void
    {
        $me = auth()->user();
        $listed = collect(Kinds::for($me))->flatten()->all();
        if (! in_array($kind, $listed, true) || ! in_array($channel, Kinds::CHANNELS, true)) {
            return;
        }
        $prefs = app(Preferences::class);
        $prefs->set($me, $kind, $channel, ! $prefs->wants($me, $kind, $channel));
        $this->dispatch('toast', text: __('ui.saved'));
    }

    public function updatedQuietOn(): void
    {
        $this->saveQuiet();
    }

    public function updatedQuietFrom(): void
    {
        $this->saveQuiet();
    }

    public function updatedQuietTo(): void
    {
        $this->saveQuiet();
    }

    private function saveQuiet(): void
    {
        $this->validate(['quietFrom' => ['required', 'date_format:H:i'], 'quietTo' => ['required', 'date_format:H:i', 'different:quietFrom']]);
        app(Preferences::class)->setQuiet(auth()->user(), $this->quietOn ? $this->quietFrom : null, $this->quietOn ? $this->quietTo : null);
        $this->dispatch('toast', text: __('ui.saved'));
    }

    /** "1h", "4h", "morning", or null to stop pausing. */
    public function pause(?string $for = null): void
    {
        app(Preferences::class)->pause(auth()->user(), in_array($for, ['1h', '4h', 'morning'], true) ? $for : null);
        $this->dispatch('toast', text: __('ui.saved'));
    }

    public function resetAll(): void
    {
        app(Preferences::class)->reset(auth()->user());
        $this->loadQuiet();
        $this->loadDigest();
        $this->dispatch('toast', text: __('notifications.reset_done'));
    }

    private function loadQuiet(): void
    {
        $quiet = app(Preferences::class)->quiet(auth()->user());
        $this->quietOn = $quiet !== null;
        $this->quietFrom = $quiet['from'] ?? '22:00';
        $this->quietTo = $quiet['to'] ?? '07:00';
    }

    public function render(Preferences $prefs, Push $push)
    {
        $me = auth()->user();
        $groups = [];
        foreach (Kinds::for($me) as $group => $kinds) {
            foreach ($kinds as $kind) {
                $def = Kinds::get($kind);
                $groups[$group][$kind] = [
                    'essential' => $def['essential'],
                    'channels' => collect(Kinds::CHANNELS)->mapWithKeys(fn ($c) => [$c => Kinds::offers($kind, $c) ? $prefs->wants($me, $kind, $c) : null])->all(),
                ];
            }
        }
        $paused = $prefs->pausedUntil($me);

        return view('livewire.notification-settings', [
            'groups' => $groups, 'paused' => $paused ? Zone::local($paused)->format('d/m H:i') : null,
            'quiet' => $prefs->quiet($me), 'pushPossible' => $push->available(), 'devices' => $push->has($me),
            'mailPossible' => app(MailStatus::class)->canSend(),
        ])->title(__('notifications.title'));
    }
}
