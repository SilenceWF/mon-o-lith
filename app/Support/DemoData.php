<?php

namespace App\Support;

use App\Models\Announcement;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\BookingType;
use App\Models\Room;
use App\Models\User;
use App\Services\Onboarding\Onboardings;
use App\Services\Presence\Presence;
use App\Services\Rooms\Bookings;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Visitors;
use Throwable;

/**
 * A little life for the fictional demo company, so that somebody who tries the Hub sees a calendar with bookings, a visitor at the
 * front desk, a banner, colleagues in the office and a new starter's checklist instead of empty pages. Everything is made through the same
 * services the Hub uses (nothing is inserted behind their back), relative to today, and only once.
 */
class DemoData
{
    public function __construct(private Settings $settings, private Bookings $bookings, private Visitors $visitors, private Presence $presence, private Onboardings $onboarding) {}

    public function seeded(): bool
    {
        return $this->settings->get('demo.seeded_at') !== null;
    }

    /** @return string[] what was made, for the person who asked */
    public function seed(): array
    {
        if ($this->seeded()) {
            return [];
        }
        $made = [];
        $people = fn (string $name) => User::where('email', $name.'@helios-foods.example')->first();
        $admin = $people('admin');
        $manager = $people('manager');
        $employee = $people('employee');
        $operator = $people('operator');
        $reception = $people('reception');
        $today = Zone::now();
        $tomorrow = $today->addDay()->format('Y-m-d');
        $dayAfter = $today->addDays(2)->format('Y-m-d');

        // Meeting rooms
        $type = BookingType::where('key', 'internal')->first() ?? BookingType::orderBy('id')->first();
        foreach ([
            [$manager, 'room-2a', 'Quality review', $tomorrow, '10:00', '11:00', 6],
            [$employee, 'room-2a', 'Logistics weekly', $tomorrow, '14:00', '15:00', 5],
            [$admin, 'boardroom', 'Quarterly planning', $dayAfter, '09:30', '11:30', 8],
        ] as [$who, $room, $title, $date, $start, $end, $attendees]) {
            $made[] = $this->safely(fn () => $who && ($roomId = Room::where('key', $room)->value('id')) && $this->bookings->create($who, [
                'room_id' => $roomId, 'title' => $title, 'date' => $date, 'start' => $start, 'end' => $end, 'type_id' => $type?->id, 'description' => null, 'attendees' => $attendees,
            ]), 'a room booking');
        }

        // A visitor today, one tomorrow, and a contractor for three days
        if ($manager && $reception) {
            $made[] = $this->safely(fn () => $this->visitors->register($manager, ['name' => 'Vera Visitor', 'company' => 'ACME Ltd', 'purpose' => 'Supplier meeting', 'expected_on' => $today->format('Y-m-d'), 'expected_time' => '15:30']), 'a visitor');
            $made[] = $this->safely(fn () => $this->visitors->register($employee ?? $manager, ['name' => 'Carl Contractor', 'company' => 'Cables Ltd', 'purpose' => 'Network cabling', 'expected_on' => $tomorrow, 'until' => $today->addDays(4)->format('Y-m-d'), 'weekdays_only' => true]), 'a contractor pass');
        }

        // A banner and a notice that is still to come
        $made[] = $this->safely(fn () => Announcement::create([
            'title' => ['en' => 'Welcome to the demo', 'el' => 'Καλώς ήρθατε στο demo'],
            'body' => ['en' => 'Helios Foods is fictional. Look around, break things, nothing here is real.', 'el' => 'Η Helios Foods είναι φανταστική. Περιηγηθείτε ελεύθερα, τίποτα εδώ δεν είναι αληθινό.'],
            'level' => 'info', 'audience' => 'all', 'dismissible' => true,
        ]), 'a banner');

        // Who is where today
        foreach ([[$manager, 'office'], [$employee, 'remote'], [$operator, 'office']] as [$who, $status]) {
            $made[] = $who ? $this->safely(fn () => $this->presence->set($who, Presence::today(), $status) ?? true, 'presence') : null;
        }

        // A laptop with somebody, so that Equipment shows who has what
        if ($employee && ($laptop = Asset::where('key', 'lt-001')->first())) {
            $made[] = $this->safely(fn () => AssetLoan::create(['asset_id' => $laptop->id, 'user_id' => $employee->id, 'recorded_by' => $admin?->id, 'taken_at' => now()->subDays(3), 'open_asset_id' => $laptop->id, 'purpose' => 'Daily work']), 'a loan');
        }

        // A new starter, three days from now
        if ($admin && $operator && $manager) {
            $made[] = $this->safely(fn () => $this->onboarding->start($admin, $operator, $today->addDays(3)->format('Y-m-d'), $manager->id), 'a new starter checklist');
        }

        $this->settings->set('demo.seeded_at', now()->toIso8601String());

        return array_values(array_filter($made));
    }

    /** One thing failing (a room that is not free at that hour, say) must not stop the rest. */
    private function safely(callable $do, string $what): ?string
    {
        try {
            return $do() ? $what : null;
        } catch (Throwable) {
            return null; // the services undo what they started themselves
        }
    }
}
