<?php

namespace Tests\Feature;

use App\Livewire\Admin\OnboardingTemplates;
use App\Livewire\Onboarding\Index;
use App\Livewire\Onboarding\Show;
use App\Livewire\Onboarding\TodayWidget;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetLoan;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingType;
use App\Models\Department;
use App\Models\Onboarding;
use App\Models\OnboardingItem;
use App\Models\OnboardingTemplate;
use App\Models\Role;
use App\Models\Room;
use App\Models\User;
use App\Notifications\OnboardingAssigned;
use App\Packs\PackException;
use App\Packs\PackLoader;
use App\Services\Notifications\Kinds;
use App\Services\Onboarding\Onboardings;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\PersonalData;
use App\Services\Rooms\BookingException;
use App\Services\Rooms\Bookings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** 0.1.9: new-starter checklists from templates, owned by the starter, their manager or a role, linked to equipment and rooms. Today: Monday 14 December 2026. */
class OnboardingTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms();
        app()->setLocale('en');
    }

    private function svc(): Onboardings
    {
        return app(Onboardings::class);
    }

    private ?User $hr = null;

    private function hr(): User
    {
        return $this->hr ??= $this->makeUser(['hr'], ['locale' => 'en', 'name' => 'Hera HR']);
    }

    private function starter(string $department = 'warehouse', string $name = 'Nina Newstarter'): User
    {
        $user = $this->makeUser(['employee'], ['locale' => 'en', 'name' => $name]);
        $user->departments()->attach(Department::where('key', $department)->firstOrFail());

        return $user;
    }

    private function manager(): User
    {
        return $this->makeUser(['employee', 'manager'], ['locale' => 'en', 'name' => 'Max Manager']);
    }

    private function begin(?User $starter = null, string $date = '2026-12-21', ?User $manager = null): Onboarding
    {
        return $this->svc()->start($this->hr(), $starter ?? $this->starter(), $date, ($manager ?? $this->manager())->id);
    }

    private function item(Onboarding $o, string $contains): OnboardingItem
    {
        return $o->items()->get()->first(fn (OnboardingItem $i) => str_contains($i->label(), $contains)) ?? $this->fail("No step with [$contains]");
    }

    // ── Starting ──────────────────────────────────────────────────────────────────────

    public function test_a_checklist_is_made_from_the_templates_for_everybody_and_for_the_department(): void
    {
        $o = $this->begin($this->starter('warehouse'));
        $titles = $o->items->map->label()->all();

        $this->assertCount(7, $titles, '5 for everybody, 2 for the warehouse');
        $this->assertContains('Hand over a laptop', $titles);
        $this->assertContains('Safety walk-through of the warehouse', $titles);

        $quality = $this->begin($this->starter('quality', 'Quincy Quality'));
        $this->assertCount(5, $quality->items, 'no warehouse steps for somebody in Quality');
    }

    public function test_the_days_are_counted_from_the_first_day_and_the_steps_come_in_order(): void
    {
        $o = $this->begin(null, '2026-12-21');

        $this->assertSame('2026-12-18', $this->item($o, 'Sign the contract')->due_on->format('Y-m-d'), '3 days before');
        $this->assertSame('2026-12-21', $this->item($o, 'Hand over a laptop')->due_on->format('Y-m-d'));
        $this->assertSame('2026-12-24', $this->item($o, 'Induction course')->due_on->format('Y-m-d'));
        $this->assertSame('Sign the contract and hand in the documents', $o->items()->first()->label(), 'earliest first');
    }

    public function test_a_checklist_is_a_copy_so_changing_the_template_later_changes_nothing(): void
    {
        $o = $this->begin();
        OnboardingTemplate::where('key', 'everyone')->firstOrFail()->steps()->delete();
        OnboardingTemplate::where('key', 'everyone')->delete();

        $this->assertCount(7, $o->fresh()->items);
        $this->assertSame('Hand over a laptop', $this->item($o, 'laptop')->label());
    }

    public function test_it_will_not_start_twice_for_the_same_person_or_with_nothing_to_do(): void
    {
        $starter = $this->starter();
        $this->begin($starter);
        $this->assertFails(fn () => $this->svc()->start($this->hr(), $starter, '2026-12-22', $this->manager()->id), 'userId', 'already has a checklist');

        OnboardingTemplate::query()->delete();
        $this->assertFails(fn () => $this->svc()->start($this->hr(), $this->starter('quality', 'Other Person'), '2026-12-22', null), 'userId', 'No template applies');
    }

    public function test_the_start_date_must_be_a_real_date_in_a_sensible_window(): void
    {
        foreach (['2026-11-01', '2028-01-01', '2026-02-30', 'soon', ''] as $date) {
            $this->assertFails(fn () => $this->svc()->start($this->hr(), $this->starter('quality', "P $date"), $date, $this->manager()->id), 'startDate', 'start date');
        }
        $this->assertNotNull($this->svc()->start($this->hr(), $this->starter('quality', 'Early Bird'), '2026-11-20', $this->manager()->id), 'a month back is allowed');
    }

    public function test_steps_for_the_manager_need_a_manager_and_the_manager_must_work_here(): void
    {
        $this->assertFails(fn () => $this->svc()->start($this->hr(), $this->starter(), '2026-12-21', null), 'managerId', 'choose who');
        $gone = $this->makeUser(['employee'], ['is_active' => false]);
        $this->assertFails(fn () => $this->svc()->start($this->hr(), $this->starter('quality', 'Q Q'), '2026-12-21', $gone->id), 'managerId', 'works here');
    }

    public function test_only_people_who_run_onboarding_start_checklists_and_nobody_is_anonymised_in(): void
    {
        $this->expectException(HttpException::class);
        $this->svc()->start($this->makeUser(['employee', 'manager']), $this->starter(), '2026-12-21', null);
    }

    public function test_the_audit_trail_has_the_start_without_names(): void
    {
        $o = $this->begin();
        $entry = AuditLog::where('action', 'onboarding.started')->firstOrFail();

        $this->assertSame(7, $entry->metadata['items']);
        $this->assertStringNotContainsString('Nina', json_encode($entry->metadata));
        $this->assertNotNull($o->id);
    }

    // ── Who does what ─────────────────────────────────────────────────────────────────

    public function test_each_step_belongs_to_the_starter_the_manager_or_the_holders_of_a_role(): void
    {
        $starter = $this->starter();
        $manager = $this->manager();
        $hr = $this->hr();
        $o = $this->begin($starter, '2026-12-21', $manager);
        $contract = $this->item($o, 'Sign the contract');
        $induction = $this->item($o, 'Induction course');
        $lunch = $this->item($o, 'Lunch');

        $this->assertSame([$hr->id], $this->svc()->ownerIds($o, $contract));
        $this->assertSame([$starter->id], $this->svc()->ownerIds($o, $induction));
        $this->assertSame([$manager->id], $this->svc()->ownerIds($o, $lunch));

        $this->assertTrue($this->svc()->canTick($starter, $o, $induction));
        $this->assertFalse($this->svc()->canTick($starter, $o, $lunch), 'the manager\'s step');
        $this->assertTrue($this->svc()->canTick($manager, $o, $lunch));
        $this->assertTrue($this->svc()->canTick($hr, $o, $lunch), 'the people who run it may tick anything');
        $this->assertFalse($this->svc()->canTick($this->makeUser(['employee']), $o, $induction));
    }

    public function test_ticking_and_unticking_finishes_and_reopens_the_checklist(): void
    {
        $starter = $this->starter('quality', 'Quincy Quality');
        $hr = $this->hr();
        $o = $this->begin($starter, '2026-12-21');
        foreach ($o->items as $item) {
            $this->svc()->tick($hr, $item, true);
        }
        $o = $o->fresh();
        $this->assertNotNull($o->completed_at);
        $this->assertSame($hr->id, $this->item($o, 'Lunch')->done_by);
        $this->assertNotNull(AuditLog::where('action', 'onboarding.completed')->first());

        $this->svc()->tick($hr, $this->item($o, 'Lunch'), false);
        $this->assertNull($o->fresh()->completed_at);
    }

    public function test_a_stranger_cannot_tick_somebody_elses_step(): void
    {
        $o = $this->begin();
        $this->expectException(HttpException::class);
        $this->svc()->tick($this->makeUser(['employee']), $this->item($o, 'Induction course'), true);
    }

    public function test_who_may_open_a_checklist(): void
    {
        $starter = $this->starter();
        $manager = $this->manager();
        $o = $this->begin($starter, '2026-12-21', $manager)->load('items');

        $this->assertTrue($this->svc()->canSee($starter, $o));
        $this->assertTrue($this->svc()->canSee($manager, $o));
        $this->assertTrue($this->svc()->canSee($this->hr(), $o));
        $this->assertTrue($this->svc()->canSee($this->makeUser(['employee', 'hr'], ['name' => 'Second HR']), $o));
        $this->assertFalse($this->svc()->canSee($this->makeUser(['employee']), $o), 'a colleague with no step in it');
        $this->assertFalse($this->svc()->canSee($this->makeUser([]), $o));
    }

    // ── Equipment and rooms ───────────────────────────────────────────────────────────

    private function lend(User $to, string $itemKey = 'lt-001', array $over = []): AssetLoan
    {
        $asset = Asset::where('key', $itemKey)->firstOrFail();

        return AssetLoan::create($over + ['asset_id' => $asset->id, 'user_id' => $to->id, 'taken_at' => now(), 'open_asset_id' => $asset->id]);
    }

    public function test_a_laptop_step_is_done_by_itself_once_the_person_holds_one(): void
    {
        $starter = $this->starter();
        $o = $this->begin($starter);
        $step = $this->item($o, 'laptop');
        $this->assertFalse($this->svc()->isDone($step, $o));

        $this->lend($this->makeUser(['employee']), 'lt-002');
        $this->assertFalse($this->svc()->isDone($step, $o), 'somebody else holds one');

        $this->lend($starter, 'lt-001');
        $this->assertTrue($this->svc()->isDone($step, $o));
        $this->assertTrue($this->svc()->isAutomatic($step));
        $this->assertNull($step->fresh()->done_at, 'nobody ticked it');
    }

    public function test_equipment_of_the_wrong_kind_or_returned_long_ago_does_not_count(): void
    {
        $starter = $this->starter();
        $this->lend($starter, 'lt-003', ['taken_at' => now()->subYear(), 'returned_at' => now()->subMonths(6), 'open_asset_id' => null]);
        $o = $this->begin($starter);
        $this->assertFalse($this->svc()->isDone($this->item($o, 'laptop'), $o), 'an old, returned loan from before the checklist');

        $this->lend($starter, 'pj-001'); // a projector is not a laptop
        $this->assertFalse($this->svc()->isDone($this->item($o, 'laptop'), $o->fresh()));
    }

    public function test_the_room_for_the_welcome_meeting_can_be_booked_from_the_step(): void
    {
        $manager = $this->manager();
        $o = $this->begin($this->starter(), '2026-12-21', $manager);
        $step = $this->item($o, 'Welcome meeting');
        $this->assertFalse($this->svc()->isDone($step, $o));

        $booking = $this->svc()->bookRoom($manager, $step);

        $this->assertSame('Welcome: Nina Newstarter', $booking->title);
        $this->assertSame('room-2a', $booking->room->key);
        $this->assertSame('2026-12-21 10:00', local_dt($booking->starts_at, 'Y-m-d H:i'));
        $this->assertSame('10:30', local_dt($booking->ends_at, 'H:i'));
        $this->assertSame($booking->id, $step->fresh()->booking_id);
        $this->assertTrue($this->svc()->isDone($step->fresh(), $o->fresh()));
    }

    public function test_a_room_step_is_open_again_when_the_booking_is_cancelled_and_cannot_be_booked_twice(): void
    {
        $manager = $this->manager();
        $o = $this->begin($this->starter(), '2026-12-21', $manager);
        $step = $this->item($o, 'Welcome meeting');
        $booking = $this->svc()->bookRoom($manager, $step);

        try {
            $this->svc()->bookRoom($manager, $step->fresh());
            $this->fail('A second booking should be refused');
        } catch (BookingException $e) {
            $this->assertStringContainsString('already booked', $e->messages[0]);
        }
        $booking->update(['status' => Booking::CANCELLED]);
        $this->assertFalse($this->svc()->isDone($step->fresh(), $o->fresh()));
    }

    public function test_a_room_that_is_taken_is_reported_and_only_the_owner_of_the_step_books(): void
    {
        $manager = $this->manager();
        $o = $this->begin($this->starter(), '2026-12-21', $manager);
        $step = $this->item($o, 'Welcome meeting');
        app(Bookings::class)->create($this->makeUser(), ['room_id' => $step->room_id, 'title' => 'Taken', 'date' => '2026-12-21', 'start' => '10:00', 'end' => '11:00',
            'type_id' => BookingType::where('key', 'internal')->value('id'), 'attendees' => 2]);

        $this->expectException(BookingException::class);
        $this->svc()->bookRoom($manager, $step);
    }

    public function test_a_stranger_cannot_book_the_room(): void
    {
        $o = $this->begin();
        $this->expectException(HttpException::class);
        $this->svc()->bookRoom($this->makeUser(['employee']), $this->item($o, 'Welcome meeting'));
    }

    // ── What waits for whom ───────────────────────────────────────────────────────────

    public function test_each_person_sees_what_waits_for_them_soonest_first(): void
    {
        $starter = $this->starter();
        $manager = $this->manager();
        $hr = $this->hr();
        $o = $this->begin($starter, '2026-12-21', $manager);

        $this->assertSame(['Induction course in the training system'], $this->svc()->waiting($starter)->map->label()->all());
        $this->assertSame(['Welcome meeting', 'Safety walk-through of the warehouse', 'Lunch with the team'], $this->svc()->waiting($manager)->map->label()->all());
        $this->assertSame(['Sign the contract and hand in the documents', 'Hand over personal protective equipment'], $this->svc()->waiting($hr)->map->label()->all());
        $this->assertSame([], $this->svc()->waiting($this->makeUser(['employee']))->all());

        $this->svc()->tick($manager, $this->item($o, 'Lunch'), true);
        $this->assertNotContains('Lunch with the team', $this->svc()->waiting($manager)->map->label()->all());
    }

    public function test_steps_done_by_themselves_do_not_wait_and_a_finished_checklist_waits_for_nobody(): void
    {
        $starter = $this->starter('quality', 'Quincy Quality');
        $admin = $this->makeUser(['admin']);
        $o = $this->begin($starter);
        $this->assertContains('Hand over a laptop', $this->svc()->waiting($admin)->map->label()->all());

        $this->lend($starter);
        $this->assertNotContains('Hand over a laptop', $this->svc()->waiting($admin)->map->label()->all());

        $o->forceFill(['completed_at' => now()])->save();
        $this->assertSame([], $this->svc()->waiting($this->hr())->all());
    }

    public function test_everybody_who_has_steps_is_told_once_with_how_many(): void
    {
        $starter = $this->starter();
        $manager = $this->manager();
        $hr = $this->hr();
        $this->begin($starter, '2026-12-21', $manager);

        $note = $manager->notifications()->firstOrFail();
        $this->assertSame('onboarding_task', $note->data['kind']);
        $this->assertSame('Nina Newstarter starts on 21/12/2026', $note->data['title']);
        $this->assertSame('3 steps are for you.', $note->data['body']);
        $this->assertSame(1, $hr->notifications()->count());
        $this->assertSame(1, $starter->notifications()->count());
        $this->assertSame(OnboardingAssigned::KIND, $starter->notifications()->first()->data['kind']);
        $this->assertSame(0, $this->makeUser(['employee'])->notifications()->count());
    }

    public function test_the_kind_is_among_the_choices_on_the_notification_page(): void
    {
        $this->assertContains('onboarding_task', Kinds::for($this->makeUser(['employee']))['me']);
    }

    // ── The pages ─────────────────────────────────────────────────────────────────────

    public function test_the_people_who_run_onboarding_start_a_checklist_from_the_page(): void
    {
        $starter = $this->starter();
        $manager = $this->manager();

        $page = Livewire::actingAs($this->hr())->test(Index::class)->assertSee('Start a checklist')->call('openStart')
            ->set('userId', (string) $starter->id)->assertSee('Made from: Every new colleague, New in the warehouse (7 steps)')
            ->set('startDate', '2026-12-21')->set('managerId', (string) $manager->id)->call('start');

        $o = Onboarding::firstOrFail();
        $page->assertRedirect(route('onboarding.show', $o));
        $this->assertSame($starter->id, $o->user_id);
    }

    public function test_the_page_explains_what_is_wrong(): void
    {
        $page = Livewire::actingAs($this->hr())->test(Index::class)->call('openStart')->call('start')->assertHasErrors('userId');
        $page->set('userId', (string) $this->starter()->id)->set('startDate', '2026-02-30')->call('start')->assertHasErrors('startDate');
        $page->set('startDate', '2026-12-21')->call('start')->assertHasErrors('managerId');
    }

    public function test_an_ordinary_colleague_sees_what_is_theirs_and_cannot_start_anything(): void
    {
        $manager = $this->manager();
        $this->begin($this->starter(), '2026-12-21', $manager);

        Livewire::actingAs($manager)->test(Index::class)->assertSee('Waiting for you')->assertSee('Welcome meeting')->assertDontSee('Start a checklist')
            ->call('openStart')->assertForbidden();
        $this->actingAs($this->makeUser([]))->get('/onboarding')->assertForbidden();
        $this->get('/onboarding')->assertForbidden();
    }

    public function test_the_checklist_page_shows_the_steps_and_saves_ticks(): void
    {
        $starter = $this->starter();
        $o = $this->begin($starter);
        $induction = $this->item($o, 'Induction course');

        $page = Livewire::actingAs($starter)->test(Show::class, ['onboarding' => $o])->assertSee('Nina Newstarter')->assertSee('Induction course in the training system')->assertSee('0 of 7 done');
        $page->call('tick', $induction->id, true)->assertSee('1 of 7 done');
        $this->assertSame($starter->id, $induction->fresh()->done_by);

        $page->call('tick', $this->item($o, 'Lunch')->id, true); // the manager's step: ignored
    }

    public function test_the_checklist_page_is_closed_to_people_it_does_not_concern(): void
    {
        $o = $this->begin();

        $this->actingAs($this->makeUser(['employee']))->get(route('onboarding.show', $o))->assertForbidden();
        $this->actingAs($this->hr())->get(route('onboarding.show', $o))->assertOk()->assertSee('Nina Newstarter');
    }

    public function test_the_page_books_the_room_and_only_the_people_who_run_it_delete_a_checklist(): void
    {
        $manager = $this->manager();
        $o = $this->begin($this->starter(), '2026-12-21', $manager);
        $welcome = $this->item($o, 'Welcome meeting');

        $page = Livewire::actingAs($manager)->test(Show::class, ['onboarding' => $o])->assertSee('Book')->call('book', $welcome->id);
        $this->assertNotNull($welcome->fresh()->booking_id);
        $page->call('cancel')->assertForbidden();

        Livewire::actingAs($this->hr())->test(Show::class, ['onboarding' => $o])->call('cancel')->assertRedirect(route('onboarding.index'));
        $this->assertSame(0, Onboarding::count());
        $this->assertSame(0, OnboardingItem::count());
    }

    public function test_the_home_widget_shows_waiting_steps_and_a_starters_own_progress(): void
    {
        $starter = $this->starter();
        $manager = $this->manager();
        $this->begin($starter, '2026-12-21', $manager);

        Livewire::actingAs($manager)->test(TodayWidget::class)->assertSee('New starters')->assertSee('3 steps are waiting for you');
        Livewire::actingAs($starter)->test(TodayWidget::class)->assertSee('Your first days: 0 of 7 done');
        Livewire::actingAs($this->makeUser(['employee']))->test(TodayWidget::class)->assertDontSee('New starters');
    }

    // ── Administration: the templates ─────────────────────────────────────────────────

    public function test_the_templates_page_is_for_the_people_who_run_onboarding(): void
    {
        $this->actingAs($this->makeUser(['employee']))->get('/admin/onboarding')->assertForbidden();
        $this->actingAs($this->hr())->get('/admin/onboarding')->assertOk()->assertSee('Every new colleague')->assertSee('New in the warehouse');
    }

    public function test_a_template_is_written_edited_and_deleted_on_the_page(): void
    {
        $page = Livewire::actingAs($this->hr())->test(OnboardingTemplates::class)->call('create')
            ->set('name.en', 'Sales starters')->set('name.el', 'Νέοι στις πωλήσεις')->set('departmentId', (string) $this->department('sales')->id)
            ->set('steps.0.title.en', 'Meet the team')->set('steps.0.owner', 'manager')
            ->call('addStep')->set('steps.1.title.en', 'Get a laptop')->set('steps.1.kind', 'equipment')->set('steps.1.category', (string) AssetCategory::where('key', 'laptops')->value('id'))->set('steps.1.owner', 'role')->set('steps.1.owner_role', 'admin')->set('steps.1.day', 2)
            ->call('save')->assertHasNoErrors();

        $t = OnboardingTemplate::where('department_id', $this->department('sales')->id)->firstOrFail();
        $this->assertSame(['Meet the team', 'Get a laptop'], $t->steps->map(fn ($s) => $s->title['en'])->all());
        $this->assertSame('equipment', $t->steps[1]->kind);
        $this->assertSame('admin', $t->steps[1]->owner_role);
        $this->assertSame(2, $t->steps[1]->day_offset);

        $page->call('edit', $t->id)->call('moveStep', 1, 'up')->set('steps.0.title.en', 'Laptop first')->call('save')->assertHasNoErrors();
        $this->assertSame(['Laptop first', 'Meet the team'], $t->fresh()->steps->map(fn ($s) => $s->title['en'])->all());

        $page->call('edit', $t->id)->call('removeStep', 0)->call('save');
        $this->assertCount(1, $t->fresh()->steps);

        $page->call('remove', $t->id);
        $this->assertNull(OnboardingTemplate::find($t->id));
    }

    public function test_a_template_needs_a_name_titles_and_real_references(): void
    {
        $page = Livewire::actingAs($this->hr())->test(OnboardingTemplates::class)->call('create')->call('save')->assertHasErrors('name.el');

        $page->set('name.en', 'X')->call('save')->assertHasErrors('steps.0.title.el');
        $page->set('steps.0.title.en', 'Do it')->set('steps.0.owner', 'role')->set('steps.0.owner_role', 'nobody')->call('save')->assertHasErrors('steps.0.owner_role');
        $page->set('steps.0.owner', 'starter')->set('steps.0.kind', 'equipment')->call('save')->assertHasErrors('steps.0.category');
        $page->set('steps.0.kind', 'task')->set('steps.0.url', 'http://insecure.example')->call('save')->assertHasErrors('steps.0.url');
        $page->set('steps.0.url', 'https://training.example/start')->set('steps.0.day', 999)->call('save')->assertHasErrors('steps.0.day');
        $page->set('steps.0.day', -2)->call('save')->assertHasNoErrors();
        $this->assertSame(-2, OnboardingTemplate::where('name->en', 'X')->firstOrFail()->steps->first()->day_offset);
    }

    // ── Company pack ──────────────────────────────────────────────────────────────────

    /** @return string[] */
    private function packProblems(string $onboarding): array
    {
        $dir = sys_get_temp_dir().'/pack-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($dir);
        file_put_contents("$dir/pack.yaml", "slug: t\ncompany: { name: T }\nlocales: [en]\n");
        file_put_contents("$dir/departments.yaml", "- key: sales\n  name: { en: Sales }\n");
        file_put_contents("$dir/onboarding.yaml", $onboarding);
        try {
            app(PackLoader::class)->read($dir);
        } catch (PackException $e) {
            return $e->errors;
        }

        return [];
    }

    public function test_the_demo_pack_brings_templates_with_equipment_and_room_steps(): void
    {
        $this->assertSame(2, OnboardingTemplate::count());
        $everyone = OnboardingTemplate::where('key', 'everyone')->firstOrFail();
        $laptop = $everyone->steps->first(fn ($s) => $s->kind === 'equipment');
        $room = $everyone->steps->first(fn ($s) => $s->kind === 'room');

        $this->assertSame('laptops', $laptop->category?->key ?? AssetCategory::find($laptop->asset_category_id)->key);
        $this->assertSame('room-2a', Room::find($room->room_id)->key);
        $this->assertSame('role', $everyone->steps[0]->owner);
        $this->assertSame('hr', $everyone->steps[0]->owner_role);
        $this->assertSame(Department::where('key', 'warehouse')->value('id'), OnboardingTemplate::where('key', 'warehouse')->value('department_id'));
    }

    public function test_installing_the_pack_again_replaces_pack_templates_and_leaves_the_others(): void
    {
        $mine = OnboardingTemplate::create(['name' => ['en' => 'Mine']]);
        OnboardingTemplate::where('key', 'everyone')->firstOrFail()->steps()->first()->update(['day_offset' => 99]);

        Artisan::call('pack:install', ['path' => base_path('packs/demo')]);

        $this->assertSame(-3, OnboardingTemplate::where('key', 'everyone')->firstOrFail()->steps->first()->day_offset);
        $this->assertSame(2, OnboardingTemplate::whereNotNull('key')->count());
        $this->assertNotNull($mine->fresh());
    }

    public function test_wrong_onboarding_yaml_is_explained(): void
    {
        $problems = implode("\n", $this->packProblems(<<<'YAML'
templates:
  - key: Bad Key
    name: A
    steps: []
  - key: ok
    name: B
    department: nowhere
    steps:
      - { title: "", owner: boss }
      - { title: T, day: 500, time: "25:00", minutes: 5, url: "http://x.example" }
      - { title: T, equipment: laptops, room: room-2a }
YAML));

        foreach (["'key' is required", 'needs at least one step', "unknown department 'nowhere'", "'title' is required", "'owner' must be", "'day' must be", "'time' must look like", "'minutes' must be", "'url' must be an https link", 'equipment or a room, not both'] as $expected) {
            $this->assertStringContainsString($expected, $problems);
        }
        $this->assertSame([], $this->packProblems("templates:\n  - key: ok\n    name: Fine\n    department: sales\n    steps:\n      - { title: Do it, owner: 'role:it_support', day: -1 }\n"));
    }

    // ── Privacy ───────────────────────────────────────────────────────────────────────

    public function test_finished_checklists_are_deleted_after_the_retention_period_and_unfinished_ones_after_it_from_the_first_day(): void
    {
        $recent = $this->begin($this->starter('quality', 'Recent Rita'));
        $oldDone = $this->begin($this->starter('quality', 'Old Done'));
        $oldDone->forceFill(['completed_at' => now()->subDays(181)])->save();
        $justDone = $this->begin($this->starter('quality', 'Just Done'));
        $justDone->forceFill(['completed_at' => now()->subDays(179)])->save();
        $neverDone = $this->begin($this->starter('quality', 'Never Done'), '2026-11-20');
        $neverDone->forceFill(['start_date' => '2026-05-01'])->save();

        $this->assertSame(2, $this->svc()->purge());
        $this->assertEqualsCanonicalizing([$recent->id, $justDone->id], Onboarding::pluck('id')->all());
        $this->assertSame(0, OnboardingItem::whereIn('onboarding_id', [$oldDone->id, $neverDone->id])->count());
    }

    public function test_the_nightly_job_does_it_and_the_period_is_set_on_the_privacy_page(): void
    {
        $old = $this->begin();
        $old->forceFill(['completed_at' => now()->subDays(200)])->save();

        Artisan::call('privacy:prune');

        $this->assertSame(0, Onboarding::count());
        $this->actingAs($this->makeUser(['admin'], ['locale' => 'en']))->get('/admin/privacy')->assertOk()->assertSee('Finished new-starter checklists');
    }

    public function test_it_is_in_the_download_of_my_data_and_leaves_with_the_person(): void
    {
        $starter = $this->starter();
        $o = $this->begin($starter);
        $this->svc()->tick($starter, $this->item($o, 'Induction course'), true);

        $data = app(PersonalData::class)->for($starter);
        $this->assertCount(1, $data['your_new_starter_checklist']);
        $this->assertCount(7, $data['your_new_starter_checklist'][0]['steps']);
        $done = collect($data['your_new_starter_checklist'][0]['steps'])->firstWhere('step', 'Induction course in the training system');
        $this->assertNotNull($done['done']);

        $starter->update(['is_active' => false]);
        app(Anonymiser::class)->anonymise($starter->fresh());
        $this->assertSame(0, Onboarding::count());
        $this->assertSame(0, OnboardingItem::count());
    }

    public function test_the_privacy_notice_lists_it(): void
    {
        $this->actingAs($this->makeUser(['employee'], ['locale' => 'en']))->get('/privacy')->assertOk()->assertSee('New-starter checklist')->assertSee('It is not an assessment of anyone');
    }

    public function test_the_demo_hr_role_runs_onboarding_and_employees_only_take_part(): void
    {
        $this->assertTrue($this->hr()->can('onboarding.manage'));
        $employee = $this->makeUser(['employee']);
        $this->assertTrue($employee->can('onboarding.use'));
        $this->assertFalse($employee->can('onboarding.manage'));
        $this->assertTrue($this->makeUser(['admin'])->can('onboarding.manage'));
        $this->assertNotNull(Role::where('key', 'hr')->first());
    }

    private function assertFails(callable $do, string $key, string $contains): void
    {
        try {
            $do();
            $this->fail("Expected a validation error on [$key]");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
            $this->assertStringContainsStringIgnoringCase($contains, $e->errors()[$key][0]);
        }
    }
}
