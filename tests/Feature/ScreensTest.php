<?php

namespace Tests\Feature;

use App\Livewire\Admin\Screens;
use App\Livewire\Screens\Show;
use App\Models\Board;
use App\Models\RoomArea;
use App\Models\Screen;
use App\Models\User;
use App\Services\Rooms\Bookings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Wall displays: a TV that turns through rooms, announcements and equipment by itself, reached by a revocable link. */
class ScreensTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms();
    }

    private function screen(array $over = []): Screen
    {
        return Screen::create($over + ['name' => 'Reception', 'slides' => ['rooms_now', 'rooms_today'], 'seconds' => 12, 'locale' => 'en'])->fresh();
    }

    /** The component as the browser has it open: the link's secret is in the address. */
    private function open(Screen $screen): Testable
    {
        // Livewire's test harness mounts the page through its route; the signature belongs to the browser's address, not to this component.
        $this->withoutMiddleware(ValidateSignature::class);

        return Livewire::test(Show::class, ['screen' => $screen, 'k' => $screen->secret]);
    }

    private function admin(): User
    {
        return $this->makeUser(['admin'], ['locale' => 'en']);
    }

    // ── The link ──────────────────────────────────────────────────────────────────────

    public function test_a_valid_link_shows_the_screen_without_signing_in(): void
    {
        $screen = $this->screen();

        $this->get($screen->displayUrl())->assertOk()->assertSee('Reception')->assertSee($this->room('room-2a')->label())->assertSee('Meeting rooms now')->assertSee('Today in the rooms');
    }

    public function test_tampered_missing_or_old_links_are_refused(): void
    {
        $screen = $this->screen();
        $url = $screen->displayUrl();

        $this->get(route('screens.show', $screen))->assertForbidden();
        $this->get(route('screens.show', ['screen' => $screen->id, 'k' => $screen->secret]))->assertForbidden('unsigned');
        $this->get($url.'x')->assertForbidden('tampered');
        $this->get(route('screens.show', ['screen' => $screen->id]).'?k=wrong')->assertForbidden();

        $screen->update(['is_active' => false]);
        $this->get($url)->assertForbidden('switched off');
        $screen->update(['is_active' => true]);
        $this->get($url)->assertOk();

        $screen->regenerateSecret();
        $this->get($url)->assertForbidden('the old link stops working');
        $this->get($screen->fresh()->displayUrl())->assertOk();
    }

    public function test_a_screen_that_is_already_open_notices_when_its_link_is_revoked(): void
    {
        $screen = $this->screen();
        $component = $this->open($screen)->assertSee('Reception');

        $screen->regenerateSecret();

        $component->call('$refresh')->assertSee('no longer valid')->assertDontSee('Reception');
    }

    public function test_the_secret_cannot_be_changed_from_the_browser(): void
    {
        $screen = $this->screen();
        $component = $this->open($screen);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('key', 'something-else');
    }

    // ── What it shows ─────────────────────────────────────────────────────────────────

    public function test_meeting_titles_need_both_the_screen_and_the_room_to_allow_them(): void
    {
        $board = $this->room('boardroom');
        $approver = $this->makeUser([['manager', 'quality']]);
        app(Bookings::class)->create($approver, $this->input($board, ['title' => 'Board agenda', 'date' => '2026-12-14', 'start' => '10:00', 'end' => '11:00']));
        $this->travelTo(Carbon::parse('2026-12-14 08:30:00', 'UTC'));
        $screen = $this->screen();

        $this->get($screen->displayUrl())->assertOk()->assertDontSee('Board agenda');

        $screen->update(['show_titles' => true]);
        $this->get($screen->displayUrl())->assertOk()->assertSee('Board agenda');

        $board->update(['display_titles' => false]);
        $this->get($screen->displayUrl())->assertOk()->assertDontSee('Board agenda');
    }

    public function test_it_never_shows_who_booked_or_what_the_booking_says(): void
    {
        $who = $this->makeUser(['employee'], ['name' => 'Olga Hiddenperson']);
        app(Bookings::class)->create($who, $this->input($this->room('room-2a'), ['title' => 'Secret layoffs plan', 'description' => 'Hidden description', 'date' => '2026-12-14', 'start' => '09:00', 'end' => '10:00']));

        $this->get($this->screen(['show_titles' => true])->displayUrl())->assertOk()->assertSee('Busy until')
            ->assertDontSee('Hidden description')->assertDontSee('Olga Hiddenperson');
    }

    public function test_it_can_be_limited_to_one_area(): void
    {
        $hq = $this->room('room-2a')->area;
        $annex = RoomArea::create(['key' => 'annex', 'name' => ['en' => 'Annex'], 'sort_order' => 9]);
        $far = $this->room('room-0a')->replicate(['display_secret']);
        $far->fill(['key' => 'annex-1', 'name' => ['en' => 'Annex library'], 'area_id' => $annex->id])->save();

        $this->get($this->screen(['area_id' => $annex->id])->displayUrl())->assertOk()->assertSee('Annex library')->assertDontSee($this->room('room-2a')->label());
        $this->get($this->screen(['area_id' => $hq->id])->displayUrl())->assertOk()->assertSee($this->room('room-2a')->label())->assertDontSee('Annex library');
        $this->get($this->screen()->displayUrl())->assertOk()->assertSee('Annex library')->assertSee($this->room('room-2a')->label());
    }

    public function test_announcements_are_only_the_company_wide_boards(): void
    {
        $owner = $this->makeUser(['employee']);
        $mk = fn (string $title, string $scope, array $over = []) => Board::create($over + ['title' => $title, 'scope' => $scope, 'owner_id' => $owner->id, 'members_can_edit' => false, 'rev' => 1]);
        $mk('Company picnic', Board::EVERYONE, ['pinned' => true]);
        $mk('Layoff list', Board::PERSONAL);
        $mk('Sales plan', Board::DEPARTMENT, ['department_id' => $this->department('sales')->id]);
        $mk('Old news', Board::EVERYONE, ['archived_at' => now()]);
        $mk('Empty board', Board::EVERYONE, ['rev' => 0]);
        $screen = $this->screen(['slides' => ['announcements']]);

        $this->get($screen->displayUrl())->assertOk()->assertSee('Company picnic')
            ->assertDontSee('Layoff list')->assertDontSee('Sales plan')->assertDontSee('Old news')->assertDontSee('Empty board');
    }

    public function test_a_slide_with_nothing_to_show_is_left_out(): void
    {
        $screen = $this->screen(['slides' => ['announcements', 'rooms_now']]);

        $this->get($screen->displayUrl())->assertOk()->assertSee('Meeting rooms now')->assertDontSee('data-slide="announcements"', false);
        $this->get($this->screen(['slides' => ['announcements']])->displayUrl())->assertOk()->assertSee('Nothing to show right now');
    }

    public function test_equipment_slide_counts_what_is_free(): void
    {
        $screen = $this->screen(['slides' => ['equipment']]);

        $this->get($screen->displayUrl())->assertOk()->assertSee('data-slide="equipment"', false)->assertSee('free');
    }

    public function test_the_screen_speaks_its_own_language(): void
    {
        $this->get($this->screen(['locale' => 'el'])->displayUrl())->assertOk()->assertSee('Αίθουσες σύσκεψης τώρα');
        $this->get($this->screen(['locale' => 'en'])->displayUrl())->assertOk()->assertSee('Meeting rooms now');
    }

    // ── Administration ────────────────────────────────────────────────────────────────

    public function test_administrators_manage_screens_and_others_cannot(): void
    {
        $this->actingAs($this->makeUser(['employee']))->get('/admin/screens')->assertForbidden();

        $this->actingAs($this->admin());
        $this->get('/admin/screens')->assertOk()->assertSee('Wall displays');

        Livewire::test(Screens::class)->call('create')
            ->set('name', 'Lobby')->set('slides', ['equipment', 'rooms_now'])->set('seconds', 20)->set('showTitles', true)->call('save')->assertHasNoErrors();

        $screen = Screen::firstWhere('name', 'Lobby');
        $this->assertSame(['rooms_now', 'equipment'], $screen->slideKeys(), 'kept in the order the screen turns through them');
        $this->assertSame([20, true], [$screen->seconds, $screen->show_titles]);
        $this->assertNotEmpty($screen->secret);
        $this->assertDatabaseHas('audit_logs', ['action' => 'screen.created']);

        Livewire::test(Screens::class)->call('edit', $screen->id)->assertSet('name', 'Lobby')->set('name', 'Lobby north')->call('save');
        $this->assertSame('Lobby north', $screen->fresh()->name);

        $old = $screen->secret;
        Livewire::test(Screens::class)->call('regenerate', $screen->id);
        $this->assertNotSame($old, $screen->fresh()->secret);

        Livewire::test(Screens::class)->call('delete', $screen->id);
        $this->assertNull(Screen::find($screen->id));
    }

    public function test_the_editor_checks_what_it_is_given(): void
    {
        $this->actingAs($this->admin());
        $editor = fn () => Livewire::test(Screens::class)->call('create')->set('name', 'X');

        $editor()->set('slides', [])->call('save')->assertHasErrors('slides');
        $editor()->set('slides', ['rooms_now', 'virus'])->call('save')->assertHasErrors('slides.1');
        $editor()->set('seconds', 1)->call('save')->assertHasErrors('seconds');
        $editor()->set('seconds', 9999)->call('save')->assertHasErrors('seconds');
        $editor()->set('locale', 'xx')->call('save')->assertHasErrors('locale');
        Livewire::test(Screens::class)->call('create')->set('name', '')->call('save')->assertHasErrors('name');
        $this->assertSame(0, Screen::count());
    }

    #[DataProvider('actions')]
    public function test_administration_actions_check_the_permission_themselves(string $action): void
    {
        $screen = $this->screen();
        $component = Livewire::actingAs($this->admin())->test(Screens::class);

        // the same component state, but now another person's session: every action refuses
        $this->actingAs($this->makeUser(['employee']));
        $component->call($action, ...($action === 'create' ? [] : [$screen->id]))->assertForbidden();

        $this->assertNotNull(Screen::find($screen->id));
        $this->assertSame($screen->secret, $screen->fresh()->secret);
        $this->assertSame(1, Screen::count());
    }

    public static function actions(): array
    {
        return ['create' => ['create'], 'regenerate' => ['regenerate'], 'delete' => ['delete'], 'edit' => ['edit']];
    }
}
