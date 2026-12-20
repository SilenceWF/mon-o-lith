<?php

namespace Tests\Feature;

use App\Livewire\MyDay\Show;
use App\Models\Asset;
use App\Models\AssetDeadline;
use App\Models\Reminder;
use App\Models\Role;
use App\Models\Todo;
use App\Models\User;
use App\Services\Assets\Equipment;
use App\Services\MyDay\MyDay;
use App\Services\Rooms\Bookings;
use App\Services\Visitors\Visitors;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** "My day": my meetings, visitors, reminders, to-dos, equipment and deadlines in one list, and what waits for my decision. */
class MyDayTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms(); // Monday 14 December 2026, 09:00 in Athens
    }

    private function me(array $roles = ['employee']): User
    {
        return $this->makeUser($roles, ['locale' => 'en', 'name' => 'Daily Dan']);
    }

    private function day(User $user, string $date = '2026-12-14'): array
    {
        return app(MyDay::class)->for($user, $date);
    }

    private function titles(array $entries): array
    {
        return array_column($entries, 'title');
    }

    public function test_an_empty_day_says_so(): void
    {
        $this->actingAs($this->me())->get('/my-day')->assertOk()->assertSee('Monday 14 December')->assertSee('Nothing planned.')->assertSee('A free day so far');
    }

    public function test_the_schedule_is_in_the_order_things_happen_and_only_mine(): void
    {
        $me = $this->me();
        $other = $this->makeUser(['employee'], ['locale' => 'en']);
        $bookings = app(Bookings::class);
        $bookings->create($me, $this->input($this->room('room-0a'), ['title' => 'Planning', 'date' => '2026-12-14', 'start' => '14:00', 'end' => '15:00']));
        $bookings->create($me, $this->input($this->room('room-2a'), ['title' => 'Stand-up', 'date' => '2026-12-14', 'start' => '10:00', 'end' => '10:30']));
        $bookings->create($other, $this->input($this->room('room-0b'), ['title' => 'Not mine', 'date' => '2026-12-14', 'start' => '11:00', 'end' => '12:00']));
        $bookings->create($me, $this->input($this->room('room-2a'), ['title' => 'Tomorrow only', 'date' => '2026-12-15', 'start' => '10:00', 'end' => '11:00']));
        Reminder::create(['user_id' => $me->id, 'title' => 'Call the bank', 'remind_at' => '2026-12-14 07:30:00', 'send_email' => false]); // 09:30 Athens
        Reminder::create(['user_id' => $other->id, 'title' => 'Not my reminder', 'remind_at' => '2026-12-14 07:30:00', 'send_email' => false]);
        app(Visitors::class)->register($me, ['name' => 'Vera Visitor', 'company' => 'ACME', 'expected_on' => '2026-12-14', 'expected_time' => '11:00']);

        $schedule = $this->day($me)['schedule'];

        $this->assertSame(['09:30', '10:00', '11:00', '14:00'], array_column($schedule, 'time'));
        $this->assertSame(['Call the bank', 'Stand-up', 'Vera Visitor · ACME', 'Planning'], $this->titles($schedule));
        $this->assertSame('10:30', $schedule[1]['until']);
        $this->assertStringContainsString('Room 2nd floor 2A', $schedule[1]['detail']);
        $this->assertSame(['reminder', 'meeting', 'visitor', 'meeting'], array_column($schedule, 'kind'));
    }

    public function test_a_meeting_that_waits_for_approval_is_marked_and_the_approver_is_asked(): void
    {
        $me = $this->me();
        $approver = $this->makeUser([['manager', 'quality']], ['locale' => 'en']);
        app(Bookings::class)->create($me, $this->input($this->room('boardroom'), ['title' => 'Board prep', 'date' => '2026-12-15', 'start' => '10:00', 'end' => '11:00']));

        $entry = $this->day($me, '2026-12-15')['schedule'][0];
        $this->assertSame('warn', $entry['tone']);
        $this->assertStringContainsString('waiting for approval', $entry['detail']);

        $decisions = $this->day($approver)['decisions'];
        $this->assertSame(['Board prep'], $this->titles($decisions));
        $this->assertStringContainsString('Daily Dan', $decisions[0]['detail']);
        $this->assertSame([], $this->day($me)['decisions'], 'not mine to decide');
        $this->assertSame([], $this->day($approver, '2026-12-15')['decisions'], 'decisions are about today, not about a day');
    }

    public function test_todos_due_today_are_listed_overdue_ones_only_on_today_and_ticking_works_for_my_own(): void
    {
        $me = $this->me();
        $other = $this->makeUser(['employee'], ['locale' => 'en']);
        $due = Todo::create(['user_id' => $me->id, 'title' => 'Send the report', 'due_on' => '2026-12-14']);
        Todo::create(['user_id' => $me->id, 'title' => 'Late thing', 'due_on' => '2026-12-10']);
        Todo::create(['user_id' => $me->id, 'title' => 'Next week', 'due_on' => '2026-12-21']);
        Todo::create(['user_id' => $me->id, 'title' => 'No date']);
        Todo::create(['user_id' => $me->id, 'title' => 'Already done', 'due_on' => '2026-12-14', 'done_at' => now()]);
        $theirs = Todo::create(['user_id' => $other->id, 'title' => 'Their todo', 'due_on' => '2026-12-14']);

        $today = $this->day($me);
        $this->assertSame(['Send the report'], $this->titles($today['anytime']));
        $this->assertSame(['Late thing'], $this->titles($today['overdue']));
        $this->assertSame([], $this->day($me, '2026-12-15')['overdue'], 'overdue belongs to today only');
        $this->assertSame(['Send the report'], $this->titles($this->day($me, '2026-12-14')['anytime']));

        Livewire::actingAs($me)->test(Show::class)->assertSee('Send the report')->call('done', $due->id)->assertDontSee('Send the report');
        $this->assertNotNull($due->fresh()->done_at);
        Livewire::actingAs($me)->test(Show::class)->call('done', $theirs->id);
        $this->assertNull($theirs->fresh()->done_at, 'only my own');
    }

    public function test_equipment_due_back_and_deadlines_i_look_after(): void
    {
        $admin = $this->makeUser(['employee', 'admin'], ['locale' => 'en']);
        $panda = Asset::where('key', 'car-01')->first();
        app(Equipment::class)->take($admin, $panda, ['purpose' => 'Delivery', 'fuel' => 'full', 'return_date' => '2026-12-14', 'return_time' => '17:00']);
        AssetDeadline::where('asset_id', $panda->id)->where('kind', 'inspection')->update(['due_on' => '2026-12-14']);
        AssetDeadline::where('asset_id', Asset::where('key', 'car-02')->value('id'))->where('kind', 'insurance')->update(['due_on' => '2026-12-10']);

        $day = $this->day($admin);
        $this->assertContains('Bring back Fiat Panda', $this->titles($day['schedule']));
        $this->assertContains('Fiat Panda: Inspection (KTEO)', $this->titles($day['anytime']));
        $this->assertContains('Toyota Yaris: Insurance', $this->titles($day['overdue']));
        $this->assertNotContains('Toyota Yaris: Insurance', $this->titles($this->day($admin, '2026-12-15')['overdue']));

        $employee = $this->me();
        $this->assertSame([], array_filter($this->titles($this->day($employee)['anytime']), fn ($t) => str_contains($t, 'KTEO')), 'deadlines are for people who look after the catalogue');
    }

    public function test_people_without_the_planner_do_not_get_todos_and_other_days_are_reachable(): void
    {
        $role = Role::create(['key' => 'noplanner', 'name' => ['en' => 'No planner'], 'is_system' => false]);
        $person = $this->makeUser([], ['locale' => 'en']);
        $person->assignRole($role);
        Todo::create(['user_id' => $person->id, 'title' => 'Hidden todo', 'due_on' => '2026-12-14']);
        $this->assertSame([], $this->day($person)['anytime']);

        $me = $this->me();
        Livewire::actingAs($me)->test(Show::class)->assertSee('Monday 14 December')
            ->call('go', 'next')->assertSet('day', '2026-12-15')->assertSee('Tuesday 15 December')
            ->call('go', 'prev')->call('go', 'prev')->assertSet('day', '2026-12-13')->call('go', 'today')->assertSet('day', '');
    }

    public function test_nonsense_days_fall_back_to_today_and_guests_are_sent_to_sign_in(): void
    {
        $me = $this->me();
        $this->actingAs($me)->get('/my-day?day=banana')->assertOk()->assertSee('Monday 14 December');
        $this->get('/my-day?day=2026-02-31')->assertOk()->assertSee('Monday 14 December');
        $this->get('/my-day?day=2026-12-16')->assertOk()->assertSee('Wednesday 16 December');
        auth()->logout();
        $this->get('/my-day')->assertRedirect();
    }

    public function test_the_page_is_in_the_menu_for_signed_in_people(): void
    {
        $nav = app(Navigation::class)->grouped($this->me());
        $this->assertContains('myday', array_map(fn ($i) => $i->route, $nav['groups']['workspace']));
    }
}
