<?php

namespace Tests\Feature;

use App\Livewire\Admin\Announcements as AdminPage;
use App\Livewire\Announcements\Banner;
use App\Models\Announcement;
use App\Models\Department;
use App\Models\User;
use App\Notifications\AnnouncementPosted;
use App\Services\Announcements\Banners;
use App\Services\Health\SchedulerHealth;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\PersonalData;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Announcements: a notice under the header for everybody or some departments, closable, optionally told by the bell. */
class AnnouncementsTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms(); // Monday 14 December 2026, 09:00 in Athens
    }

    private function person(string $dept = 'logistics', array $attrs = []): User
    {
        $u = $this->makeUser(['employee'], array_merge(['locale' => 'en'], $attrs));
        $u->departments()->attach(Department::where('key', $dept)->firstOrFail());

        return $u;
    }

    private function notice(array $over = []): Announcement
    {
        return Announcement::create($over + ['title' => ['en' => 'Office closed on Friday', 'el' => 'Το γραφείο κλείνει την Παρασκευή'], 'level' => 'info', 'audience' => 'all', 'dismissible' => true]);
    }

    private function seen(User $user): array
    {
        return app(Banners::class)->for($user)->pluck('id')->all();
    }

    // ── Who sees what ─────────────────────────────────────────────────────────────────

    public function test_everybody_sees_a_live_notice_and_only_while_it_is_on(): void
    {
        $person = $this->person();
        $on = $this->notice();
        $soon = $this->notice(['starts_at' => now()->addDay()]);
        $over = $this->notice(['starts_at' => now()->subDays(3), 'ends_at' => now()->subDay()]);
        $current = $this->notice(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);

        $this->assertEqualsCanonicalizing([$on->id, $current->id], $this->seen($person));
        $this->travel(2)->days();
        $this->assertSame([$on->id, $soon->id], collect($this->seen($person))->sort()->values()->all());
        $this->assertNotContains($over->id, $this->seen($person));
    }

    public function test_a_notice_for_departments_reaches_only_those_departments(): void
    {
        $logistics = $this->person('logistics');
        $quality = $this->person('quality');
        $nobody = $this->makeUser(['employee']);
        $a = $this->notice(['audience' => 'departments']);
        $a->departments()->attach(Department::where('key', 'logistics')->firstOrFail());

        $this->assertSame([$a->id], $this->seen($logistics));
        $this->assertSame([], $this->seen($quality));
        $this->assertSame([], $this->seen($nobody));
    }

    public function test_the_most_urgent_comes_first_and_only_three_are_shown(): void
    {
        $person = $this->person();
        $info = $this->notice(['level' => 'info']);
        $warning = $this->notice(['level' => 'warning']);
        $urgent = $this->notice(['level' => 'urgent']);
        $this->notice(['level' => 'info']);
        $this->notice(['level' => 'info']);

        $this->assertSame([$urgent->id, $warning->id], array_slice($this->seen($person), 0, 2));
        $this->assertContains($info->id, $this->seen($person));

        Livewire::actingAs($person)->test(Banner::class)->assertSee('2 more notices')->assertSeeInOrder(['Office closed on Friday']);
    }

    public function test_a_banner_is_shown_on_every_page_to_signed_in_people_in_their_language(): void
    {
        $this->notice();
        $this->actingAs($this->person())->get('/')->assertOk()->assertSee('Office closed on Friday');
        $this->actingAs($this->person('logistics', ['locale' => 'el']))->get('/rooms')->assertSee('Το γραφείο κλείνει την Παρασκευή');

        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee('Office closed on Friday'); // visitors who are not signed in see no internal notices
    }

    // ── Closing ───────────────────────────────────────────────────────────────────────

    public function test_closing_a_banner_keeps_it_closed_for_that_person_only(): void
    {
        $me = $this->person();
        $other = $this->person();
        $a = $this->notice();

        Livewire::actingAs($me)->test(Banner::class)->assertSee('Office closed on Friday')->call('dismiss', $a->id)->assertDontSee('Office closed on Friday');
        $this->assertSame([], $this->seen($me));
        $this->assertSame([$a->id], $this->seen($other));
    }

    public function test_a_banner_that_cannot_be_closed_stays(): void
    {
        $me = $this->person();
        $a = $this->notice(['level' => 'urgent', 'dismissible' => false]);

        Livewire::actingAs($me)->test(Banner::class)->assertDontSee('Close this notice')->call('dismiss', $a->id)->assertSee('Office closed on Friday');
        $this->assertSame([$a->id], $this->seen($me));
        $this->assertSame(0, DB::table('announcement_dismissals')->count());
    }

    // ── The bell ──────────────────────────────────────────────────────────────────────

    public function test_a_notice_that_asked_for_the_bell_tells_its_people_once(): void
    {
        $logistics = $this->person('logistics');
        $quality = $this->person('quality');
        $a = $this->notice(['audience' => 'departments', 'notify' => true, 'link_url' => '/rooms']);
        $a->departments()->attach(Department::where('key', 'logistics')->firstOrFail());
        $later = $this->notice(['notify' => true, 'starts_at' => now()->addDay()]);

        $this->artisan('announcements:publish')->expectsOutputToContain('Told')->assertSuccessful();

        $note = $logistics->notifications()->firstOrFail();
        $this->assertSame(['announcement', 'Office closed on Friday', '/rooms'], [$note->data['kind'], $note->data['title'], $note->data['url']]);
        $this->assertSame(0, $quality->notifications()->count());
        $this->assertNotNull($a->fresh()->notified_at);
        $this->assertNull($later->fresh()->notified_at, 'not before it starts');

        $this->artisan('announcements:publish')->assertSuccessful();
        $this->assertSame(1, $logistics->notifications()->count(), 'once');
        $this->assertInstanceOf(AnnouncementPosted::class, new AnnouncementPosted($a));
    }

    // ── The admin page ────────────────────────────────────────────────────────────────

    public function test_only_people_who_may_manage_announcements_open_the_page(): void
    {
        $this->actingAs($this->person())->get('/admin/announcements')->assertForbidden();
        $this->actingAs($this->makeUser(['admin'], ['locale' => 'en']))->get('/admin/announcements')->assertOk()->assertSee('Announcements')->assertSee('New announcement');
    }

    public function test_an_administrator_writes_changes_ends_and_deletes_an_announcement(): void
    {
        $admin = $this->makeUser(['admin'], ['locale' => 'en']);
        $page = Livewire::actingAs($admin)->test(AdminPage::class);

        $page->call('create')->set('title.en', 'VPN maintenance tonight')->set('title.el', '')->set('body.en', 'From 22:00 to 23:00.')->set('level', 'warning')
            ->set('starts', '2026-12-14T08:00')->set('ends', '2026-12-14T23:30')->set('link', '/rooms')->set('notify', true)->call('save')->assertHasNoErrors();

        $a = Announcement::firstOrFail();
        $this->assertSame(['en' => 'VPN maintenance tonight'], $a->title);
        $this->assertSame(['en' => 'From 22:00 to 23:00.'], $a->body);
        $this->assertSame('06:00', $a->starts_at->format('H:i'), 'typed in company time (Athens), stored in UTC');
        $this->assertSame('/rooms', $a->link_url);
        $this->assertDatabaseHas('audit_logs', ['action' => 'announcement.created']);
        $this->assertStringNotContainsString('VPN', (string) DB::table('audit_logs')->where('action', 'announcement.created')->value('metadata'), 'no text in the audit trail');

        $page->call('edit', $a->id)->assertSet('title.en', 'VPN maintenance tonight')->assertSet('starts', '2026-12-14T08:00')->set('level', 'urgent')->call('save');
        $this->assertSame('urgent', $a->fresh()->level);

        $page->call('endNow', $a->id);
        $this->assertTrue($a->fresh()->ends_at->lessThanOrEqualTo(now()));
        $page->call('remove', $a->id);
        $this->assertSame(0, Announcement::count());
    }

    public function test_the_form_refuses_what_makes_no_sense(): void
    {
        $page = Livewire::actingAs($this->makeUser(['admin'], ['locale' => 'en']))->test(AdminPage::class)->call('create');

        $page->call('save')->assertHasErrors('title.el');
        $page->set('title.en', 'Hello')->set('audience', 'departments')->call('save')->assertHasErrors('departmentIds');
        $page->set('audience', 'all')->set('link', 'javascript:alert(1)')->call('save')->assertHasErrors('link');
        $page->set('link', '//evil.example/x')->call('save')->assertHasErrors('link');
        $page->set('link', '')->set('starts', '2026-12-15T10:00')->set('ends', '2026-12-15T09:00')->call('save')->assertHasErrors('ends');
        $this->assertSame(0, Announcement::count());

        $page->set('starts', '')->set('ends', '')->set('link', 'https://example.com/page')->call('save')->assertHasNoErrors();
        $this->assertSame('https://example.com/page', Announcement::firstOrFail()->link_url);
    }

    // ── Privacy and the scheduler ─────────────────────────────────────────────────────

    public function test_what_a_person_closed_is_in_their_data_and_goes_when_they_are_anonymised(): void
    {
        $me = $this->person();
        $a = $this->notice();
        app(Banners::class)->dismiss($me, $a);

        $data = app(PersonalData::class)->for($me);
        $this->assertSame(['Office closed on Friday'], array_column($data['announcements_you_closed'], 'title'));

        $me->update(['is_active' => false]);
        app(Anonymiser::class)->anonymise($me->fresh());
        $this->assertSame(0, DB::table('announcement_dismissals')->where('user_id', $me->id)->count());
    }

    public function test_old_announcements_are_cleaned_up_with_their_closings(): void
    {
        $me = $this->person();
        $old = $this->notice(['starts_at' => now()->subDays(200), 'ends_at' => now()->subDays(150)]);
        $recent = $this->notice(['starts_at' => now()->subDays(10), 'ends_at' => now()->subDays(5)]);
        $open = $this->notice();
        DB::table('announcement_dismissals')->insert(['announcement_id' => $old->id, 'user_id' => $me->id, 'dismissed_at' => now()]);

        $this->artisan('privacy:prune')->assertSuccessful();

        $this->assertNull(Announcement::find($old->id));
        $this->assertNotNull(Announcement::find($recent->id));
        $this->assertNotNull(Announcement::find($open->id), 'one without an end is never thrown away');
        $this->assertSame(0, DB::table('announcement_dismissals')->count());
    }

    public function test_the_job_is_scheduled_and_on_the_health_page(): void
    {
        $this->assertNotNull(collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'announcements:publish')));
        $this->assertArrayHasKey('announcements:publish', SchedulerHealth::TASKS);
    }
}
