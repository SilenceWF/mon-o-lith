<?php

namespace App\Livewire\Rooms;

use App\Models\Room;
use App\Models\RoomArea;
use App\Services\Rooms\Availability;
use App\Services\Rooms\Bookings;
use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/** "Find a room": which rooms are free for this date and time, with enough seats and the equipment needed. */
class Find extends Component
{
    // In the address so a link (or the ⌘K box: "room tomorrow 14:00") can open the search already filled in.
    #[Url(except: '')]
    public string $date = '';

    #[Url(except: '09:00')]
    public string $start = '09:00';

    #[Url(except: '10:00')]
    public string $end = '10:00';

    #[Url(except: null)]
    public ?int $capacity = null;

    /** @var string[] */
    public array $equipment = [];

    public ?int $area = null;

    public function mount(): void
    {
        if ($this->date !== '') {
            return; // opened from a link (or the ⌘K box) that already says when
        }
        $now = Zone::now();
        $next = (int) (ceil(($now->hour * 60 + $now->minute + 1) / 30) * 30);
        if ($next >= 18 * 60) {
            $this->date = $now->addDay()->format('Y-m-d');
            $this->start = '09:00';
            $this->end = '10:00';
        } else {
            $this->date = $now->format('Y-m-d');
            $this->start = Zone::hhmm(max($next, 7 * 60));
            $this->end = Zone::hhmm(max($next, 7 * 60) + 60);
        }
    }

    public function updatedStart(): void
    {
        if ($this->end <= $this->start) {
            $this->end = Zone::hhmm(min(1439, Zone::minutes($this->start) + 60));
        }
    }

    #[On('booking-saved')]
    public function refresh(): void {}

    public function render(Availability $availability, Bookings $bookings)
    {
        $me = auth()->user();
        abort_unless($me, 401);

        $clock = '/^([01]\d|2[0-3]):[0-5]\d$/';
        $valid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) && strtotime($this->date) !== false
            && preg_match($clock, $this->start) && preg_match($clock, $this->end) && $this->end > $this->start;
        $results = collect();
        if ($valid) {
            $from = Zone::utc($this->date, $this->start);
            $to = Zone::utc($this->date, $this->end);
            $results = $availability->free($from, $to, $this->capacity ?: null, array_values(array_filter($this->equipment)), $this->area ?: null, $me)
                ->filter(fn (Room $r) => $bookings->canBook($me, $r))->values();
        }

        $times = [];
        for ($m = 6 * 60; $m <= 22 * 60; $m += 30) {
            $times[] = Zone::hhmm($m);
        }

        return view('livewire.rooms.find', [
            'results' => $results, 'valid' => $valid, 'times' => $times, 'areas' => RoomArea::orderBy('sort_order')->get(),
            'equipmentOptions' => Room::active()->pluck('equipment')->flatten()->filter()->unique()->sort()->values(),
        ])->title(__('rooms.nav.find'));
    }

    /** The "start" and "end" in the format the booking sheet expects. */
    public function slot(string $time): string
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', $this->date.' '.$time, Zone::tz())->format('Y-m-d\TH:i');
    }
}
