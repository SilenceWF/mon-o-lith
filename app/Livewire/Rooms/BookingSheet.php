<?php

namespace App\Livewire\Rooms;

use App\Models\Booking;
use App\Models\BookingType;
use App\Models\Room;
use App\Models\User;
use App\Services\Rooms\BookingException;
use App\Services\Rooms\Bookings;
use App\Services\Rooms\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The slide-over for one booking: its details, the form to make or change one, and cancelling or deciding on it.
 * Opened from the calendar, "Find a room" and "My bookings" through the browser events booking-new and booking-open.
 * Every action goes through App\Services\Rooms\Bookings, which checks permissions again.
 */
class BookingSheet extends Component
{
    public bool $open = false;

    /** view | form | cancel | decide */
    public string $mode = 'view';

    #[Locked]
    public ?int $bookingId = null;

    public ?int $roomId = null;

    public string $title = '';

    public string $date = '';

    public string $start = '';

    public string $end = '';

    public ?int $typeId = null;

    public string $description = '';

    public ?int $attendees = null;

    public ?int $ownerId = null;

    public string $freq = '';

    public int $interval = 1;

    /** @var int[] */
    public array $weekdays = [];

    public string $monthMode = 'absolute';

    public string $repeatEnd = 'until';

    public string $until = '';

    public ?int $count = null;

    public string $scope = 'this';

    public string $note = '';

    /** @var string[] */
    public array $problems = [];

    // ── Opening ────────────────────────────────────────────────────────────────────────

    /** A slot (or a dragged range) was chosen in the calendar. $start and $end look like 2026-12-17T10:00. */
    #[On('booking-new')]
    public function openNew(int $room, string $start, ?string $end = null): void
    {
        $user = auth()->user();
        if (! $user) {
            $this->dispatch('hub:signin');

            return;
        }
        $r = Room::with('blockedTypes')->find($room);
        if (! $r || ! app(Bookings::class)->canBook($user, $r)) {
            $this->deny();

            return;
        }
        if (! preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})$/', $start, $m)) {
            return;
        }
        $this->resetForm();
        $this->bookingId = null;
        $this->roomId = $r->id;
        $this->date = $m[1];
        $this->start = $m[2];
        $this->end = $end && preg_match('/^\d{4}-\d{2}-\d{2}T(\d{2}:\d{2})$/', $end, $e) && $e[1] > $m[2] ? $e[1] : Zone::hhmm(min(1439, Zone::minutes($m[2]) + max(1, (int) $r->slot_minutes)));
        $this->typeId = BookingType::orderBy('sort_order')->orderBy('id')->value('id');
        $this->snap($r);
        $this->mode = 'form';
        $this->open = true;
    }

    /** A booking was clicked. $mode "cancel" and "decide" jump straight to those panels. */
    #[On('booking-open')]
    public function show(int $id, string $mode = 'view'): void
    {
        $user = auth()->user();
        $booking = Booking::with(['room.area', 'owner', 'creator', 'editor', 'type', 'decider'])->find($id);
        if (! $user || ! $booking || ! app(Bookings::class)->canView($user, $booking)) {
            if (! $user) {
                $this->dispatch('hub:signin');
            } else {
                $this->deny();
            }

            return;
        }
        $this->resetForm();
        $this->bookingId = $booking->id;
        $this->mode = in_array($mode, ['cancel', 'decide'], true) ? $mode : 'view';
        $this->open = true;
    }

    public function close(): void
    {
        $this->open = false;
        $this->resetForm();
    }

    // ── Panels ─────────────────────────────────────────────────────────────────────────

    public function edit(): void
    {
        $booking = $this->booking();
        $this->authorizeEdit($booking);
        $this->fillFrom($booking);
        $this->mode = 'form';
        $this->scope = 'this';
    }

    /** A new booking prefilled from this one. */
    public function copy(): void
    {
        $user = auth()->user();
        $booking = $this->booking();
        if (! app(Bookings::class)->canBook($user, $booking->room)) {
            $this->deny();

            return;
        }
        $this->fillFrom($booking);
        $this->bookingId = null;
        $this->ownerId = null;
        $this->title = mb_substr($booking->title, 0, 160);
        $this->mode = 'form';
    }

    public function askCancel(): void
    {
        $this->authorizeEdit($this->booking());
        $this->scope = 'this';
        $this->mode = 'cancel';
    }

    public function askDecide(): void
    {
        abort_unless(app(Bookings::class)->canApprove(auth()->user(), $this->booking()), 403);
        $this->scope = 'this';
        $this->note = '';
        $this->mode = 'decide';
    }

    public function back(): void
    {
        $this->problems = [];
        $this->mode = $this->bookingId ? 'view' : 'form';
        if (! $this->bookingId) {
            $this->close();
        }
    }

    // ── Actions ────────────────────────────────────────────────────────────────────────

    public function save(): void
    {
        $user = auth()->user();
        if (! $user) {
            $this->dispatch('hub:signin');

            return;
        }
        $this->problems = [];
        $bookings = app(Bookings::class);
        $input = [
            'room_id' => $this->roomId, 'title' => $this->title, 'date' => $this->date, 'start' => $this->start, 'end' => $this->end,
            'type_id' => $this->typeId, 'description' => $this->description, 'attendees' => $this->attendees, 'user_id' => $this->ownerId,
        ];

        try {
            if ($this->bookingId) {
                $booking = $this->booking();
                $changed = $bookings->update($user, $booking, $input, $this->scope);
                $message = trans_choice('rooms.sheet.updated', $changed->count(), ['count' => $changed->count()]);
            } else {
                if ($this->freq !== '') {
                    $input['repeat'] = [
                        'freq' => $this->freq, 'interval' => $this->interval, 'weekdays' => $this->weekdays, 'month_mode' => $this->monthMode,
                        'until' => $this->repeatEnd === 'until' ? $this->until : null, 'count' => $this->repeatEnd === 'count' ? $this->count : null,
                    ];
                }
                $made = $bookings->create($user, $input);
                $first = $made->first();
                $message = $first->isTentative() ? __('rooms.sheet.requested') : trans_choice('rooms.sheet.created', $made->count(), ['count' => $made->count()]);
            }
        } catch (BookingException $e) {
            $this->problems = $e->messages;

            return;
        } catch (AuthorizationException) {
            $this->problems = [__('rooms.errors.not_allowed')];

            return;
        }

        $this->afterChange($message);
    }

    public function confirmCancel(): void
    {
        $user = auth()->user();
        $booking = $this->booking();
        $this->problems = [];
        try {
            $count = app(Bookings::class)->cancel($user, $booking, $this->scope);
        } catch (BookingException $e) {
            $this->problems = $e->messages;

            return;
        } catch (AuthorizationException) {
            $this->problems = [__('rooms.errors.not_allowed')];

            return;
        }
        $this->afterChange(trans_choice('rooms.sheet.cancelled', $count, ['count' => $count]));
    }

    public function approve(): void
    {
        $this->decide(true);
    }

    public function reject(): void
    {
        $this->decide(false);
    }

    private function decide(bool $approve): void
    {
        $this->problems = [];
        try {
            $count = app(Bookings::class)->decide(auth()->user(), $this->booking(), $approve, $this->note ?: null, $this->scope === 'all' ? 'all' : 'this');
        } catch (BookingException $e) {
            $this->problems = $e->messages;

            return;
        } catch (AuthorizationException) {
            $this->problems = [__('rooms.errors.not_allowed')];

            return;
        }
        $this->afterChange(trans_choice($approve ? 'rooms.sheet.approved' : 'rooms.sheet.rejected', $count, ['count' => $count]));
    }

    // ── Form helpers ───────────────────────────────────────────────────────────────────

    /** The room changed: keep the times inside its opening hours. */
    public function updatedRoomId(): void
    {
        if ($room = Room::find($this->roomId)) {
            $this->snap($room);
        }
    }

    /** Start moved: keep the booking at least one slot long. */
    public function updatedStart(): void
    {
        $room = Room::find($this->roomId);
        $slot = max(1, (int) ($room?->slot_minutes ?? 30));
        if ($this->end <= $this->start) {
            $this->end = Zone::hhmm(min(1439, Zone::minutes($this->start) + $slot));
        }
    }

    private function snap(Room $room): void
    {
        $slot = max(1, (int) $room->slot_minutes);
        $s = max($room->openMinutes(), min(Zone::minutes($this->start), $room->closeMinutes() - $slot));
        $s -= ($s - $room->openMinutes()) % $slot;
        $e = max($s + $slot, min(Zone::minutes($this->end), $room->closeMinutes()));
        $this->start = Zone::hhmm($s);
        $this->end = Zone::hhmm($e);
    }

    private function fillFrom(Booking $booking): void
    {
        $this->roomId = $booking->room_id;
        $this->title = $booking->title;
        $this->date = $booking->localStart()->format('Y-m-d');
        $this->start = $booking->localStart()->format('H:i');
        $this->end = $booking->localEnd()->format('H:i') === '00:00' ? '23:59' : $booking->localEnd()->format('H:i');
        $this->typeId = $booking->type_id;
        $this->description = (string) $booking->description;
        $this->attendees = $booking->attendees;
        $this->ownerId = $booking->user_id;
        $this->freq = '';
        $this->problems = [];
    }

    private function resetForm(): void
    {
        $this->reset(['title', 'date', 'start', 'end', 'typeId', 'description', 'attendees', 'ownerId', 'freq', 'weekdays', 'until', 'count', 'note', 'problems']);
        $this->interval = 1;
        $this->monthMode = 'absolute';
        $this->repeatEnd = 'until';
        $this->scope = 'this';
        $this->mode = 'view';
        $this->roomId = null;
    }

    private function afterChange(string $message): void
    {
        $this->close();
        $this->dispatch('booking-saved');
        $this->dispatch('toast', text: $message);
    }

    private function deny(): void
    {
        $this->dispatch('toast', text: __('rooms.errors.not_allowed'));
    }

    private function booking(): Booking
    {
        abort_unless($this->bookingId, 404);
        $booking = Booking::with(['room.area', 'owner', 'creator', 'editor', 'type', 'decider', 'series'])->findOrFail($this->bookingId);
        abort_unless(app(Bookings::class)->canView(auth()->user(), $booking), 403);

        return $booking;
    }

    private function authorizeEdit(Booking $booking): void
    {
        abort_unless(app(Bookings::class)->canEdit(auth()->user(), $booking), 403);
    }

    /** "Every 2 weeks on Mo, We until 05/01/2027" for a series rule. */
    public static function repeatText(array $rule): string
    {
        $freq = (string) ($rule['freq'] ?? 'daily');
        $parts = [trans_choice('rooms.repeat.summary.'.$freq, (int) ($rule['interval'] ?? 1), ['n' => (int) ($rule['interval'] ?? 1)])];
        if ($freq === 'weekly' && ! empty($rule['weekdays'])) {
            $parts[] = __('rooms.repeat.on', ['days' => collect($rule['weekdays'])->map(fn ($d) => CarbonImmutable::parse('2026-12-14')->addDays($d - 1)->locale(app()->getLocale())->isoFormat('dd'))->implode(', ')]);
        }
        if ($freq === 'monthly') {
            $parts[] = __('rooms.repeat.month_'.($rule['month_mode'] ?? 'absolute'));
        }
        if (! empty($rule['until'])) {
            $parts[] = __('rooms.repeat.until_date', ['date' => CarbonImmutable::parse($rule['until'])->format('d/m/Y')]);
        } elseif (! empty($rule['count'])) {
            $parts[] = __('rooms.repeat.times_count', ['count' => $rule['count']]);
        }

        return implode(' · ', $parts);
    }

    // ── Render ─────────────────────────────────────────────────────────────────────────

    public function render()
    {
        $user = auth()->user();
        $bookings = app(Bookings::class);
        $data = ['booking' => null, 'rooms' => collect(), 'types' => collect(), 'owners' => collect(), 'times' => ['starts' => [], 'ends' => []], 'room' => null, 'can' => []];
        if (! $this->open || ! $user) {
            return view('livewire.rooms.booking-sheet', $data);
        }

        $booking = $this->bookingId ? Booking::with(['room.area', 'owner', 'creator', 'editor', 'type', 'decider', 'series'])->find($this->bookingId) : null;
        if ($this->bookingId && (! $booking || ! $bookings->canView($user, $booking))) {
            $this->close();

            return view('livewire.rooms.booking-sheet', $data);
        }

        $data['booking'] = $booking;
        if ($booking) {
            $data['can'] = [
                'edit' => $bookings->canEdit($user, $booking) && (! $booking->hasEnded() || $user->can('rooms.manage', $booking->room)),
                'approve' => $bookings->canApprove($user, $booking) && $booking->isTentative(),
                'copy' => $bookings->canBook($user, $booking->room),
            ];
        }

        if ($this->mode === 'form') {
            $rooms = Room::active()->with('area')->orderBy('area_id')->orderBy('sort_order')->get()->filter(fn (Room $r) => $bookings->canBook($user, $r) || $r->id === $this->roomId)->values();
            $room = $rooms->firstWhere('id', $this->roomId) ?? $rooms->first();
            $data['rooms'] = $rooms;
            $data['room'] = $room;
            $data['types'] = BookingType::orderBy('sort_order')->orderBy('id')->get();
            $data['times'] = $room ? $this->timeOptions($room) : $data['times'];
            if ($room && $user->can('rooms.book_for_others', $room)) {
                $data['owners'] = User::where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'name']);
            }
            $data['canRepeat'] = ! $this->bookingId;
            $data['approval'] = $room && $room->requires_approval && ! $user->can('rooms.approve', $room);
        }

        return view('livewire.rooms.booking-sheet', $data);
    }

    /** @return array{starts: string[], ends: string[]} */
    private function timeOptions(Room $room): array
    {
        $slot = max(5, (int) $room->slot_minutes);
        $starts = $ends = [];
        for ($m = $room->openMinutes(); $m <= $room->closeMinutes(); $m += $slot) {
            if ($m < $room->closeMinutes()) {
                $starts[] = Zone::hhmm($m);
            }
            if ($m > $room->openMinutes()) {
                $ends[] = Zone::hhmm($m);
            }
        }

        return ['starts' => $starts, 'ends' => $ends];
    }
}
