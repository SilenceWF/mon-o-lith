<?php

namespace Tests\Feature;

use App\Livewire\Onboarding\Index as OnboardingPage;
use App\Models\Booking;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Notifications\Digest;
use App\Services\Notifications\Preferences;
use App\Services\Presence\Presence;
use App\Services\QuickActions\QuickActions;
use App\Services\Rooms\Bookings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

/** 0.1.11: ⌘K for the newer parts of the Hub. Today: Monday 14 December 2026, 09:00 in Athens. */
class QuickActionsNewTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms();
        app()->setLocale('en');
    }

    private function me(array $roles = ['employee']): User
    {
        return $this->makeUser($roles, ['locale' => 'en', 'name' => 'Nina']);
    }

    private function quick(): QuickActions
    {
        return app(QuickActions::class);
    }

    private function ids(User $user, string $line): array
    {
        return array_column($this->quick()->suggest($user, $line), 'id');
    }

    private function run_(User $user, string $line): array
    {
        $actions = $this->quick()->suggest($user, $line);
        $this->assertNotEmpty($actions, $line);

        return $this->quick()->run($user, $line, $actions[0]['id']);
    }

    public function test_where_you_work_today_and_on_other_days_in_both_languages(): void
    {
        $me = $this->me();
        foreach (['office' => '2026-12-14:office', 'remote tomorrow' => '2026-12-15:remote', 'in the office friday' => '2026-12-18:office', 'wfh' => '2026-12-14:remote', 'γραφείο αύριο' => '2026-12-15:office', 'τηλεργασία' => '2026-12-14:remote', 'εκτός την παρασκευή' => '2026-12-18:away'] as $line => $expected) {
            [$date, $status] = explode(':', $expected);
            $this->assertSame(["where:$status:$date"], $this->ids($me, $line), $line);
        }

        $result = $this->run_($me, 'remote tomorrow');
        $this->assertStringContainsString('Remote', $result['message']);
        $this->assertSame(['2026-12-15' => 'remote'], app(Presence::class)->plan($me));
    }

    public function test_a_sentence_that_merely_starts_that_way_is_just_a_search(): void
    {
        $me = $this->me();

        foreach (['office chair', 'away game tickets', 'remote control', 'office 2027', 'office at 10:00'] as $line) {
            $this->assertSame([], array_filter($this->ids($me, $line), fn ($id) => str_starts_with($id, 'where:')), $line);
        }
        $this->assertSame([], $this->ids($this->makeUser([]), 'office'), 'only for people who take part');
    }

    public function test_who_is_in_and_other_places_to_go(): void
    {
        $me = $this->me();

        $this->assertSame(route('people.index', ['where' => 'office']), $this->quick()->suggest($me, "who's in the office")[0]['url']);
        $this->assertSame(route('presence.index'), $this->quick()->suggest($me, 'where i work')[0]['url']);
        $this->assertSame(route('notifications.settings'), $this->quick()->suggest($me, 'notification settings')[0]['url']);
        $this->assertSame([], $this->ids($me, 'new starter'), 'only people who run onboarding');
        $this->assertSame(route('onboarding.index', ['start' => 1]), $this->quick()->suggest($this->me(['hr']), 'new starter')[0]['url']);
    }

    public function test_the_new_starter_link_opens_the_form(): void
    {
        Livewire::withQueryParams(['start' => 1])->actingAs($this->me(['hr']))->test(OnboardingPage::class)->assertSet('starting', true);
        Livewire::withQueryParams(['start' => 1])->actingAs($this->me())->test(OnboardingPage::class)->assertSet('starting', false);
    }

    public function test_pausing_and_resuming_the_phone(): void
    {
        $me = $this->me();
        $this->assertSame([], $this->ids($me, 'resume'), 'nothing to resume');

        $this->assertSame(['pause:1h'], $this->ids($me, 'pause'));
        $this->assertSame(['pause:4h'], $this->ids($me, 'mute 4h'));
        $this->assertSame(['pause:morning'], $this->ids($me, 'pause phone until tomorrow morning'));
        $this->assertSame(['pause:1h'], $this->ids($me, 'παύση'));

        $this->run_($me, 'pause 4h');
        $this->assertNotNull(app(Preferences::class)->pausedUntil($me->fresh()));
        $this->run_($me->fresh(), 'resume');
        $this->assertNull(app(Preferences::class)->pausedUntil($me->fresh()));
    }

    public function test_the_daily_summary_can_be_switched_from_the_box(): void
    {
        $me = $this->me();
        $this->run_($me, 'daily summary on');
        $this->assertTrue(app(Digest::class)->settings($me->fresh())['on']);
        $this->run_($me->fresh(), 'digest off');
        $this->assertFalse(app(Digest::class)->settings($me->fresh())['on']);
    }

    public function test_checking_in_to_a_room_from_the_box(): void
    {
        $me = $this->me();
        $room = $this->room('room-2a');
        $room->update(['checkin_minutes' => 15]);
        $booking = app(Bookings::class)->create($me, $this->input($room, ['date' => '2026-12-14', 'start' => '10:00', 'end' => '11:00']))->first();
        $this->assertSame([], $this->ids($me, "i'm here"), 'too early');

        $this->travelTo(Carbon::parse('2026-12-14 07:55:00', 'UTC'));
        $this->assertSame(["checkin:{$booking->id}"], $this->ids($me, "i'm here"));
        $result = $this->run_($me, 'check in room');

        $this->assertNotNull(Booking::find($booking->id)->checked_in_at);
        $this->assertStringContainsString('Checked in', $result['message']);
        $this->assertSame([], $this->ids($me, 'checkin'), 'nothing left to check in to');
    }

    public function test_the_asset_return_phrase_still_means_returning_an_item(): void
    {
        $this->assertContains('return', $this->ids($this->me(), 'check in laptop'));
    }

    public function test_a_visitor_for_several_days_from_one_line(): void
    {
        $me = $this->me();
        $action = $this->quick()->suggest($me, 'expect visitor Carl Contractor from Cables tomorrow until friday')[0];
        $this->assertStringContainsString('–', $action['hint']);

        $this->quick()->run($me, 'expect visitor Carl Contractor from Cables tomorrow until friday', 'visitor');

        $this->assertSame(['2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18'], Visitor::orderBy('expected_on')->get()->map(fn ($v) => $v->expected_on->format('Y-m-d'))->all());
    }

    public function test_the_browser_is_told_which_lines_to_ask_about(): void
    {
        $triggers = $this->quick()->triggers();

        foreach (['office', 'who is in', 'pause', 'resume', 'checkin', 'new starter'] as $line) {
            $this->assertContains($line, $triggers['exact']);
        }
        $this->assertContains('office', $triggers['words']);
    }

    public function test_running_something_that_is_no_longer_offered_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->quick()->run($this->me(), 'office', 'where:remote:2026-12-14');
    }
}
