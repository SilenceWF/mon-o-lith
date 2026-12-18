<?php

namespace App\Livewire\Rooms;

use App\Models\Booking;
use App\Models\BookingType;
use App\Models\Room;
use App\Models\RoomArea;
use App\Services\Rooms\Availability;
use App\Services\Rooms\BookingException;
use App\Services\Rooms\Bookings;
use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The rooms page. Signed-in people with rooms.view get the calendar (day, week, month) with titles; visitors
 * and people without that permission get a board that only says whether each room is free or busy today.
 */
class Calendar extends Component
{
    public const VIEWS = ['day', 'week', 'month'];

    #[Url(as: 'date', history: true)]
    public string $date = '';

    #[Url(history: true)]
    public string $view = 'day';

    #[Url(history: true)]
    public ?int $area = null;

    #[Url(history: true)]
    public ?int $room = null;

    public string $miniMonth = '';

    public function mount(): void
    {
        $this->normalise();
        $this->miniMonth = substr($this->date, 0, 7);
    }

    public function hydrate(): void
    {
        $this->normalise();
    }

    /** Keep every query-string value sane, whatever was typed into the address bar. */
    private function normalise(): void
    {
        $valid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) && checkdate((int) substr($this->date, 5, 2), (int) substr($this->date, 8, 2), (int) substr($this->date, 0, 4));
        $this->date = $valid ? $this->date : Zone::now()->format('Y-m-d');
        $this->view = in_array($this->view, self::VIEWS, true) ? $this->view : 'day';
    }

    // ── Navigation ─────────────────────────────────────────────────────────────────────

    public function goto(string $date): void
    {
        $this->date = $date;
        $this->normalise();
        $this->miniMonth = substr($this->date, 0, 7);
    }

    public function today(): void
    {
        $this->goto(Zone::now()->format('Y-m-d'));
    }

    public function step(int $direction): void
    {
        $d = CarbonImmutable::createFromFormat('Y-m-d', $this->date, Zone::tz());
        $this->goto(match ($this->view) {
            'week' => $d->addWeeks($direction)->format('Y-m-d'),
            'month' => $d->addMonthsNoOverflow($direction)->format('Y-m-d'),
            default => $d->addDays($direction)->format('Y-m-d'),
        });
    }

    /** From the month view: open that day. */
    public function openDay(string $date): void
    {
        $this->view = 'day';
        $this->goto($date);
    }

    public function setView(string $view): void
    {
        $this->view = in_array($view, self::VIEWS, true) ? $view : 'day';
    }

    public function setArea(int $area): void
    {
        $this->area = $area;
        $this->room = null;
    }

    public function setRoom(int $room): void
    {
        $this->room = $room;
    }

    public function miniStep(int $direction): void
    {
        $this->miniMonth = CarbonImmutable::createFromFormat('Y-m-d', $this->miniMonth.'-01', Zone::tz())->addMonthsNoOverflow($direction)->format('Y-m');
    }

    /** A booking was made or changed in the sheet: render again. */
    #[On('booking-saved')]
    public function refresh(): void {}

    /**
     * Drag and drop (or Alt + arrow keys): move this one booking to another time or room, or change its length.
     * Only time and room change. Everything is checked again by Bookings::update(): who may edit, opening hours,
     * notice, clashes, approval. A repeating booking's occurrence moves on its own.
     *
     * @return array{ok: bool, message: string}
     */
    public function moveBooking(int $id, int $roomId, string $date, string $start, string $end): array
    {
        $me = auth()->user();
        if (! $me) {
            $this->dispatch('hub:signin');

            return ['ok' => false, 'message' => __('rooms.errors.not_allowed')];
        }
        $bookings = app(Bookings::class);
        $booking = Booking::with('room')->find($id);
        if (! $booking || ! $bookings->canView($me, $booking) || ! $bookings->canMove($me, $booking)) {
            return ['ok' => false, 'message' => __('rooms.errors.not_allowed')];
        }

        try {
            $bookings->update($me, $booking, [
                'room_id' => $roomId, 'title' => $booking->title, 'description' => $booking->description, 'type_id' => $booking->type_id,
                'attendees' => $booking->attendees, 'date' => $date, 'start' => $start, 'end' => $end,
            ], 'this');
        } catch (BookingException $e) {
            return ['ok' => false, 'message' => implode(' ', $e->messages)];
        } catch (AuthorizationException) {
            return ['ok' => false, 'message' => __('rooms.errors.not_allowed')];
        }

        $moved = $booking->fresh();
        $this->dispatch('booking-saved');

        return ['ok' => true, 'message' => $moved->isTentative() ? __('rooms.calendar.moved_pending') : __('rooms.calendar.moved', ['time' => $moved->localStart()->format('d/m H:i').'–'.$moved->localEnd()->format('H:i')])];
    }

    // ── Data ───────────────────────────────────────────────────────────────────────────

    public function render(Availability $availability, Bookings $bookings)
    {
        $me = auth()->user();
        $detailed = (bool) $me?->hasPermissionAnywhere('rooms.view');

        $areas = RoomArea::orderBy('sort_order')->orderBy('id')->get();
        $current = $areas->firstWhere('id', $this->area) ?? $areas->first();
        $rooms = $current ? Room::active()->where('area_id', $current->id)->orderBy('sort_order')->orderBy('id')->get() : collect();
        $focus = $rooms->firstWhere('id', $this->room) ?? $rooms->first();

        $data = [
            'me' => $me, 'detailed' => $detailed, 'areas' => $areas, 'currentArea' => $current, 'rooms' => $rooms, 'focus' => $focus,
            'types' => BookingType::orderBy('sort_order')->orderBy('id')->get(),
            'poll' => live_poll(),
            'canBook' => $me ? $rooms->contains(fn (Room $r) => $bookings->canBook($me, $r)) : false,
            'pending' => $me ? $bookings->pendingFor($me)->count() : 0,
            'today' => Zone::now()->format('Y-m-d'),
        ];

        if ($rooms->isEmpty()) {
            return view('livewire.rooms.calendar', $data + ['mode' => 'empty'])->title(__('rooms.title'));
        }
        if (! $detailed) {
            return view('livewire.rooms.calendar', $data + ['mode' => 'board'] + $this->board($availability, $rooms))->title(__('rooms.title'));
        }

        $mode = $this->view;
        $data += ['mode' => $mode, 'mini' => $this->mini()];
        $data += match ($mode) {
            'week' => $this->week($availability, $bookings, $focus, $me),
            'month' => $this->month($availability, $bookings, $rooms, $me),
            default => $this->day($availability, $bookings, $rooms, $me),
        };

        return view('livewire.rooms.calendar', $data)->title(__('rooms.title'));
    }

    /** @return array{statuses: array, bars: array} what the board shows: free / busy now and today's busy stretches. */
    private function board(Availability $availability, Collection $rooms): array
    {
        $dayStart = Zone::dayStartUtc(Zone::now()->format('Y-m-d'));
        $busy = $availability->busy($rooms, $dayStart, $dayStart->addDay());
        $bars = [];
        foreach ($rooms as $room) {
            $open = $room->openMinutes();
            $span = max(1, $room->closeMinutes() - $open);
            $bars[$room->id] = collect($busy[$room->id] ?? [])->map(function ($b) use ($open, $span) {
                $s = Zone::local($b['start']);
                $e = Zone::local($b['end']);
                $from = max(0, ($s->hour * 60 + $s->minute - $open) / $span * 100);
                $to = min(100, (($e->format('H:i') === '00:00' ? 1440 : $e->hour * 60 + $e->minute) - $open) / $span * 100);

                return ['left' => round($from, 2), 'width' => round(max(0, $to - $from), 2), 'tentative' => $b['tentative']];
            })->filter(fn ($b) => $b['width'] > 0)->values()->all();
        }

        return ['statuses' => $availability->statuses($rooms), 'bars' => $bars];
    }

    /** The grid's rows: from the earliest opening to the latest closing of the rooms shown. */
    private function grid(Collection $rooms): array
    {
        $res = (int) max(15, min(60, $rooms->min('slot_minutes') ?: 30));
        $start = (int) (floor($rooms->min(fn (Room $r) => $r->openMinutes()) / $res) * $res);
        $end = (int) (ceil($rooms->max(fn (Room $r) => $r->closeMinutes()) / $res) * $res);

        return ['res' => $res, 'start' => $start, 'end' => $end, 'rows' => max(1, intdiv($end - $start, $res))];
    }

    /** One bookable cell per row of a column. */
    private function slots(Room $room, string $date, array $grid, bool $canBook): array
    {
        $slots = [];
        $now = Zone::now();
        for ($m = $grid['start']; $m < $grid['end']; $m += $grid['res']) {
            $open = $m >= $room->openMinutes() && $m + $grid['res'] <= $room->closeMinutes() && ($m % max(1, $room->slot_minutes)) === 0;
            $start = Zone::hhmm($m);
            $past = ($date.' '.$start) < $now->subMinutes(max(1, (int) $room->slot_minutes))->format('Y-m-d H:i');
            $slots[] = [
                'start' => $date.'T'.$start, 'end' => $date.'T'.Zone::hhmm(min(1439, $m + max($grid['res'], (int) $room->slot_minutes))),
                'label' => $start, 'hour' => $m % 60 === 0, 'past' => $open && $past, 'closed' => ! $open,
                'enabled' => $canBook && $open && ! $past,
            ];
        }

        return $slots;
    }

    /** A booking as the grid draws it. Rooms the person may not see into only show "busy". */
    private function block(Booking $b, array $grid, bool $detail, ?int $meId, bool $movable = false): ?array
    {
        $s = $b->localStart();
        $e = $b->localEnd();
        $from = $s->hour * 60 + $s->minute;
        $to = $e->format('H:i') === '00:00' ? 1440 : $e->hour * 60 + $e->minute;
        $top = max(0, ($from - $grid['start']) / $grid['res']);
        $span = (min($to, $grid['end']) - max($from, $grid['start'])) / $grid['res'];
        if ($span <= 0) {
            return null;
        }
        $base = ['top' => round($top, 3), 'span' => round($span, 3), 'time' => $s->format('H:i').'–'.$e->format('H:i'), 'tentative' => $b->isTentative()];
        if (! $detail) {
            return $base + ['id' => null, 'title' => __('rooms.board.busy'), 'color' => null, 'ink' => null, 'recurring' => false, 'mine' => false];
        }

        return $base + [
            'id' => $b->id, 'title' => $b->title, 'color' => $b->type?->color ?? '#96CC66', 'ink' => $b->type?->textColor() ?? '#17121A',
            'recurring' => $b->isRecurring(), 'mine' => $meId !== null && ($b->user_id === $meId),
            // What the browser needs to move it: where it is now and how long it is (the server checks everything again).
            'movable' => $movable, 'room' => $b->room_id, 'start' => $s->format('Y-m-d\TH:i'), 'minutes' => (int) $s->diffInMinutes($e),
        ];
    }

    private function nowRow(array $grid, string $date): ?float
    {
        $now = Zone::now();
        if ($now->format('Y-m-d') !== $date) {
            return null;
        }
        $m = $now->hour * 60 + $now->minute;

        return $m >= $grid['start'] && $m <= $grid['end'] ? round(($m - $grid['start']) / $grid['res'], 3) : null;
    }

    private function day(Availability $availability, Bookings $bookings, Collection $rooms, $me): array
    {
        $grid = $this->grid($rooms);
        $from = Zone::dayStartUtc($this->date);
        $to = $from->addDay();
        [$details, $busy] = $this->load($availability, $bookings, $rooms, $from, $to, $me);

        $columns = [];
        foreach ($rooms as $room) {
            $blocks = [];
            foreach ($details[$room->id] ?? [] as $b) {
                $b->setRelation('room', $room);
                $blocks[] = $this->block($b, $grid, true, $me?->id, $bookings->canMove($me, $b));
            }
            foreach ($busy[$room->id] ?? [] as $b) {
                $blocks[] = $this->busyBlock($b, $grid);
            }
            $columns[] = [
                'key' => 'r'.$room->id, 'room' => $room, 'date' => $this->date, 'blocks' => array_values(array_filter($blocks)),
                'slots' => $this->slots($room, $this->date, $grid, $bookings->canBook($me, $room)), 'now' => $this->nowRow($grid, $this->date),
            ];
        }

        return ['grid' => $grid, 'columns' => $columns, 'title' => CarbonImmutable::createFromFormat('Y-m-d', $this->date, Zone::tz())->locale(app()->getLocale())->isoFormat('dddd D MMMM YYYY')];
    }

    private function week(Availability $availability, Bookings $bookings, ?Room $room, $me): array
    {
        $first = CarbonImmutable::createFromFormat('Y-m-d', $this->date, Zone::tz())->startOfWeek();
        $grid = $this->grid(collect([$room]));
        $from = Zone::dayStartUtc($first->format('Y-m-d'));
        $to = Zone::dayStartUtc($first->addDays(7)->format('Y-m-d'));
        [$details, $busy] = $this->load($availability, $bookings, collect([$room]), $from, $to, $me);

        $columns = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $first->addDays($i);
            $date = $day->format('Y-m-d');
            $blocks = [];
            foreach ($details[$room->id] ?? [] as $b) {
                if ($b->localStart()->format('Y-m-d') === $date) {
                    $b->setRelation('room', $room);
                    $blocks[] = $this->block($b, $grid, true, $me?->id, $bookings->canMove($me, $b));
                }
            }
            foreach ($busy[$room->id] ?? [] as $b) {
                if (Zone::local($b['start'])->format('Y-m-d') === $date) {
                    $blocks[] = $this->busyBlock($b, $grid);
                }
            }
            $columns[] = [
                'key' => 'd'.$date, 'room' => $room, 'date' => $date, 'heading' => $day->locale(app()->getLocale())->isoFormat('ddd D/M'), 'today' => $date === Zone::now()->format('Y-m-d'),
                'blocks' => array_values(array_filter($blocks)), 'slots' => $this->slots($room, $date, $grid, $bookings->canBook($me, $room)), 'now' => $this->nowRow($grid, $date),
            ];
        }
        $last = $first->addDays(6);

        return ['grid' => $grid, 'columns' => $columns, 'title' => $first->locale(app()->getLocale())->isoFormat('D MMM').' – '.$last->locale(app()->getLocale())->isoFormat('D MMM YYYY')];
    }

    private function month(Availability $availability, Bookings $bookings, Collection $rooms, $me): array
    {
        $anchor = CarbonImmutable::createFromFormat('Y-m-d', $this->date, Zone::tz())->startOfMonth();
        $gridFirst = $anchor->startOfWeek();
        $from = Zone::dayStartUtc($gridFirst->format('Y-m-d'));
        $to = Zone::dayStartUtc($gridFirst->addDays(42)->format('Y-m-d'));
        [$details, $busy] = $this->load($availability, $bookings, $rooms, $from, $to, $me);

        $perDay = [];
        foreach ($details as $roomId => $list) {
            foreach ($list as $b) {
                $perDay[$b->localStart()->format('Y-m-d')][] = ['time' => $b->localStart()->format('H:i'), 'title' => $b->title, 'room' => $rooms->firstWhere('id', $roomId)?->label(), 'color' => $b->type?->color ?? '#96CC66', 'tentative' => $b->isTentative(), 'at' => $b->starts_at->getTimestamp()];
            }
        }
        foreach ($busy as $roomId => $list) {
            foreach ($list as $b) {
                $perDay[Zone::local($b['start'])->format('Y-m-d')][] = ['time' => Zone::local($b['start'])->format('H:i'), 'title' => __('rooms.board.busy'), 'room' => $rooms->firstWhere('id', $roomId)?->label(), 'color' => null, 'tentative' => $b['tentative'], 'at' => $b['start']->getTimestamp()];
            }
        }

        $weeks = [];
        for ($i = 0; $i < 42; $i++) {
            $day = $gridFirst->addDays($i);
            $date = $day->format('Y-m-d');
            $items = collect($perDay[$date] ?? [])->sortBy('at')->values();
            $weeks[intdiv($i, 7)][] = ['date' => $date, 'day' => $day->day, 'inMonth' => $day->month === $anchor->month, 'today' => $date === Zone::now()->format('Y-m-d'), 'items' => $items->take(3)->all(), 'more' => max(0, $items->count() - 3)];
        }

        return ['weeks' => $weeks, 'title' => $anchor->locale(app()->getLocale())->isoFormat('MMMM YYYY'), 'weekdays' => collect(range(0, 6))->map(fn ($i) => $gridFirst->addDays($i)->locale(app()->getLocale())->isoFormat('ddd'))->all()];
    }

    /**
     * Full bookings for the rooms this person may look into, only busy blocks for the others.
     *
     * @return array{0: array, 1: array}
     */
    private function load(Availability $availability, Bookings $bookings, Collection $rooms, CarbonImmutable $from, CarbonImmutable $to, $me): array
    {
        $see = $rooms->filter(fn (Room $r) => $me?->can('rooms.view', $r));
        $hide = $rooms->reject(fn (Room $r) => $me?->can('rooms.view', $r));

        return [
            $see->isNotEmpty() ? $availability->details($see, $from, $to) : [],
            $hide->isNotEmpty() ? $availability->busy($hide, $from, $to) : [],
        ];
    }

    private function busyBlock(array $b, array $grid): ?array
    {
        $s = Zone::local($b['start']);
        $e = Zone::local($b['end']);
        $from = $s->hour * 60 + $s->minute;
        $to = $e->format('H:i') === '00:00' ? 1440 : $e->hour * 60 + $e->minute;
        $span = (min($to, $grid['end']) - max($from, $grid['start'])) / $grid['res'];

        return $span <= 0 ? null : [
            'id' => null, 'top' => round(max(0, ($from - $grid['start']) / $grid['res']), 3), 'span' => round($span, 3), 'time' => $s->format('H:i').'–'.$e->format('H:i'),
            'title' => __('rooms.board.busy'), 'tentative' => $b['tentative'], 'color' => null, 'ink' => null, 'recurring' => false, 'mine' => false,
        ];
    }

    /** The small month calendar on the side. */
    private function mini(): array
    {
        $first = CarbonImmutable::createFromFormat('Y-m-d', $this->miniMonth.'-01', Zone::tz());
        $start = $first->startOfWeek();
        $selected = CarbonImmutable::createFromFormat('Y-m-d', $this->date, Zone::tz());
        $weeks = [];
        for ($i = 0; $i < 42; $i++) {
            $d = $start->addDays($i);
            $inWeek = $this->view === 'week' && $d->isSameWeek($selected);
            $weeks[intdiv($i, 7)][] = ['date' => $d->format('Y-m-d'), 'day' => $d->day, 'out' => $d->month !== $first->month, 'today' => $d->format('Y-m-d') === Zone::now()->format('Y-m-d'), 'selected' => $d->isSameDay($selected) || $inWeek];
        }

        return [
            'label' => $first->locale(app()->getLocale())->isoFormat('MMMM YYYY'), 'weeks' => $weeks,
            'weekdays' => collect(range(0, 6))->map(fn ($i) => $start->addDays($i)->locale(app()->getLocale())->isoFormat('dd'))->all(),
        ];
    }
}
