<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingType;
use App\Models\Room;
use App\Models\RoomArea;
use App\Modules\Rooms\RoomsPackSection;
use App\Packs\PackException;
use App\Packs\PackLoader;
use App\Services\Rooms\Bookings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class RoomsPackTest extends TestCase
{
    use RefreshDatabase, RoomsFixtures;

    private function problems(array $yaml, array $departments = ['quality']): array
    {
        return (new RoomsPackSection)->validate($yaml, ['departments' => $departments]);
    }

    public function test_the_demo_installs_types_areas_and_rooms_with_their_rules(): void
    {
        $this->installDemo();

        $this->assertSame(2, BookingType::count());
        $this->assertSame(1, RoomArea::count());
        $this->assertSame(4, Room::count());
        $board = $this->room('boardroom');
        $this->assertTrue($board->requires_approval);
        $this->assertSame('08:00', $board->open_time);
        $this->assertSame($this->department('quality')->id, $board->department_id);
        $this->assertSame(240, $this->room('room-0b')->max_duration_minutes);
        $this->assertSame('#6ED9C3', $this->type('external')->color);
        $this->assertTrue($this->type('external')->is_external);
        $this->assertSame(32, strlen($board->display_secret));
    }

    public function test_installing_again_updates_in_place_and_keeps_bookings_and_secrets(): void
    {
        $this->setUpRooms();
        $secret = $this->room()->display_secret;
        $booking = app(Bookings::class)->create($this->makeUser(), $this->input())->first();

        $this->installDemo();

        $this->assertSame(4, Room::count());
        $this->assertSame($secret, $this->room()->display_secret, 'links already handed out keep working');
        $this->assertSame(1, Booking::count());
        $this->assertSame($booking->id, Booking::first()->id);
    }

    public function test_problems_are_listed_in_plain_words(): void
    {
        $text = implode("\n", $this->problems([
            'booking_types' => [['key' => 'Bad Key', 'name' => 'X'], ['key' => 'ok', 'name' => 'A', 'color' => 'green']],
            'areas' => [
                ['key' => 'a', 'name' => 'A', 'rooms' => [
                    ['key' => 'r1', 'name' => 'R1', 'capacity' => 0, 'hours' => ['open' => '19:00', 'close' => '07:00'], 'slot_minutes' => 7, 'department' => 'nowhere',
                        'admin_email' => 'nope', 'blocked_types' => ['ghost'], 'max_duration_minutes' => 0, 'equipment' => [1], 'color' => 'red'],
                    ['key' => 'r1', 'name' => 'Again'],
                ]],
                ['key' => 'a', 'name' => 'Dup'],
            ],
        ]));

        foreach (["'key' is required", 'color must be', 'capacity must be', 'hours.open must be earlier', 'slot_minutes must be one of', "unknown department 'nowhere'",
            'admin_email is not a valid', "blocked type 'ghost'", 'max_duration_minutes', 'equipment must be', "duplicate room key 'r1'", "duplicate key 'a'"] as $needle) {
            $this->assertStringContainsString($needle, $text, $needle);
        }
        $this->assertSame([], $this->problems(['areas' => [['key' => 'a', 'name' => 'A', 'rooms' => [['key' => 'r', 'name' => 'R', 'department' => 'quality', 'hours' => ['open' => '08:00', 'close' => '17:30']]]]]]));
        $this->assertNotEmpty($this->problems([]));
    }

    public function test_a_pack_with_a_bad_rooms_file_is_refused_as_a_whole(): void
    {
        $dir = sys_get_temp_dir().'/pack-rooms-'.bin2hex(random_bytes(3));
        File::copyDirectory(base_path('packs/demo'), $dir);
        file_put_contents($dir.'/rooms.yaml', "areas:\n  - { key: a, name: A, rooms: [{ key: r, name: R, capacity: -3 }] }\n");

        $this->expectException(PackException::class);
        app(PackLoader::class)->read($dir);
    }

    public function test_blocked_types_are_installed_and_refused_by_the_room(): void
    {
        $dir = sys_get_temp_dir().'/pack-rooms-'.bin2hex(random_bytes(3));
        File::copyDirectory(base_path('packs/demo'), $dir);
        file_put_contents($dir.'/rooms.yaml', file_get_contents($dir.'/rooms.yaml')."\n");
        $yaml = file_get_contents($dir.'/rooms.yaml');
        file_put_contents($dir.'/rooms.yaml', str_replace('equipment: [screen, whiteboard]', "equipment: [screen]\n        blocked_types: [external]", $yaml));

        $this->artisan('pack:install', ['path' => $dir])->assertSuccessful();

        $this->assertSame(['external'], $this->room('room-0a')->blockedTypes->pluck('key')->all());
    }

    public function test_the_skeleton_is_valid(): void
    {
        $this->artisan('pack:install', ['path' => base_path('packs/_skeleton'), '--validate-only' => true])->assertSuccessful();
    }
}
