<?php

namespace App\Livewire\Visitors\Concerns;

use App\Models\User;
use App\Models\Visitor;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Visitors;
use Illuminate\Support\Collection;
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

    public string $purpose = '';

    public string $plate = '';

    public string $notes = '';

    public string $date = '';

    public string $time = '';

    public ?int $hostId = null;

    /** Front desk only: a walk-in is written down and checked in at once. */
    public bool $arrivedNow = false;

    public function openSheet(?int $visitorId = null): void
    {
        $service = app(Visitors::class);
        abort_unless($service->canUse(auth()->user()), 403);
        $this->resetErrorBag();
        $this->reset('name', 'company', 'phone', 'purpose', 'plate', 'notes', 'time', 'arrivedNow', 'editId');
        $this->date = Zone::now()->format('Y-m-d');
        $this->hostId = auth()->id();

        if ($visitorId) {
            $visitor = Visitor::findOrFail($visitorId);
            abort_unless($service->canChange(auth()->user(), $visitor), 403);
            $this->editId = $visitor->id;
            $this->name = $visitor->name;
            $this->company = (string) $visitor->company;
            $this->phone = (string) $visitor->phone;
            $this->purpose = (string) $visitor->purpose;
            $this->plate = (string) $visitor->plate;
            $this->notes = (string) $visitor->notes;
            $this->date = $visitor->expected_on->format('Y-m-d');
            $this->time = (string) $visitor->expected_time;
            $this->hostId = $visitor->host_id;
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
            'name' => ['required', 'string', 'max:160'], 'company' => ['nullable', 'string', 'max:160'], 'phone' => ['nullable', 'string', 'max:40'],
            'purpose' => ['nullable', 'string', 'max:200'], 'plate' => ['nullable', 'string', 'max:20'], 'notes' => ['nullable', 'string', 'max:1000'],
            'date' => ['required', 'date_format:Y-m-d'], 'time' => ['nullable', 'date_format:H:i'], 'hostId' => ['nullable', 'integer'],
        ], [], [
            'name' => __('visitors.fields.name'), 'company' => __('visitors.fields.company'), 'date' => __('visitors.fields.date'), 'time' => __('visitors.fields.time'),
        ]);
        $input = ['name' => $data['name'], 'company' => $data['company'] ?? null, 'phone' => $data['phone'] ?? null, 'purpose' => $data['purpose'] ?? null,
            'plate' => $data['plate'] ?? null, 'notes' => $data['notes'] ?? null, 'expected_on' => $data['date'], 'expected_time' => $data['time'] ?? null, 'host_id' => $data['hostId'] ?? null];

        if ($this->editId) {
            $service->update($me, Visitor::findOrFail($this->editId), $input);
        } else {
            $service->register($me, $input, $this->arrivedNow && $service->isFrontDesk($me));
        }
        $this->dispatch('toast', text: __('visitors.saved', ['name' => $input['name']]));
        $this->closeSheet();
    }

    /** @return Collection<int, User> the people a visitor can be for (the front desk picks) */
    protected function hostChoices()
    {
        return app(Visitors::class)->isFrontDesk(auth()->user()) ? User::where('is_active', true)->orderBy('name')->limit(1000)->get(['id', 'name']) : collect();
    }
}
