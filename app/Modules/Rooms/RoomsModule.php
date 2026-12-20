<?php

namespace App\Modules\Rooms;

use App\Livewire\Rooms\NowWidget;
use App\Models\Booking;
use App\Models\BookingSeries;
use App\Models\BookingType;
use App\Models\Room;
use App\Models\RoomArea;
use App\Modules\Module;
use App\Modules\NavItem;
use Illuminate\Console\Application as Artisan;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Livewire;

/** Meeting rooms: areas, rooms, bookings (also repeating), approvals, a wall display and a guest-safe board. */
class RoomsModule implements Module
{
    public function key(): string
    {
        return 'rooms';
    }

    public function permissions(): array
    {
        return [
            'rooms' => ['rooms.view', 'rooms.book', 'rooms.book_for_others', 'rooms.edit_any', 'rooms.approve', 'rooms.manage', 'rooms.export'],
        ];
    }

    public function defaultGrants(): array
    {
        return [
            'employee' => ['rooms.view', 'rooms.book'],
            'manager' => ['rooms.view', 'rooms.book', 'rooms.book_for_others', 'rooms.approve'],
            'auditor' => ['rooms.view', 'rooms.export'],
        ];
    }

    public function packSections(): array
    {
        return [new RoomsPackSection];
    }

    public function homeRoute(): ?string
    {
        return 'rooms.index';
    }

    public function homeWidgets(): array
    {
        return ['rooms-now'];
    }

    public function tile(): ?array
    {
        return ['name' => 'rooms.title', 'description' => 'rooms.tile', 'icon' => 'bx-calendar', 'visibility' => 'public'];
    }

    /** Visible to everyone: visitors get the free / busy board, signed-in people the calendar. */
    public function navigation(): array
    {
        return [new NavItem('rooms.index', 'rooms.title', 'bx-calendar', ['rooms.*'], order: 20)];
    }

    public function boot(): void
    {
        Relation::morphMap([
            'room' => Room::class, 'room_area' => RoomArea::class, 'booking' => Booking::class,
            'booking_series' => BookingSeries::class, 'booking_type' => BookingType::class,
        ]);
        Livewire::component('rooms-now', NowWidget::class);
        Artisan::starting(fn (Artisan $artisan) => $artisan->resolve(ExtendSeriesCommand::class));
    }
}
