<?php

namespace Tests\Feature;

use App\Livewire\People\Index as People;
use App\Livewire\Presence\Plan;
use App\Livewire\Presence\TodayWidget;
use App\Models\AuditLog;
use App\Models\Presence as Row;
use App\Models\Role;
use App\Models\User;
use App\Services\Health\SchedulerHealth;
use App\Services\Presence\Presence;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\PersonalData;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** 0.1.8: "where I work" is said by each person themselves, for today and two weeks ahead, and is gone after the day. Today: Monday 14 December 2026. */
class PresenceTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms();
        app()->setLocale('en');
    }

    private function person(string $name = 'Pia Person', array $roles = ['employee']): User
    {
        return $this->makeUser($roles, ['locale' => 'en', 'name' => $name]);
    }

    private function service(): Presence
    {
        return app(Presence::class);
    }

    // ── Saying where you are ──────────────────────────────────────────────────────────

    public function test_a_person_says_where_they_work_today_and_up_to_two_weeks_ahead(): void
    {
        $me = $this->person();
        $this->service()->set($me, '2026-12-14', 'office');
        $this->service()->set($me, '2026-12-27', 'remote'); // the last day: today + 13

        $this->assertSame(['2026-12-14' => 'office', '2026-12-27' => 'remote'], $this->service()->plan($me));
        $this->assertCount(14, $this->service()->days());
        $this->assertSame('2026-12-14', $this->service()->days()[0]);
        $this->assertSame('2026-12-27', $this->service()->days()[13]);
    }

    public function test_one_answer_per_day_and_it_can_be_changed_or_taken_back(): void
    {
        $me = $this->person();
        $this->service()->set($me, '2026-12-15', 'office');
        $this->service()->set($me, '2026-12-15', 'away');
        $this->assertSame(1, Row::count());
        $this->assertSame(['2026-12-15' => 'away'], $this->service()->plan($me));

        $this->service()->set($me, '2026-12-15', null);
        $this->assertSame(0, Row::count());
    }

    public function test_pressing_the_same_answer_again_takes_it_back(): void
    {
        $me = $this->person();

        $this->assertSame('remote', $this->service()->toggle($me, '2026-12-14', 'remote'));
        $this->assertNull($this->service()->toggle($me, '2026-12-14', 'remote'));
        $this->assertSame([], $this->service()->plan($me));
    }

    public function test_days_that_have_passed_or_are_too_far_ahead_are_refused(): void
    {
        $me = $this->person();
        foreach (['2026-12-13', '2026-12-28', 'tomorrow', '2026-02-30', ''] as $day) {
            try {
                $this->service()->set($me, $day, 'office');
                $this->fail("Expected a refusal for [$day]");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('day', $e->errors(), $day);
            }
        }
        $this->expectException(ValidationException::class);
        $this->service()->set($me, '2026-12-14', 'on the moon');
    }

    public function test_nothing_is_written_to_the_audit_trail_because_that_would_be_a_history_of_whereabouts(): void
    {
        $me = $this->person();
        $before = AuditLog::count();

        $this->service()->set($me, '2026-12-14', 'office');
        $this->service()->set($me, '2026-12-14', null);

        $this->assertSame($before, AuditLog::count());
    }

    public function test_only_people_who_take_part_can_say_anything(): void
    {
        $nobody = $this->makeUser([], ['locale' => 'en']);

        $this->assertFalse($nobody->can('presence.use'));
        $this->get('/presence')->assertRedirect('/login');
        $this->actingAs($nobody)->get('/presence')->assertForbidden();
        $this->actingAs($this->person())->get('/presence')->assertOk()->assertSee('Where I work')->assertSee('Only you can set it');
        $this->expectException(HttpException::class);
        $this->service()->set($nobody, '2026-12-14', 'office');
    }

    public function test_employees_managers_and_auditors_take_part_by_default(): void
    {
        foreach (['employee', 'manager', 'auditor', 'admin'] as $role) {
            $this->assertTrue($this->makeUser([$role])->can('presence.use'), $role);
        }
    }

    // ── The screens ───────────────────────────────────────────────────────────────────

    public function test_the_plan_page_lists_the_next_fourteen_days_and_saves_each_answer(): void
    {
        $me = $this->person();
        $page = Livewire::actingAs($me)->test(Plan::class)->assertSee('Today')->assertSee('Monday 14 December')->assertSee('Sunday 27 December')->assertDontSee('Monday 28 December');

        $page->call('choose', '2026-12-16', 'office')->call('choose', '2026-12-17', 'remote');
        $this->assertSame(['2026-12-16' => 'office', '2026-12-17' => 'remote'], $this->service()->plan($me));
        $page->assertSee('Take back all my answers');

        $page->call('choose', '2026-12-16', 'office'); // again: back
        $this->assertSame(['2026-12-17' => 'remote'], $this->service()->plan($me));

        $page->call('clearAll');
        $this->assertSame([], $this->service()->plan($me));
    }

    public function test_the_page_changes_only_my_own_answers(): void
    {
        $me = $this->person();
        $other = $this->person('Olga Other');
        $this->service()->set($other, '2026-12-14', 'office');

        Livewire::actingAs($me)->test(Plan::class)->call('choose', '2026-12-14', 'remote')->call('clearAll');

        $this->assertSame(['2026-12-14' => 'office'], $this->service()->plan($other), 'nobody can set or take back somebody else\'s');
    }

    public function test_the_home_widget_sets_today_and_counts_colleagues_in_the_office(): void
    {
        $me = $this->person();
        $this->service()->set($this->person('Ann A'), '2026-12-14', 'office');
        $this->service()->set($this->person('Bob B'), '2026-12-14', 'office');
        $this->service()->set($this->person('Cy C'), '2026-12-14', 'remote');
        $this->service()->set($this->person('Dee D'), '2026-12-15', 'office'); // tomorrow: not today
        $gone = $this->person('Eve E');
        $this->service()->set($gone, '2026-12-14', 'office');
        $gone->update(['is_active' => false]);

        $widget = Livewire::actingAs($me)->test(TodayWidget::class)->assertSee('Where are you today?')->assertSee('2 colleagues said they are in the office today');
        $widget->call('choose', 'office')->assertSee('3 colleagues said they are in the office today')->assertSee('See who');
        $this->assertSame('office', $this->service()->plan($me)['2026-12-14']);
        $widget->call('choose', 'office');
        $this->assertArrayNotHasKey('2026-12-14', $this->service()->plan($me));
    }

    public function test_the_widget_is_empty_for_somebody_who_does_not_take_part(): void
    {
        Livewire::actingAs($this->makeUser([], ['locale' => 'en']))->test(TodayWidget::class)->assertDontSee('Where are you today?');
    }

    public function test_the_colleagues_page_shows_what_people_said_and_never_guesses_for_the_others(): void
    {
        $me = $this->person();
        $in = $this->person('Ann Inoffice');
        $out = $this->person('Rita Remote');
        $silent = $this->person('Sam Silent');
        $this->service()->set($in, '2026-12-14', 'office');
        $this->service()->set($out, '2026-12-14', 'remote');
        $this->service()->set($silent, '2026-12-15', 'office'); // tomorrow only

        $page = Livewire::actingAs($me)->test(People::class)->assertSee('Ann Inoffice')->assertSee('In the office')->assertSee('Rita Remote')->assertSee('Remote')->assertSee('Sam Silent');
        $html = $page->html();
        $this->assertSame(1, substr_count($html, 'In the office</span>'));
        $this->assertStringNotContainsString('Absent', $html);
        $this->assertStringNotContainsString('Away</span>', $html);

        $page->set('where', 'office')->assertSee('Ann Inoffice')->assertDontSee('Rita Remote')->assertDontSee('Sam Silent');
        $page->set('where', 'remote')->assertSee('Rita Remote')->assertDontSee('Ann Inoffice');
        $page->set('where', 'away')->assertSee('Nobody matches that.');
        $page->set('where', 'rubbish')->assertSee('Sam Silent'); // an unknown value filters nothing
    }

    public function test_somebody_outside_the_feature_sees_none_of_it_on_the_colleagues_page(): void
    {
        $in = $this->person('Ann Inoffice');
        $this->service()->set($in, '2026-12-14', 'office');
        $viewer = $this->makeUser([], ['locale' => 'en']);
        $role = Role::create(['key' => 'browser', 'name' => ['en' => 'Browser']]);
        $role->setPermissions(['directory.browse']);
        $viewer->assignRole($role);

        $page = Livewire::actingAs($viewer->fresh())->test(People::class)->assertSee('Ann Inoffice')->assertDontSee('In the office')->assertDontSee('Where today');
        $page->set('where', 'office')->assertSee('Ann Inoffice'); // the filter does nothing without the feature
    }

    // ── Gone after the day, gone with the person ──────────────────────────────────────

    public function test_days_that_have_passed_are_deleted_overnight_and_nothing_else(): void
    {
        $me = $this->person();
        $this->service()->set($me, '2026-12-14', 'office');
        $this->service()->set($me, '2026-12-16', 'remote');
        $this->travelTo(now()->addDays(2)); // Wednesday 16th, 09:00

        $this->assertSame(['2026-12-16' => 'remote'], $this->service()->plan($me), 'yesterday is not shown even before it is deleted');
        $this->assertSame(1, $this->service()->purge());
        Artisan::call('presence:purge');
        $this->assertSame(['2026-12-16' => 'remote'], $this->service()->plan($me));
        $this->assertSame(1, Row::count());
    }

    public function test_the_job_is_scheduled_watched_and_named(): void
    {
        $this->assertArrayHasKey('presence:purge', SchedulerHealth::TASKS);
        $this->assertStringContainsString('presence:purge', implode("\n", array_map(fn ($e) => (string) $e->command, app(Schedule::class)->events())));
        $this->assertNotSame('admin.health.tasks.presence:purge', __('admin.health.tasks.presence:purge'));
    }

    public function test_it_is_in_the_download_of_my_data_and_leaves_with_the_person(): void
    {
        $me = $this->person('Leaving Lou');
        $this->service()->set($me, '2026-12-14', 'office');
        $this->service()->set($me, '2026-12-15', 'away');

        $data = app(PersonalData::class)->for($me);
        $this->assertSame([['day' => '2026-12-14', 'status' => 'office'], ['day' => '2026-12-15', 'status' => 'away']], $data['where_you_said_you_work']);

        $me->update(['is_active' => false]);
        app(Anonymiser::class)->anonymise($me->fresh());
        $this->assertSame(0, Row::count());
    }

    public function test_it_is_listed_in_the_privacy_notice_as_something_you_choose(): void
    {
        $this->actingAs($this->person())->get('/privacy')->assertOk()->assertSee('Where you work')->assertSee('deleted overnight');
    }
}
