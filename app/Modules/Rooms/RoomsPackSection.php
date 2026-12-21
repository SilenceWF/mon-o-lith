<?php

namespace App\Modules\Rooms;

use App\Models\BookingType;
use App\Models\Department;
use App\Models\Room;
use App\Models\RoomArea;
use App\Packs\PackSection;

/**
 * rooms.yaml: booking types, areas and their rooms. Matched by key and updated; nothing is ever deleted
 * (rooms may hold bookings).
 */
class RoomsPackSection implements PackSection
{
    private const SLOTS = [5, 10, 15, 20, 30, 60];

    public function file(): string
    {
        return 'rooms.yaml';
    }

    public function validate(array $data, array $context = []): array
    {
        $e = [];
        $at = 'rooms.yaml';
        $typeKeys = [];
        foreach (array_values((array) ($data['booking_types'] ?? [])) as $i => $t) {
            $where = "$at booking_types item ".($i + 1);
            if (! preg_match('/^[a-z0-9_-]+$/', (string) ($t['key'] ?? ''))) {
                $e[] = "$where: 'key' is required (lowercase letters, digits, '-' and '_').";
            } elseif (in_array($t['key'], $typeKeys, true)) {
                $e[] = "$where: duplicate key '{$t['key']}'.";
            }
            $typeKeys[] = $t['key'] ?? null;
            if (blank($t['name'] ?? null)) {
                $e[] = "$where: 'name' is required.";
            }
            if (isset($t['color']) && ! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $t['color'])) {
                $e[] = "$where: color must be a 6-digit hex colour.";
            }
        }
        $knownTypes = array_merge($typeKeys, BookingType::query()->pluck('key')->all());

        $areaKeys = [];
        $roomKeys = [];
        foreach (array_values((array) ($data['areas'] ?? [])) as $i => $a) {
            $where = "$at areas item ".($i + 1);
            if (! preg_match('/^[a-z0-9_-]+$/', (string) ($a['key'] ?? ''))) {
                $e[] = "$where: 'key' is required (lowercase letters, digits, '-' and '_').";
            } elseif (in_array($a['key'], $areaKeys, true)) {
                $e[] = "$where: duplicate key '{$a['key']}'.";
            }
            $areaKeys[] = $a['key'] ?? null;
            if (blank($a['name'] ?? null)) {
                $e[] = "$where: 'name' is required.";
            }
            foreach (array_values((array) ($a['rooms'] ?? [])) as $j => $r) {
                $e = array_merge($e, $this->validateRoom($r, "$where room ".($j + 1), $roomKeys, $knownTypes, (array) ($context['departments'] ?? [])));
            }
        }
        if (! isset($data['areas']) && ! isset($data['booking_types'])) {
            $e[] = "$at: needs 'areas' and/or 'booking_types'.";
        }

        return $e;
    }

    private function validateRoom(array $r, string $where, array &$roomKeys, array $knownTypes, array $departments): array
    {
        $e = [];
        if (! preg_match('/^[a-z0-9_-]+$/', (string) ($r['key'] ?? ''))) {
            $e[] = "$where: 'key' is required (lowercase letters, digits, '-' and '_').";
        } elseif (in_array($r['key'], $roomKeys, true)) {
            $e[] = "$where: duplicate room key '{$r['key']}'.";
        }
        $roomKeys[] = $r['key'] ?? null;
        if (blank($r['name'] ?? null)) {
            $e[] = "$where: 'name' is required.";
        }
        if (isset($r['capacity']) && (! is_int($r['capacity']) || $r['capacity'] < 1 || $r['capacity'] > 5000)) {
            $e[] = "$where: capacity must be a whole number from 1 to 5000.";
        }
        $open = $r['hours']['open'] ?? null;
        $close = $r['hours']['close'] ?? null;
        foreach (['open' => $open, 'close' => $close] as $k => $v) {
            if ($v !== null && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v)) {
                $e[] = "$where: hours.$k must look like 07:30.";
            }
        }
        if ($open && $close && preg_match('/^\d\d:\d\d$/', (string) $open) && preg_match('/^\d\d:\d\d$/', (string) $close) && $open >= $close) {
            $e[] = "$where: hours.open must be earlier than hours.close.";
        }
        if (isset($r['slot_minutes']) && ! in_array($r['slot_minutes'], self::SLOTS, true)) {
            $e[] = "$where: slot_minutes must be one of: ".implode(', ', self::SLOTS).'.';
        }
        foreach (['max_duration_minutes' => 1, 'min_notice_minutes' => 0, 'max_advance_days' => 1] as $k => $min) {
            if (isset($r[$k]) && (! is_int($r[$k]) || $r[$k] < $min)) {
                $e[] = "$where: $k must be a whole number of at least $min.";
            }
        }
        if (isset($r['checkin_minutes']) && (! is_int($r['checkin_minutes']) || ! in_array($r['checkin_minutes'], [0, 5, 10, 15, 20, 30, 45, 60], true))) {
            $e[] = "$where: checkin_minutes must be one of: 0 (off), 5, 10, 15, 20, 30, 45, 60.";
        }
        if (isset($r['department']) && ! in_array($r['department'], $departments, true)) {
            $e[] = "$where: unknown department '{$r['department']}'.";
        }
        if (isset($r['admin_email']) && ! filter_var($r['admin_email'], FILTER_VALIDATE_EMAIL)) {
            $e[] = "$where: admin_email is not a valid address.";
        }
        foreach ((array) ($r['blocked_types'] ?? []) as $type) {
            if (! in_array($type, $knownTypes, true)) {
                $e[] = "$where: blocked type '$type' is not a booking type.";
            }
        }
        if (isset($r['color']) && ! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $r['color'])) {
            $e[] = "$where: color must be a 6-digit hex colour.";
        }
        if (isset($r['equipment']) && (! is_array($r['equipment']) || array_filter($r['equipment'], fn ($x) => ! is_string($x) || $x === ''))) {
            $e[] = "$where: equipment must be a list of short names.";
        }

        return $e;
    }

    public function install(array $data): array
    {
        $types = 0;
        foreach (array_values((array) ($data['booking_types'] ?? [])) as $i => $t) {
            BookingType::updateOrCreate(['key' => $t['key']], [
                'name' => $this->tr($t['name']), 'color' => strtoupper($t['color'] ?? '#96CC66'),
                'is_external' => (bool) ($t['external'] ?? false), 'sort_order' => $i + 1,
            ]);
            $types++;
        }

        $areas = $rooms = 0;
        $typeIds = BookingType::pluck('id', 'key');
        foreach (array_values((array) ($data['areas'] ?? [])) as $i => $a) {
            $area = RoomArea::updateOrCreate(['key' => $a['key']], ['name' => $this->tr($a['name']), 'sort_order' => $i + 1]);
            $areas++;
            foreach (array_values((array) ($a['rooms'] ?? [])) as $j => $r) {
                $room = Room::updateOrCreate(['key' => $r['key']], [
                    'area_id' => $area->id, 'name' => $this->tr($r['name']),
                    'description' => isset($r['description']) ? $this->tr($r['description']) : null,
                    'capacity' => (int) ($r['capacity'] ?? 1), 'equipment' => array_values((array) ($r['equipment'] ?? [])),
                    'department_id' => isset($r['department']) ? Department::where('key', $r['department'])->value('id') : null,
                    'requires_approval' => (bool) ($r['requires_approval'] ?? false), 'admin_email' => isset($r['admin_email']) ? strtolower((string) $r['admin_email']) : null,
                    'open_time' => $r['hours']['open'] ?? '07:00', 'close_time' => $r['hours']['close'] ?? '19:00',
                    'slot_minutes' => (int) ($r['slot_minutes'] ?? 30), 'max_duration_minutes' => $r['max_duration_minutes'] ?? null,
                    'min_notice_minutes' => (int) ($r['min_notice_minutes'] ?? 0), 'checkin_minutes' => (int) ($r['checkin_minutes'] ?? 0), 'max_advance_days' => $r['max_advance_days'] ?? null,
                    'color' => isset($r['color']) ? strtoupper($r['color']) : null, 'display_titles' => (bool) ($r['display_titles'] ?? false),
                    'is_active' => (bool) ($r['active'] ?? true), 'sort_order' => $j + 1,
                ]);
                $room->blockedTypes()->sync(collect((array) ($r['blocked_types'] ?? []))->map(fn ($k) => $typeIds[$k] ?? null)->filter()->all());
                $rooms++;
            }
        }

        return ['booking_types' => $types, 'room_areas' => $areas, 'rooms' => $rooms];
    }

    private function tr(mixed $value): array
    {
        return is_array($value) ? $value : [setting('default_locale', 'el') => (string) $value];
    }
}
