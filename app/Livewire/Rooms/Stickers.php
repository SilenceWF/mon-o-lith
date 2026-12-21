<?php

namespace App\Livewire\Rooms;

use App\Models\Room;
use App\Services\Assets\Qr;
use Livewire\Component;

/** Door stickers: one QR code per room, printed from the browser, stuck next to the door. Scanning opens the Door page. */
class Stickers extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->user()?->can('rooms.manage'), 403);
    }

    /** A new code: the stickers printed so far stop working (for when one was photographed and shared, say). */
    public function rotate(int $roomId): void
    {
        abort_unless(auth()->user()?->can('rooms.manage'), 403);
        Room::active()->findOrFail($roomId)->rotateDoorToken();
        $this->dispatch('toast', text: __('rooms.checkin.stickers.rotated'));
    }

    public function render(Qr $qr)
    {
        abort_unless(auth()->user()?->can('rooms.manage'), 403);
        $rooms = Room::active()->with('area')->orderBy('area_id')->orderBy('sort_order')->get();

        return view('livewire.rooms.stickers', [
            'rooms' => $rooms, 'qrReady' => $qr->available(),
            'stickers' => $qr->available() ? $rooms->map(fn (Room $r) => ['room' => $r, 'svg' => $qr->svg($r->doorUrl(), 280, __('rooms.checkin.stickers.qr_alt', ['room' => $r->label()]))]) : collect(),
        ])->title(__('rooms.checkin.stickers.title'));
    }
}
