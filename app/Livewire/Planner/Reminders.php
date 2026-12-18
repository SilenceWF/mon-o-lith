<?php

namespace App\Livewire\Planner;

use App\Models\Reminder;
use App\Models\User;
use App\Services\Rooms\Zone;
use App\Support\MailStatus;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** The signed-in person's reminders. Times are typed in the company's local time and kept in UTC. */
class Reminders extends Component
{
    public const MAX_ACTIVE = 200;

    public string $title = '';

    public string $notes = '';

    public string $date = '';

    public string $time = '09:00';

    public string $repeat = '';

    public bool $email = false;

    public function mount(): void
    {
        $soon = Zone::now()->addHour()->startOfHour();
        $this->date = $soon->format('Y-m-d');
        $this->time = $soon->format('H:i');
    }

    public function add(): void
    {
        $me = $this->me();
        $this->validate([
            'title' => ['required', 'string', 'max:160'], 'notes' => ['nullable', 'string', 'max:2000'],
            'date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'],
            'repeat' => ['nullable', Rule::in(Reminder::REPEATS)], 'email' => ['boolean'],
        ], [], ['title' => __('planner.reminders.title'), 'date' => __('planner.reminders.date'), 'time' => __('planner.reminders.time')]);

        $at = Zone::utc($this->date, $this->time);
        if ($at->lte(now())) {
            $this->addError('date', __('planner.reminders.past'));

            return;
        }
        if ($at->gt(now()->addYears(5))) {
            $this->addError('date', __('planner.reminders.too_far'));

            return;
        }
        if (Reminder::of($me)->coming()->count() >= self::MAX_ACTIVE) {
            $this->addError('title', __('planner.reminders.limit', ['max' => self::MAX_ACTIVE]));

            return;
        }

        Reminder::create([
            'user_id' => $me->id, 'title' => trim($this->title), 'notes' => trim($this->notes) ?: null, 'remind_at' => $at,
            'repeat' => $this->repeat ?: null, 'send_email' => $this->email && $this->canEmail(),
        ]);
        $this->reset('title', 'notes', 'repeat', 'email');
        $this->mount();
    }

    public function remove(int $id): void
    {
        Reminder::of($this->me())->findOrFail($id)->delete();
    }

    /** Remind me again: in an hour, or tomorrow at nine. Only for a reminder that has been delivered and does not repeat. */
    public function snooze(int $id, string $when): void
    {
        $reminder = Reminder::of($this->me())->whereNull('repeat')->findOrFail($id);
        abort_unless($reminder->remind_at->lte(now()), 422);

        $at = $when === 'tomorrow' ? Zone::utc(Zone::now()->addDay()->format('Y-m-d'), '09:00') : now()->addHour();
        $reminder->update(['remind_at' => $at]);
    }

    public function render()
    {
        $me = $this->me();

        return view('livewire.planner.reminders', [
            'coming' => Reminder::of($me)->coming()->orderBy('remind_at')->limit(100)->get(),
            'sent' => Reminder::of($me)->whereNull('repeat')->where('remind_at', '<=', now())->orderByDesc('remind_at')->limit(15)->get(),
            'canEmail' => $this->canEmail(),
        ])->title(__('planner.nav.reminders'));
    }

    private function canEmail(): bool
    {
        return app(MailStatus::class)->canSend();
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me && $me->is_active && $me->can('planner.use'), 403);

        return $me;
    }
}
