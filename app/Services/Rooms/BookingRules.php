<?php

namespace App\Services\Rooms;

use App\Models\BookingType;
use App\Models\Room;
use Carbon\CarbonImmutable;

/** What a room allows: opening hours, slot size, longest booking, notice, how far ahead, accepted types, capacity. */
class BookingRules
{
    /**
     * The rules every occurrence of a booking must keep, whenever it happens.
     *
     * @return string[] problems in plain words
     */
    public function shape(Room $room, CarbonImmutable $start, CarbonImmutable $end, ?BookingType $type, ?int $attendees): array
    {
        $problems = [];
        $ls = $start->setTimezone(Zone::tz());
        $le = $end->setTimezone(Zone::tz());

        if (! $room->is_active) {
            return [__('rooms.errors.room_inactive')];
        }
        if ($end <= $start) {
            return [__('rooms.errors.end_before_start')];
        }
        if ($ls->format('Y-m-d') !== $le->format('Y-m-d') && ! ($le->format('H:i') === '00:00' && $le->subMinute()->format('Y-m-d') === $ls->format('Y-m-d'))) {
            $problems[] = __('rooms.errors.same_day');
        } else {
            $startMin = $ls->hour * 60 + $ls->minute;
            $endMin = $le->format('H:i') === '00:00' ? 1440 : $le->hour * 60 + $le->minute;
            if ($startMin < $room->openMinutes() || $endMin > $room->closeMinutes()) {
                $problems[] = __('rooms.errors.hours', ['open' => $room->open_time, 'close' => $room->close_time]);
            }
            $slot = max(1, (int) $room->slot_minutes);
            if ($startMin % $slot !== 0 || $endMin % $slot !== 0) {
                $problems[] = __('rooms.errors.slot', ['minutes' => $slot]);
            }
        }
        if ($room->max_duration_minutes && $start->diffInMinutes($end) > $room->max_duration_minutes) {
            $problems[] = __('rooms.errors.max_duration', ['minutes' => $room->max_duration_minutes]);
        }
        if ($type && $room->blockedTypes->contains('id', $type->id)) {
            $problems[] = __('rooms.errors.type_blocked', ['type' => $type->label()]);
        }
        if ($attendees !== null && $attendees > $room->capacity) {
            $problems[] = __('rooms.errors.capacity', ['capacity' => $room->capacity]);
        }

        return $problems;
    }

    /**
     * The rules about *when* the booking is made: not in the past, enough notice, not too far ahead.
     *
     * @return string[]
     */
    public function timing(Room $room, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $now = CarbonImmutable::now('UTC');
        $problems = [];

        if ($end <= $now) {
            return [__('rooms.errors.in_past')];
        }
        // Without a notice period the slot that is running now may still be booked.
        $earliest = $room->min_notice_minutes > 0 ? $now->addMinutes($room->min_notice_minutes) : $now->subMinutes(max(1, (int) $room->slot_minutes));
        if ($start < $earliest) {
            $problems[] = $room->min_notice_minutes > 0
                ? __('rooms.errors.notice', ['minutes' => $room->min_notice_minutes])
                : __('rooms.errors.in_past');
        }
        if ($room->max_advance_days && $start > $now->addDays($room->max_advance_days)) {
            $problems[] = __('rooms.errors.advance', ['days' => $room->max_advance_days]);
        }

        return $problems;
    }
}
