<?php

namespace App\Livewire\MyDay;

use App\Models\Todo;
use App\Services\MyDay\MyDay;
use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;

/** "My day": today (or another day) as one list, with what waits for my decision. */
class Show extends Component
{
    #[Url(as: 'day', except: '')]
    public string $day = '';

    public function mount(): void
    {
        abort_unless(auth()->user(), 401);
        $this->day = $this->day === '' ? '' : MyDay::normalise($this->day);
    }

    public function go(string $where): void
    {
        $current = $this->day ?: Zone::now()->format('Y-m-d');
        $this->day = match ($where) {
            'prev' => MyDay::shift($current, -1),
            'next' => MyDay::shift($current, 1),
            default => '',
        };
    }

    /** Tick off a to-do from here. */
    public function done(int $id): void
    {
        $todo = Todo::of(auth()->user())->open()->find($id);
        if ($todo) {
            $todo->update(['done_at' => now()]);
            $this->dispatch('toast', text: __('myday.done', ['title' => $todo->title]));
        }
    }

    public function render(MyDay $myDay)
    {
        $me = auth()->user();
        abort_unless($me && $me->is_active, 403);
        $date = MyDay::normalise($this->day ?: null);
        $data = $myDay->for($me, $date);
        $label = CarbonImmutable::createFromFormat('Y-m-d', $date, Zone::tz())->locale(app()->getLocale())->isoFormat('dddd D MMMM');

        return view('livewire.my-day.show', ['d' => $data, 'label' => $label, 'first' => Str::of($me->name)->explode(' ')->first()])->title(__('myday.title'));
    }
}
