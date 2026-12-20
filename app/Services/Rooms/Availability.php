<?php

namespace App\Services\Rooms;

use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who has which room when. Two shapes on purpose:
 *  - details(): full bookings (titles, people) for people who may see them;
 *  - busy() / statuses(): only "busy from, to" per room, safe to show visitors and on a wall display.
 */
class Availability
{
    public function __construct(private BookingRules $rules) {}

    /**
     * Full bookings per room in a range (one query plus two eager loads, however many bookings there are).
     *
     * @param  Collection<int, Room>  $rooms
     * @return array<int, Collection<int, Booking>> room id => bookings ordered by start
     */
    public function details(Collection $rooms, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $all = Booking::query()
            ->whereIn('room_id', $rooms->pluck('id'))->holding()->overlapping($from, $to)
            ->with(['type:id,name,color,is_external', 'owner:id,name'])
            ->orderBy('starts_at')->get();

        $byRoom = array_fill_keys($rooms->pluck('id')->all(), collect());
        foreach ($all->groupBy('room_id') as $roomId => $list) {
            $byRoom[$roomId] = $list->values();
        }

        return $byRoom;
    }

    /**
     * Only when a room is busy. Never reads a title, a description or a person.
     *
     * @param  Collection<int, Room>|int[]  $rooms
     * @return array<int, array<int, array{start: CarbonImmutable, end: CarbonImmutable, tentative: bool}>> room id => blocks
     */
    public function busy(Collection|array $rooms, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ids = $rooms instanceof Collection ? $rooms->pluck('id')->all() : $rooms;
        $rows = DB::table('bookings')
            ->select('room_id', 'starts_at', 'ends_at', 'status')
            ->whereIn('room_id', $ids)->whereIn('status', Booking::HOLDING)
            ->where('starts_at', '<', $to->utc()->format('Y-m-d H:i:s'))->where('ends_at', '>', $from->utc()->format('Y-m-d H:i:s'))
            ->orderBy('starts_at')->get();

        $out = array_fill_keys($ids, []);
        foreach ($rows as $row) {
            $out[$row->room_id][] = [
                'start' => CarbonImmutable::parse($row->starts_at, 'UTC'),
                'end' => CarbonImmutable::parse($row->ends_at, 'UTC'),
                'tentative' => $row->status === Booking::TENTATIVE,
            ];
        }

        return $out;
    }

    /**
     * The rest of today as busy stretches along a room's opening hours, as percentages of the strip (never reads a title or a person).
     *
     * @return array{bars: array<int, array{left: float, width: float, tentative: bool}>, now: float}
     */
    public function dayStrip(Room $room): array
    {
        $dayStart = Zone::dayStartUtc(Zone::now()->format('Y-m-d'));
        $open = $room->openMinutes();
        $span = max(1, $room->closeMinutes() - $open);
        $bars = collect($this->busy([$room->id], $dayStart, $dayStart->addDay())[$room->id] ?? [])->map(function ($b) use ($open, $span) {
            $s = Zone::local($b['start']);
            $e = Zone::local($b['end']);
            $from = max(0, ($s->hour * 60 + $s->minute - $open) / $span * 100);
            $to = min(100, (($e->format('H:i') === '00:00' ? 1440 : $e->hour * 60 + $e->minute) - $open) / $span * 100);

            return ['left' => round($from, 2), 'width' => round(max(0, $to - $from), 2), 'tentative' => $b['tentative']];
        })->filter(fn ($b) => $b['width'] > 0)->values()->all();
        $now = Zone::now();

        return ['bars' => $bars, 'now' => round(min(100, max(0, ((int) $now->format('G') * 60 + (int) $now->format('i') - $open) / $span * 100)), 2)];
    }

    /**
     * Free / busy / closed right now, for each room, and until when.
     *
     * @param  Collection<int, Room>  $rooms
     * @return array<int, array{state: string, until: ?CarbonImmutable, next: ?array{start: CarbonImmutable, end: CarbonImmutable}}>
     */
    public function statuses(Collection $rooms, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $local = $now->setTimezone(Zone::tz());
        $endOfDay = $local->endOfDay()->utc();
        $blocks = $this->busy($rooms, $now, $endOfDay->addDay());

        $out = [];
        foreach ($rooms as $room) {
            $list = $blocks[$room->id] ?? [];
            $minute = $local->hour * 60 + $local->minute;
            $closed = $minute < $room->openMinutes() || $minute >= $room->closeMinutes();
            $current = collect($list)->first(fn ($b) => $b['start'] <= $now && $b['end'] > $now);

            if ($current) {
                // Back-to-back bookings count as one busy stretch.
                $until = $current['end'];
                foreach ($list as $b) {
                    if ($b['start'] <= $until && $b['end'] > $until) {
                        $until = $b['end'];
                    }
                }
                $next = collect($list)->first(fn ($b) => $b['start'] >= $until);
                $out[$room->id] = ['state' => 'busy', 'until' => $until, 'next' => $next ? ['start' => $next['start'], 'end' => $next['end']] : null];

                continue;
            }

            $next = collect($list)->first(fn ($b) => $b['start'] > $now);
            if ($closed) {
                $opens = $minute < $room->openMinutes()
                    ? Zone::utc($local->format('Y-m-d'), $room->open_time)
                    : Zone::utc($local->addDay()->format('Y-m-d'), $room->open_time);
                $out[$room->id] = ['state' => 'closed', 'until' => $opens, 'next' => null];

                continue;
            }
            $closeToday = Zone::utc($local->format('Y-m-d'), $room->close_time);
            $out[$room->id] = [
                'state' => 'free',
                'until' => $next ? min($next['start'], $closeToday) : $closeToday,
                'next' => $next ? ['start' => $next['start'], 'end' => $next['end']] : null,
            ];
        }

        return $out;
    }

    /**
     * "Find a room": the rooms that are free for the whole slot and accept a booking like this one.
     *
     * @param  string[]  $equipment  every item must be present
     * @return Collection<int, Room>
     */
    public function free(CarbonImmutable $start, CarbonImmutable $end, ?int $capacity = null, array $equipment = [], ?int $areaId = null, ?User $actor = null): Collection
    {
        $rooms = Room::active()->with(['area', 'blockedTypes'])
            ->when($areaId, fn ($q) => $q->where('area_id', $areaId))
            ->when($capacity, fn ($q) => $q->where('capacity', '>=', $capacity))
            ->orderBy('area_id')->orderBy('sort_order')->get()
            ->filter(fn (Room $r) => collect($equipment)->every(fn ($e) => in_array($e, (array) $r->equipment, true)));

        $taken = Booking::query()->whereIn('room_id', $rooms->pluck('id'))->holding()->overlapping($start, $end)->pluck('room_id')->flip();

        return $rooms->filter(function (Room $room) use ($start, $end, $taken, $actor) {
            if (isset($taken[$room->id])) {
                return false;
            }
            if ($this->rules->shape($room, $start, $end, null, null) !== []) {
                return false;
            }

            return $actor?->can('rooms.manage') || $this->rules->timing($room, $start, $end) === [];
        })->values();
    }
}
