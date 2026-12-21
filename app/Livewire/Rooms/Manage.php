<?php

namespace App\Livewire\Rooms;

use App\Models\Booking;
use App\Models\BookingSeries;
use App\Models\BookingType;
use App\Models\Department;
use App\Models\Room;
use App\Models\RoomArea;
use App\Services\Audit;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Rooms, areas and booking types (rooms.manage). Like the "Rooms in HQ" table of the old system, with edit forms. */
class Manage extends Component
{
    public const SLOTS = [5, 10, 15, 20, 30, 60];

    /** Minutes people have to check in after a booking starts; 0 = the room does not ask. */
    public const CHECKIN = [0, 5, 10, 15, 20, 30, 45, 60];

    #[Url]
    public string $tab = 'rooms';

    /** room | area | type | null */
    public ?string $editing = null;

    #[Locked]
    public ?int $editId = null;

    /** @var array<string, mixed> the form being edited */
    public array $f = [];

    public string $error = '';

    private function guard(): void
    {
        abort_unless(auth()->user()?->can('rooms.manage'), 403);
    }

    public function setTab(string $tab): void
    {
        $this->guard();
        $this->tab = in_array($tab, ['rooms', 'areas', 'types'], true) ? $tab : 'rooms';
        $this->cancel();
    }

    public function cancel(): void
    {
        $this->editing = null;
        $this->editId = null;
        $this->f = [];
        $this->error = '';
        $this->resetValidation();
    }

    // ── Rooms ──────────────────────────────────────────────────────────────────────────

    public function newRoom(): void
    {
        $this->guard();
        $this->cancel();
        $this->editing = 'room';
        $this->f = [
            'name_el' => '', 'name_en' => '', 'desc_el' => '', 'desc_en' => '', 'area_id' => RoomArea::orderBy('sort_order')->value('id'), 'capacity' => 8, 'equipment' => '',
            'department_id' => null, 'requires_approval' => false, 'admin_email' => '', 'open_time' => '07:00', 'close_time' => '19:00', 'slot_minutes' => 30,
            'max_duration_minutes' => null, 'min_notice_minutes' => 0, 'checkin_minutes' => 0, 'max_advance_days' => null, 'is_active' => true, 'display_titles' => false, 'blocked' => [],
        ];
    }

    public function editRoom(int $id): void
    {
        $this->guard();
        $room = Room::with('blockedTypes')->findOrFail($id);
        $this->cancel();
        $this->editing = 'room';
        $this->editId = $room->id;
        $this->f = [
            'name_el' => $room->name['el'] ?? '', 'name_en' => $room->name['en'] ?? '', 'desc_el' => $room->description['el'] ?? '', 'desc_en' => $room->description['en'] ?? '',
            'area_id' => $room->area_id, 'capacity' => $room->capacity, 'equipment' => implode(', ', (array) $room->equipment), 'department_id' => $room->department_id,
            'requires_approval' => $room->requires_approval, 'admin_email' => (string) $room->admin_email, 'open_time' => $room->open_time, 'close_time' => $room->close_time,
            'slot_minutes' => $room->slot_minutes, 'max_duration_minutes' => $room->max_duration_minutes, 'min_notice_minutes' => $room->min_notice_minutes, 'checkin_minutes' => $room->checkin_minutes,
            'max_advance_days' => $room->max_advance_days, 'is_active' => $room->is_active, 'display_titles' => $room->display_titles,
            'blocked' => $room->blockedTypes->pluck('id')->map(fn ($i) => (string) $i)->all(),
        ];
    }

    public function saveRoom(): void
    {
        $this->guard();
        $data = $this->validate([
            'f.name_el' => 'nullable|string|max:120', 'f.name_en' => 'nullable|string|max:120', 'f.desc_el' => 'nullable|string|max:300', 'f.desc_en' => 'nullable|string|max:300',
            'f.area_id' => 'required|exists:room_areas,id', 'f.capacity' => 'required|integer|min:1|max:5000', 'f.equipment' => 'nullable|string|max:300',
            'f.department_id' => 'nullable|exists:departments,id', 'f.requires_approval' => 'boolean', 'f.admin_email' => 'nullable|email|max:190',
            'f.open_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'], 'f.close_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/', 'after:f.open_time'],
            'f.slot_minutes' => 'required|in:'.implode(',', self::SLOTS), 'f.max_duration_minutes' => 'nullable|integer|min:1|max:1440',
            'f.min_notice_minutes' => 'nullable|integer|min:0|max:100000', 'f.max_advance_days' => 'nullable|integer|min:1|max:3650', 'f.checkin_minutes' => 'required|in:'.implode(',', self::CHECKIN),
            'f.is_active' => 'boolean', 'f.display_titles' => 'boolean', 'f.blocked' => 'array', 'f.blocked.*' => 'exists:booking_types,id',
        ], attributes: $this->labels());
        $f = $data['f'];
        $name = $this->names($f['name_el'] ?? '', $f['name_en'] ?? '');
        if (! $name) {
            $this->addError('f.name_en', __('rooms.manage.name_required'));

            return;
        }

        $room = $this->editId ? Room::findOrFail($this->editId) : new Room(['key' => $this->uniqueKey(Room::class, $f['name_en'] ?: $f['name_el'])]);
        $room->fill([
            'area_id' => $f['area_id'], 'name' => $name, 'description' => $this->names($f['desc_el'] ?? '', $f['desc_en'] ?? '') ?: null, 'capacity' => $f['capacity'],
            'equipment' => array_values(array_filter(array_map('trim', explode(',', (string) ($f['equipment'] ?? ''))))), 'department_id' => $f['department_id'] ?: null,
            'requires_approval' => (bool) $f['requires_approval'], 'admin_email' => $f['admin_email'] ? strtolower($f['admin_email']) : null,
            'open_time' => $f['open_time'], 'close_time' => $f['close_time'], 'slot_minutes' => $f['slot_minutes'], 'max_duration_minutes' => $f['max_duration_minutes'] ?: null,
            'min_notice_minutes' => (int) ($f['min_notice_minutes'] ?? 0), 'checkin_minutes' => (int) $f['checkin_minutes'], 'max_advance_days' => $f['max_advance_days'] ?: null,
            'is_active' => (bool) $f['is_active'], 'display_titles' => (bool) $f['display_titles'],
        ]);
        $isNew = ! $room->exists;
        if ($isNew) {
            $room->sort_order = (int) Room::max('sort_order') + 1;
        }
        $room->save();
        $room->blockedTypes()->sync($f['blocked'] ?? []);
        Audit::log($isNew ? 'room.created' : 'room.updated', $room, ['key' => $room->key]);
        $this->flash(__('rooms.manage.saved'));
        $this->cancel();
    }

    public function deleteRoom(int $id): void
    {
        $this->guard();
        $room = Room::findOrFail($id);
        if (Booking::where('room_id', $id)->exists() || BookingSeries::where('room_id', $id)->exists()) {
            $this->error = __('rooms.manage.room_has_bookings');

            return;
        }
        Audit::log('room.deleted', $room, ['key' => $room->key]);
        $room->delete();
        $this->flash(__('rooms.manage.deleted'));
        $this->cancel();
    }

    public function moveRoom(int $id, int $direction): void
    {
        $this->guard();
        $rooms = Room::orderBy('area_id')->orderBy('sort_order')->orderBy('id')->get();
        $room = $rooms->firstWhere('id', $id);
        $siblings = $rooms->where('area_id', $room?->area_id)->values();
        $i = $siblings->search(fn ($r) => $r->id === $id);
        $swap = $i === false ? null : $siblings[$i + ($direction < 0 ? -1 : 1)] ?? null;
        if ($room && $swap) {
            [$a, $b] = [$room->sort_order, $swap->sort_order];
            $room->update(['sort_order' => $a === $b ? $b + 1 : $b]);
            $swap->update(['sort_order' => $a]);
        }
    }

    /** A new secret: the wall display links handed out before stop working. */
    public function regenerateLink(int $id): void
    {
        $this->guard();
        $room = Room::findOrFail($id);
        $room->regenerateDisplaySecret();
        Audit::log('room.display_link_regenerated', $room, ['key' => $room->key]);
        $this->flash(__('rooms.manage.link_regenerated'));
    }

    // ── Areas ──────────────────────────────────────────────────────────────────────────

    public function newArea(): void
    {
        $this->guard();
        $this->cancel();
        $this->editing = 'area';
        $this->f = ['name_el' => '', 'name_en' => ''];
    }

    public function editArea(int $id): void
    {
        $this->guard();
        $area = RoomArea::findOrFail($id);
        $this->cancel();
        $this->editing = 'area';
        $this->editId = $area->id;
        $this->f = ['name_el' => $area->name['el'] ?? '', 'name_en' => $area->name['en'] ?? ''];
    }

    public function saveArea(): void
    {
        $this->guard();
        $f = $this->validate(['f.name_el' => 'nullable|string|max:120', 'f.name_en' => 'nullable|string|max:120'])['f'];
        $name = $this->names($f['name_el'] ?? '', $f['name_en'] ?? '');
        if (! $name) {
            $this->addError('f.name_en', __('rooms.manage.name_required'));

            return;
        }
        $area = $this->editId ? RoomArea::findOrFail($this->editId) : new RoomArea(['key' => $this->uniqueKey(RoomArea::class, $f['name_en'] ?: $f['name_el']), 'sort_order' => (int) RoomArea::max('sort_order') + 1]);
        $isNew = ! $area->exists;
        $area->name = $name;
        $area->save();
        Audit::log($isNew ? 'room_area.created' : 'room_area.updated', $area, ['key' => $area->key]);
        $this->flash(__('rooms.manage.saved'));
        $this->cancel();
    }

    public function deleteArea(int $id): void
    {
        $this->guard();
        $area = RoomArea::findOrFail($id);
        if (Room::where('area_id', $id)->exists()) {
            $this->error = __('rooms.manage.area_has_rooms');

            return;
        }
        Audit::log('room_area.deleted', $area, ['key' => $area->key]);
        $area->delete();
        $this->flash(__('rooms.manage.deleted'));
    }

    // ── Booking types ──────────────────────────────────────────────────────────────────

    public function newType(): void
    {
        $this->guard();
        $this->cancel();
        $this->editing = 'type';
        $this->f = ['name_el' => '', 'name_en' => '', 'color' => '#96CC66', 'is_external' => false];
    }

    public function editType(int $id): void
    {
        $this->guard();
        $type = BookingType::findOrFail($id);
        $this->cancel();
        $this->editing = 'type';
        $this->editId = $type->id;
        $this->f = ['name_el' => $type->name['el'] ?? '', 'name_en' => $type->name['en'] ?? '', 'color' => $type->color, 'is_external' => $type->is_external];
    }

    public function saveType(): void
    {
        $this->guard();
        $f = $this->validate([
            'f.name_el' => 'nullable|string|max:60', 'f.name_en' => 'nullable|string|max:60', 'f.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'f.is_external' => 'boolean',
        ])['f'];
        $name = $this->names($f['name_el'] ?? '', $f['name_en'] ?? '');
        if (! $name) {
            $this->addError('f.name_en', __('rooms.manage.name_required'));

            return;
        }
        $type = $this->editId ? BookingType::findOrFail($this->editId) : new BookingType(['key' => $this->uniqueKey(BookingType::class, $f['name_en'] ?: $f['name_el']), 'sort_order' => (int) BookingType::max('sort_order') + 1]);
        $isNew = ! $type->exists;
        $type->fill(['name' => $name, 'color' => strtoupper($f['color']), 'is_external' => (bool) $f['is_external']])->save();
        Audit::log($isNew ? 'booking_type.created' : 'booking_type.updated', $type, ['key' => $type->key]);
        $this->flash(__('rooms.manage.saved'));
        $this->cancel();
    }

    public function deleteType(int $id): void
    {
        $this->guard();
        $type = BookingType::findOrFail($id);
        if (Booking::where('type_id', $id)->exists()) {
            $this->error = __('rooms.manage.type_in_use');

            return;
        }
        if (BookingType::count() <= 1) {
            $this->error = __('rooms.manage.type_last');

            return;
        }
        Audit::log('booking_type.deleted', $type, ['key' => $type->key]);
        $type->delete();
        $this->flash(__('rooms.manage.deleted'));
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    /** @return array<string, string> only the languages that were filled in */
    private function names(string $el, string $en): array
    {
        return array_filter(['el' => trim($el), 'en' => trim($en)], fn ($v) => $v !== '');
    }

    /** A short, unique, URL-safe key for a new record (never shown to people; packs match on it). */
    private function uniqueKey(string $model, string $name): string
    {
        $base = Str::slug(Str::ascii($name)) ?: 'item';
        $key = $base;
        for ($i = 2; $model::where('key', $key)->exists(); $i++) {
            $key = $base.'-'.$i;
        }

        return $key;
    }

    private function flash(string $text): void
    {
        $this->dispatch('toast', text: $text);
    }

    /** @return array<string, string> */
    private function labels(): array
    {
        return [
            'f.capacity' => __('rooms.fields.capacity'), 'f.open_time' => __('rooms.manage.open'), 'f.close_time' => __('rooms.manage.close'), 'f.admin_email' => __('rooms.fields.admin_email'),
            'f.slot_minutes' => __('rooms.manage.slot'), 'f.max_duration_minutes' => __('rooms.manage.max_duration'), 'f.min_notice_minutes' => __('rooms.manage.min_notice'), 'f.max_advance_days' => __('rooms.manage.max_advance'), 'f.checkin_minutes' => __('rooms.manage.checkin'),
        ];
    }

    public function render()
    {
        $this->guard();

        return view('livewire.rooms.manage', [
            'areas' => RoomArea::with(['rooms.blockedTypes', 'rooms.department'])->orderBy('sort_order')->orderBy('id')->get(),
            'types' => BookingType::orderBy('sort_order')->orderBy('id')->get(),
            'departments' => Department::orderBy('sort_order')->get(),
            'editedRoom' => $this->editing === 'room' && $this->editId ? Room::find($this->editId) : null,
            'bookingCounts' => Booking::query()->selectRaw('type_id, count(*) as n')->groupBy('type_id')->pluck('n', 'type_id'),
        ])->title(__('rooms.nav.manage'));
    }
}
