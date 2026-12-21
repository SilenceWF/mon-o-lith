<?php

namespace App\Livewire\Visitors\Concerns;

use App\Models\User;
use App\Models\Visitor;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Invitations;
use App\Services\Visitors\Visitors;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** The "expect a visitor" sheet, shared by a host's page and the front desk's page. */
trait EditsVisitors
{
    public bool $sheet = false;

    /** null while announcing a new visitor. */
    #[Locked]
    public ?int $editId = null;

    public string $name = '';

    public string $company = '';

    public string $phone = '';

    public string $email = '';

    public string $inviteLocale = '';

    /** Send the invitation by email when saving. */
    public bool $sendInvite = false;

    public string $purpose = '';

    public string $plate = '';

    public string $notes = '';

    public string $date = '';

    public string $time = '';

    /** The last day of a pass for several days (empty: one day). */
    public string $until = '';

    public bool $weekdaysOnly = false;

    /** A pass that has already begun keeps its first day. */
    public bool $dateLocked = false;

    public ?int $hostId = null;

    /** Front desk only: a walk-in is written down and checked in at once. */
    public bool $arrivedNow = false;

    public function openSheet(?int $visitorId = null): void
    {
        $service = app(Visitors::class);
        abort_unless($service->canUse(auth()->user()), 403);
        $this->resetErrorBag();
        $this->reset('name', 'company', 'phone', 'email', 'inviteLocale', 'sendInvite', 'purpose', 'plate', 'notes', 'time', 'until', 'weekdaysOnly', 'dateLocked', 'arrivedNow', 'editId');
        $this->inviteLocale = (string) (auth()->user()->locale ?: setting('default_locale', config('app.locale')));
        $this->date = Zone::now()->format('Y-m-d');
        $this->hostId = auth()->id();

        if ($visitorId) {
            $visitor = Visitor::findOrFail($visitorId);
            abort_unless($service->canChange(auth()->user(), $visitor), 403);
            $this->editId = $visitor->id;
            $this->name = $visitor->name;
            $this->company = (string) $visitor->company;
            $this->phone = (string) $visitor->phone;
            $this->email = (string) $visitor->email;
            $this->inviteLocale = (string) ($visitor->locale ?: $this->inviteLocale);
            $visitor->ensureTicket();
            $this->purpose = (string) $visitor->purpose;
            $this->plate = (string) $visitor->plate;
            $this->notes = (string) $visitor->notes;
            $this->date = $visitor->expected_on->format('Y-m-d');
            $this->time = (string) $visitor->expected_time;
            $this->hostId = $visitor->host_id;
            if ($visitor->isPass()) {
                $days = $visitor->days()->live()->orderBy('expected_on')->get();
                $this->until = $visitor->pass_until?->format('Y-m-d') ?? '';
                $this->weekdaysOnly = (bool) $visitor->weekdays_only;
                $this->date = $days->first()->expected_on->format('Y-m-d');
                $this->dateLocked = $days->contains(fn (Visitor $v) => $v->arrived_at !== null || $v->expected_on->format('Y-m-d') < Zone::now()->format('Y-m-d'));
            }
        }
        $this->sheet = true;
    }

    public function closeSheet(): void
    {
        $this->sheet = false;
        $this->resetErrorBag();
    }

    public function saveVisitor(): void
    {
        $service = app(Visitors::class);
        $me = auth()->user();
        abort_unless($service->canUse($me), 403);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:160'], 'company' => ['nullable', 'string', 'max:160'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email:rfc', 'max:190'], 'inviteLocale' => ['nullable', 'string', 'max:8'],
            'purpose' => ['nullable', 'string', 'max:200'], 'plate' => ['nullable', 'string', 'max:20'], 'notes' => ['nullable', 'string', 'max:1000'],
            'date' => ['required', 'date_format:Y-m-d'], 'time' => ['nullable', 'date_format:H:i'], 'hostId' => ['nullable', 'integer'], 'until' => ['nullable', 'date_format:Y-m-d'],
        ], [], [
            'name' => __('visitors.fields.name'), 'email' => __('visitors.fields.email'), 'company' => __('visitors.fields.company'), 'date' => __('visitors.fields.date'), 'time' => __('visitors.fields.time'), 'until' => __('visitors.fields.until'),
        ]);
        $input = ['name' => $data['name'], 'company' => $data['company'] ?? null, 'phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null, 'locale' => $data['inviteLocale'] ?? null, 'purpose' => $data['purpose'] ?? null,
            'plate' => $data['plate'] ?? null, 'notes' => $data['notes'] ?? null, 'expected_on' => $data['date'], 'expected_time' => $data['time'] ?? null, 'host_id' => $data['hostId'] ?? null,
            'until' => $data['until'] ?? null, 'weekdays_only' => $this->weekdaysOnly];

        if ($this->editId) {
            $visitor = $service->update($me, Visitor::findOrFail($this->editId), $input);
        } else {
            $visitor = $service->register($me, $input, $this->arrivedNow && $service->isFrontDesk($me));
        }

        if ($this->sendInvite && filled($visitor->email)) {
            try {
                app(Invitations::class)->send($me, $visitor->fresh());
            } catch (ValidationException $e) {
                // The visit is saved; stay here so the address or the mail set-up can be put right, and say what went wrong.
                $this->editId = $visitor->id;
                $this->addError('email', $e->errors()['email'][0] ?? __('visitors.invite.errors.failed'));

                return;
            }
            $this->dispatch('toast', text: __('visitors.invite.sent', ['email' => $visitor->email]));
        } else {
            $this->dispatch('toast', text: __('visitors.saved', ['name' => $input['name']]));
        }
        $this->closeSheet();
    }

    /** What the sheet needs to know about invitations. @return array{mail: bool, locales: array<int, string>, url: ?string, invited: ?string, limit: int} */
    protected function inviteInfo(): array
    {
        $invitations = app(Invitations::class);
        $visitor = $this->editId ? Visitor::find($this->editId) : null;

        return [
            'mail' => $invitations->canSendMail(), 'locales' => ui_locales(), 'limit' => $invitations->dailyLimit(),
            'url' => $visitor ? $invitations->url($visitor) : null,
            'code' => $visitor?->codeLabel(),
            'invited' => $visitor?->invited_at ? local_dt($visitor->invited_at, 'd/m/Y H:i') : null,
        ];
    }

    /** @return Collection<int, User> the people a visitor can be for (the front desk picks) */
    protected function hostChoices()
    {
        return app(Visitors::class)->isFrontDesk(auth()->user()) ? User::where('is_active', true)->orderBy('name')->limit(1000)->get(['id', 'name']) : collect();
    }
}
