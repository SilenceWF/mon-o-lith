<?php

namespace Tests\Feature;

use App\Livewire\Assets\History;
use App\Livewire\Assets\Manage;
use App\Livewire\Assets\Mine;
use App\Livewire\Assets\NowWidget;
use App\Livewire\Assets\Overview;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetLoan;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use App\Packs\PackException;
use App\Packs\PackLoader;
use App\Services\Assets\AssetException;
use App\Services\Assets\Equipment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class AssetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $this->travelTo(Carbon::parse('2026-12-14 07:00:00', 'UTC')); // 09:00 on Monday in Athens
    }

    private function eq(): Equipment
    {
        return app(Equipment::class);
    }

    private function laptop(string $key = 'lt-001'): Asset
    {
        return Asset::where('key', $key)->firstOrFail();
    }

    private function car(string $key = 'car-01'): Asset
    {
        return Asset::where('key', $key)->firstOrFail();
    }

    private function take(User $who, Asset $asset, array $over = []): AssetLoan
    {
        return $this->eq()->take($who, $asset, $over + ($asset->isVehicle() ? ['purpose' => 'Second site', 'fuel' => 'half'] : []));
    }

    private function refused(callable $do, string $exception = AssetException::class): string
    {
        try {
            $do();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($exception, $e);

            return $e->getMessage();
        }
        $this->fail("expected $exception");
    }

    // ── Taking ────────────────────────────────────────────────────────────────────────

    public function test_an_employee_takes_a_free_item_and_it_shows_as_theirs(): void
    {
        $me = $this->makeUser();
        $laptop = $this->laptop();

        $loan = $this->take($me, $laptop);

        $this->assertSame($me->id, $loan->user_id);
        $this->assertSame($me->id, $loan->recorded_by);
        $this->assertNull($loan->returned_at);
        $this->assertSame($laptop->id, $loan->open_asset_id);
        $this->assertSame($me->id, $laptop->fresh()->openLoan->user_id);
        $this->assertTrue(AuditLog::where('action', 'asset.taken')->where('actor_user_id', $me->id)->exists());
    }

    public function test_an_item_that_is_out_cannot_be_taken_again_and_the_message_names_who_has_it(): void
    {
        $ann = $this->makeUser(['employee'], ['name' => 'Ann Holder']);
        $this->take($ann, $this->laptop());

        $message = $this->refused(fn () => $this->take($this->makeUser(), $this->laptop()));

        $this->assertStringContainsString('Ann Holder', $message);
        $this->assertSame(1, AssetLoan::open()->where('asset_id', $this->laptop()->id)->count());
    }

    public function test_the_database_itself_refuses_a_second_open_loan_and_allows_one_after_the_return(): void
    {
        $laptop = $this->laptop();
        $a = $this->makeUser();
        $first = AssetLoan::create(['asset_id' => $laptop->id, 'user_id' => $a->id, 'taken_at' => now(), 'open_asset_id' => $laptop->id]);

        $this->expectException(UniqueConstraintViolationException::class);
        try {
            AssetLoan::create(['asset_id' => $laptop->id, 'user_id' => $a->id, 'taken_at' => now(), 'open_asset_id' => $laptop->id]);
        } finally {
            // closing the first one frees the item again
            $first->update(['returned_at' => now(), 'open_asset_id' => null]);
            $this->assertNotNull(AssetLoan::create(['asset_id' => $laptop->id, 'user_id' => $a->id, 'taken_at' => now(), 'open_asset_id' => $laptop->id]));
        }
    }

    public function test_out_of_service_and_retired_items_cannot_be_taken(): void
    {
        $me = $this->makeUser();
        $laptop = $this->laptop();

        $laptop->update(['out_of_service_at' => now(), 'out_of_service_note' => 'Cracked screen']);
        $this->assertSame(__('assets.errors.out_of_service'), $this->refused(fn () => $this->take($me, $laptop->fresh())));
        $this->assertFalse($this->eq()->canTake($me, $laptop->fresh()));

        $laptop->update(['out_of_service_at' => null, 'is_active' => false]);
        $this->refused(fn () => $this->take($me, $laptop->fresh()));

        $laptop->update(['is_active' => true]);
        $this->assertTrue($this->eq()->canTake($me, $laptop->fresh()));
        $this->assertNotNull($this->take($me, $laptop->fresh()));
    }

    public function test_a_vehicle_needs_a_destination_and_the_fuel_level_but_equipment_does_not(): void
    {
        $me = $this->makeUser();

        $this->assertSame(__('assets.errors.purpose_required'), $this->refused(fn () => $this->eq()->take($me, $this->car(), ['fuel' => 'half'])));
        $this->assertSame(__('assets.errors.fuel_required'), $this->refused(fn () => $this->eq()->take($me, $this->car(), ['purpose' => 'Second site'])));
        $this->assertSame(__('assets.errors.fuel_required'), $this->refused(fn () => $this->eq()->take($me, $this->car(), ['purpose' => 'Second site', 'fuel' => 'plenty'])));
        $this->assertSame(__('assets.errors.purpose_long'), $this->refused(fn () => $this->eq()->take($me, $this->car(), ['purpose' => str_repeat('x', 161), 'fuel' => 'half'])));
        $this->assertSame(0, AssetLoan::count());

        $car = $this->eq()->take($me, $this->car(), ['purpose' => '  Second site  ', 'fuel' => 'three_quarters']);
        $this->assertSame(['Second site', 'three_quarters'], [$car->purpose, $car->fuel_out]);

        $laptop = $this->eq()->take($me, $this->laptop(), ['fuel' => 'full', 'purpose' => '']);
        $this->assertNull($laptop->fuel_out, 'fuel only matters for vehicles');
        $this->assertNull($laptop->purpose);
    }

    public function test_the_expected_return_is_validated_and_kept_in_utc(): void
    {
        $me = $this->makeUser();
        $laptop = $this->laptop();

        foreach ([['return_date' => '2026-12-14', 'return_time' => '08:00'], ['return_date' => '2026-12-14'], ['return_time' => '18:00'], ['return_date' => 'tomorrow', 'return_time' => '18:00'], ['return_date' => '2027-06-01', 'return_time' => '18:00']] as $bad) {
            $this->refused(fn () => $this->take($me, $laptop, $bad));
        }
        $this->assertSame(0, AssetLoan::count());

        $loan = $this->take($me, $laptop, ['return_date' => '2026-12-14', 'return_time' => '18:00']);

        $this->assertSame('2026-12-14 16:00', $loan->expected_return_at->utc()->format('Y-m-d H:i'), '18:00 in Athens is 16:00 UTC in winter');
    }

    public function test_taking_for_somebody_else_needs_the_right_and_respects_the_department(): void
    {
        $employee = $this->makeUser();
        $holder = $this->makeUser(['employee'], ['name' => 'Hanna Holder']);
        $itManager = $this->makeUser([['manager', 'it']]);

        $this->refused(fn () => $this->take($employee, $this->laptop(), ['user_id' => $holder->id]), AuthorizationException::class);

        $loan = $this->take($itManager, $this->laptop(), ['user_id' => $holder->id]);
        $this->assertSame([$holder->id, $itManager->id], [$loan->user_id, $loan->recorded_by]);
        $this->assertTrue(AuditLog::where('action', 'asset.taken')->get()->contains(fn ($a) => ($a->metadata['for_other'] ?? null) === true));

        // The company cars belong to no department, so an IT manager cannot record for others there.
        $this->refused(fn () => $this->take($itManager, $this->car(), ['user_id' => $holder->id]), AuthorizationException::class);
        $this->assertNotNull($this->take($this->makeUser(['admin']), $this->car(), ['user_id' => $holder->id]));
    }

    public function test_it_cannot_record_something_for_somebody_who_is_not_there(): void
    {
        $admin = $this->makeUser(['admin']);
        $left = $this->makeUser(['employee'], ['is_active' => false]);

        $this->assertSame(__('assets.errors.holder_unknown'), $this->refused(fn () => $this->take($admin, $this->laptop(), ['user_id' => $left->id])));
        $this->assertSame(__('assets.errors.holder_unknown'), $this->refused(fn () => $this->take($admin, $this->laptop(), ['user_id' => 999999])));
    }

    public function test_somebody_without_the_permission_cannot_take_anything(): void
    {
        $this->refused(fn () => $this->take($this->makeUser([]), $this->laptop()), AuthorizationException::class);
        $this->refused(fn () => $this->take($this->makeUser(['auditor']), $this->laptop()), AuthorizationException::class);
        $this->assertSame(0, AssetLoan::count());
    }

    // ── Returning ─────────────────────────────────────────────────────────────────────

    public function test_the_holder_gives_it_back_and_it_is_free_again(): void
    {
        $me = $this->makeUser();
        $loan = $this->take($me, $this->car());
        $this->travelTo(now()->addHours(5));

        $done = $this->eq()->giveBack($me, $loan, ['fuel' => 'quarter', 'note' => 'Needs washing']);

        $this->assertNotNull($done->returned_at);
        $this->assertSame(['quarter', 'Needs washing', $me->id], [$done->fuel_in, $done->return_note, $done->returned_recorded_by]);
        $this->assertNull($done->open_asset_id);
        $this->assertNull($this->car()->openLoan);
        $this->assertNotNull($this->take($this->makeUser(), $this->car()), 'somebody else can take it now');
        $this->assertTrue(AuditLog::where('action', 'asset.returned')->exists());
    }

    public function test_a_vehicle_cannot_be_returned_without_the_fuel_level(): void
    {
        $me = $this->makeUser();
        $loan = $this->take($me, $this->car());

        $this->assertSame(__('assets.errors.fuel_required'), $this->refused(fn () => $this->eq()->giveBack($me, $loan, [])));
        $this->assertTrue($loan->fresh()->isOpen());
    }

    public function test_only_the_holder_or_somebody_with_the_right_can_record_the_return(): void
    {
        $holder = $this->makeUser();
        $loan = $this->take($holder, $this->laptop());

        $this->refused(fn () => $this->eq()->giveBack($this->makeUser(), $loan), AuthorizationException::class);
        $this->refused(fn () => $this->eq()->giveBack($this->makeUser([['manager', 'logistics']]), $loan), AuthorizationException::class);
        $this->assertTrue($loan->fresh()->isOpen());

        $done = $this->eq()->giveBack($this->makeUser([['manager', 'it']]), $loan);
        $this->assertNotSame($holder->id, $done->returned_recorded_by);
        $this->assertNotNull($done->returned_at);
    }

    public function test_returning_twice_is_refused(): void
    {
        $me = $this->makeUser();
        $loan = $this->take($me, $this->laptop());
        $this->eq()->giveBack($me, $loan);

        $this->assertSame(__('assets.errors.not_open'), $this->refused(fn () => $this->eq()->giveBack($me, $loan)));
    }

    public function test_an_item_that_broke_while_out_can_still_be_returned(): void
    {
        $me = $this->makeUser();
        $loan = $this->take($me, $this->laptop());
        $this->laptop()->update(['out_of_service_at' => now(), 'out_of_service_note' => 'Dropped']);

        $this->assertNotNull($this->eq()->giveBack($me, $loan)->returned_at);
        $this->assertSame('out', Livewire::actingAs($me)->test(Overview::class)->viewData('shown')->firstWhere('id', $this->laptop()->id)->state);
    }

    // ── Overdue ───────────────────────────────────────────────────────────────────────

    public function test_the_holder_of_an_overdue_item_is_reminded_once_a_day(): void
    {
        $me = $this->makeUser();
        $this->take($me, $this->laptop(), ['return_date' => '2026-12-14', 'return_time' => '12:00']);
        $this->travelTo(Carbon::parse('2026-12-14 11:00:00', 'UTC')); // 13:00 in Athens: an hour late

        $this->artisan('assets:remind-overdue')->expectsOutput('Reminded 1 person(s).')->assertSuccessful();
        $this->artisan('assets:remind-overdue')->expectsOutput('Reminded 0 person(s).')->assertSuccessful();

        $note = $me->notifications()->first();
        $this->assertCount(1, $me->notifications);
        $this->assertStringContainsString('Laptop Orion 14', $note->data['title']);
        $this->assertSame('/equipment/mine', $note->data['url']);

        $this->travelTo(now()->addHours(25));
        $this->artisan('assets:remind-overdue')->expectsOutput('Reminded 1 person(s).')->assertSuccessful();
        $this->assertCount(2, $me->fresh()->notifications);
    }

    public function test_nothing_is_sent_for_items_that_are_back_not_late_or_have_no_return_time(): void
    {
        $me = $this->makeUser();
        $back = $this->take($me, $this->laptop('lt-001'), ['return_date' => '2026-12-14', 'return_time' => '12:00']);
        $this->take($me, $this->laptop('lt-002'), ['return_date' => '2026-12-20', 'return_time' => '12:00']);
        $this->take($me, $this->laptop('lt-003'));
        $this->eq()->giveBack($me, $back);
        $this->travelTo(Carbon::parse('2026-12-14 11:00:00', 'UTC'));

        $this->artisan('assets:remind-overdue')->expectsOutput('Reminded 0 person(s).')->assertSuccessful();

        $this->assertCount(0, $me->notifications);
    }

    public function test_somebody_who_has_left_is_not_notified(): void
    {
        $gone = $this->makeUser();
        $this->take($gone, $this->laptop(), ['return_date' => '2026-12-14', 'return_time' => '12:00']);
        $gone->update(['is_active' => false]);
        $this->travelTo(Carbon::parse('2026-12-14 11:00:00', 'UTC'));

        $this->artisan('assets:remind-overdue')->assertSuccessful();

        $this->assertCount(0, $gone->notifications);
    }

    // ── Pages ─────────────────────────────────────────────────────────────────────────

    public function test_the_pages_need_a_signed_in_person_with_the_right_permission(): void
    {
        foreach (['/equipment', '/equipment/mine', '/equipment/history', '/equipment/manage'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->actingAs($this->makeUser([]))->get('/equipment')->assertForbidden();

        $employee = $this->makeUser();
        $this->actingAs($employee)->get('/equipment')->assertOk();
        $this->actingAs($employee)->get('/equipment/mine')->assertOk();
        $this->actingAs($employee)->get('/equipment/history')->assertForbidden();
        $this->actingAs($employee)->get('/equipment/manage')->assertForbidden();

        $this->actingAs($this->makeUser(['manager']))->get('/equipment/history')->assertOk();
        $this->actingAs($this->makeUser(['auditor']))->get('/equipment/history')->assertOk();
        $this->actingAs($this->makeUser(['auditor']))->get('/equipment/manage')->assertForbidden();
        $this->actingAs($this->makeUser(['admin']))->get('/equipment/manage')->assertOk();
    }

    public function test_the_overview_counts_what_is_free_and_shows_who_has_what_to_every_employee(): void
    {
        $this->take($this->makeUser(['employee'], ['name' => 'Ann Holder']), $this->laptop('lt-001'));
        $this->take($this->makeUser(['employee'], ['name' => 'Bob Driver']), $this->car('car-01'));
        $this->laptop('lt-002')->update(['out_of_service_at' => now()]);

        Livewire::actingAs($this->makeUser())->test(Overview::class)
            ->assertSee('3 of 5 free')->assertSee('1 of 2 free')->assertSee('1 out of service')
            ->assertSee('Ann Holder')->assertSee('Bob Driver')->assertSee('Second site');
    }

    public function test_the_overview_filters_by_kind_and_free_and_search(): void
    {
        $this->take($this->makeUser(), $this->laptop('lt-001'));
        $page = Livewire::actingAs($this->makeUser())->test(Overview::class);

        $shown = fn () => $page->viewData('shown')->pluck('key')->all();
        $page->call('pick', 'cars');
        $this->assertSame(['car-01', 'car-02'], $shown());
        $page->call('pick', 'cars');
        $this->assertCount(8, $shown());
        $page->set('free', true);
        $this->assertNotContains('lt-001', $shown());
        $page->set('free', false)->set('q', 'dmo-1002');
        $this->assertSame(['car-02'], $shown());
    }

    public function test_taking_and_returning_through_the_page(): void
    {
        $me = $this->makeUser();
        $laptop = $this->laptop();
        $page = Livewire::actingAs($me)->test(Overview::class);

        $page->call('startTake', $laptop->id)->assertSet('takeId', $laptop->id)->call('confirmTake')->assertSet('takeId', null)->assertDispatched('toast');
        $loan = $laptop->fresh()->openLoan;
        $this->assertSame($me->id, $loan->user_id);

        $page->call('startReturn', $loan->id)->assertSet('returnLoanId', $loan->id)->call('confirmReturn')->assertSet('returnLoanId', null)->assertDispatched('toast');
        $this->assertNull($laptop->fresh()->openLoan);
    }

    public function test_the_take_sheet_shows_why_it_failed_and_stays_open(): void
    {
        $me = $this->makeUser();
        $page = Livewire::actingAs($me)->test(Overview::class)->call('startTake', $this->car()->id)->call('confirmTake');

        $page->assertSet('takeId', $this->car()->id)->assertSee(__('assets.errors.purpose_required'));
        $page->set('purpose', 'Supplier visit')->set('fuel', 'full')->call('confirmTake')->assertSet('takeId', null);
        $this->assertSame('Supplier visit', $this->car()->openLoan->purpose);
    }

    public function test_it_can_record_for_somebody_through_the_page_and_only_it(): void
    {
        $holder = $this->makeUser(['employee'], ['name' => 'Hanna Holder']);
        $itManager = $this->makeUser(['employee', ['manager', 'it']]); // everybody is an employee; IT's manager also manages IT's items

        $page = Livewire::actingAs($this->makeUser())->test(Overview::class)->call('startTake', $this->laptop()->id);
        $this->assertCount(0, $page->viewData('people'), 'an employee is not offered other people');

        $page = Livewire::actingAs($itManager)->test(Overview::class)->call('startTake', $this->laptop()->id);
        $this->assertGreaterThan(0, $page->viewData('people')->count());
        $page->set('holderId', $holder->id)->call('confirmTake')->assertSet('takeId', null);
        $this->assertSame($holder->id, $this->laptop()->openLoan->user_id);
    }

    public function test_the_browser_cannot_choose_which_item_or_loan_the_sheets_act_on(): void
    {
        $page = Livewire::actingAs($this->makeUser())->test(Overview::class);
        try {
            $page->set('takeId', 1);
            $this->fail('takeId must be locked');
        } catch (CannotUpdateLockedPropertyException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $page->set('returnLoanId', 1);
    }

    public function test_somebody_cannot_open_the_return_sheet_for_another_persons_loan(): void
    {
        $loan = $this->take($this->makeUser(), $this->laptop());

        Livewire::actingAs($this->makeUser())->test(Overview::class)->call('startReturn', $loan->id)->assertSet('returnLoanId', null)->assertDispatched('toast');
        Livewire::actingAs($this->makeUser())->test(Overview::class)->call('startTake', $this->laptop()->id)->assertSet('takeId', null);
        $this->assertTrue($loan->fresh()->isOpen());
    }

    public function test_my_items_lists_only_my_own_loans(): void
    {
        $me = $this->makeUser();
        $this->take($me, $this->laptop('lt-001'));
        $this->take($this->makeUser(), $this->laptop('lt-002'));
        $old = $this->take($me, $this->laptop('lt-003'));
        $this->eq()->giveBack($me, $old);

        $page = Livewire::actingAs($me)->test(Mine::class);

        $this->assertSame([$this->laptop('lt-001')->id], $page->viewData('open')->pluck('asset_id')->all());
        $this->assertSame([$this->laptop('lt-003')->id], $page->viewData('past')->pluck('asset_id')->all());
        $page->call('startReturn', $this->laptop('lt-001')->openLoan->id)->call('confirmReturn');
        $this->assertCount(0, $page->viewData('open'));
    }

    public function test_the_history_is_for_those_with_the_right_and_can_be_filtered_and_paged(): void
    {
        $ann = $this->makeUser(['employee'], ['name' => 'Ann Holder']);
        $bob = $this->makeUser(['employee'], ['name' => 'Bob Driver']);
        foreach (range(1, 27) as $i) {
            $loan = $this->take($ann, $this->laptop('lt-001'));
            $this->eq()->giveBack($ann, $loan);
        }
        $this->take($bob, $this->laptop('lt-002'));

        Livewire::actingAs($this->makeUser())->test(History::class)->assertForbidden();

        $page = Livewire::actingAs($this->makeUser(['manager']))->test(History::class);
        $this->assertCount(History::PER_PAGE, $page->viewData('loans'));
        $this->assertTrue($page->viewData('hasMore'));
        $page->call('step', 1);
        $this->assertCount(3, $page->viewData('loans'));
        $this->assertFalse($page->viewData('hasMore'));

        $page->set('person', 'bob')->assertSet('page', 1);
        $this->assertSame(['Bob Driver'], $page->viewData('loans')->map(fn ($l) => $l->holder->name)->all());
        $page->set('person', '')->set('out', true);
        $this->assertCount(1, $page->viewData('loans'));
        $page->set('out', false)->set('item', $this->laptop('lt-002')->id);
        $this->assertCount(1, $page->viewData('loans'));
    }

    public function test_the_home_widget_counts_by_kind_and_lists_what_i_have(): void
    {
        $me = $this->makeUser();
        $this->take($me, $this->laptop('lt-001'), ['return_date' => '2026-12-14', 'return_time' => '12:00']);
        $this->travelTo(Carbon::parse('2026-12-14 11:00:00', 'UTC'));

        Livewire::actingAs($me)->test(NowWidget::class)->assertSee('4 of 5 free')->assertSee('2 of 2 free')->assertSee('Laptop Orion 14')->assertSee('Overdue');
    }

    public function test_the_home_widget_is_empty_for_visitors_and_for_people_who_may_not_see_equipment(): void
    {
        $this->take($this->makeUser(), $this->laptop());

        Livewire::test(NowWidget::class)->assertDontSee('Laptop');
        Livewire::actingAs($this->makeUser([]))->test(NowWidget::class)->assertDontSee('Laptop');
    }

    // ── Managing the catalogue ────────────────────────────────────────────────────────

    public function test_an_administrator_adds_a_category_and_an_item(): void
    {
        $admin = $this->makeUser(['admin']);
        $page = Livewire::actingAs($admin)->test(Manage::class);

        $page->call('newCategory')->set('cKey', 'phones')->set('cName.en', 'Phones')->set('cName.el', 'Κινητά')->set('cIcon', 'bx-mobile')->call('saveCategory')->assertHasNoErrors();
        $category = AssetCategory::where('key', 'phones')->firstOrFail();
        $this->assertEquals(['en' => 'Phones', 'el' => 'Κινητά'], $category->name);
        $this->assertSame('bx-mobile', $category->icon);

        $page->call('newAsset')->set('aName', 'Phone 1')->set('aTag', 'PH-001')->set('aCategory', $category->id)->set('aDepartment', Department::where('key', 'it')->value('id'))->call('saveAsset')->assertHasNoErrors();
        $asset = Asset::where('tag', 'PH-001')->firstOrFail();
        $this->assertSame([$category->id, true], [$asset->category_id, $asset->is_active]);
        $this->assertTrue(AuditLog::where('action', 'asset.created')->exists());
    }

    public function test_managing_the_catalogue_needs_the_manage_permission_on_every_action(): void
    {
        $page = Livewire::actingAs($this->makeUser(['manager']))->test(Manage::class);

        $page->assertForbidden();
        $this->assertNull(Asset::where('name', 'Sneaky')->first());
    }

    public function test_item_input_is_validated(): void
    {
        $page = Livewire::actingAs($this->makeUser(['admin']))->test(Manage::class);

        $page->call('newAsset')->set('aName', '')->call('saveAsset')->assertHasErrors('aName');
        $page->set('aName', 'Duplicate tag')->set('aTag', 'LT-001')->call('saveAsset')->assertHasErrors('aTag');
        $page->set('aTag', '')->set('aCategory', 9999)->call('saveAsset')->assertHasErrors('aCategory');
        $page->call('newCategory')->set('cKey', 'Bad Key!')->set('cName.en', 'x')->call('saveCategory')->assertHasErrors('cKey');
        $page->set('cKey', 'laptops')->call('saveCategory')->assertHasErrors('cKey');
        $page->set('cKey', 'fine')->set('cIcon', 'not-an-icon')->call('saveCategory')->assertHasErrors('cIcon');
        $page->set('cIcon', 'bx-laptop')->set('cKind', 'boat')->call('saveCategory')->assertHasErrors('cKind');
    }

    public function test_putting_an_item_out_of_service_and_back_is_audited_and_blocks_taking(): void
    {
        $admin = $this->makeUser(['admin']);
        $laptop = $this->laptop();
        $page = Livewire::actingAs($admin)->test(Manage::class)->call('editAsset', $laptop->id);

        $page->set('aOut', true)->set('aOutNote', 'Cracked screen')->call('saveAsset')->assertHasNoErrors();
        $this->assertTrue($laptop->fresh()->isOutOfService());
        $this->assertFalse($this->eq()->canTake($this->makeUser(), $laptop->fresh()));

        $page->call('editAsset', $laptop->id)->set('aOut', false)->call('saveAsset');
        $this->assertFalse($laptop->fresh()->isOutOfService());
        $this->assertNull($laptop->fresh()->out_of_service_note);
        $this->assertSame(['asset.out_of_service', 'asset.back_in_service'], AuditLog::whereIn('action', ['asset.out_of_service', 'asset.back_in_service'])->orderBy('id')->pluck('action')->all());
    }

    public function test_an_item_somebody_still_has_cannot_be_retired(): void
    {
        $this->take($this->makeUser(), $this->laptop());
        $page = Livewire::actingAs($this->makeUser(['admin']))->test(Manage::class)->call('editAsset', $this->laptop()->id)->set('aActive', false)->call('saveAsset');

        $page->assertHasErrors('aActive');
        $this->assertTrue($this->laptop()->fresh()->is_active);

        $free = $this->laptop('lt-002');
        $page->call('editAsset', $free->id)->set('aActive', false)->call('saveAsset')->assertHasNoErrors();
        $this->assertFalse($free->fresh()->is_active);
        $this->assertSame(7, Livewire::actingAs($this->makeUser())->test(Overview::class)->viewData('shown')->count(), 'a retired item leaves the overview');
    }

    // ── The company pack ──────────────────────────────────────────────────────────────

    public function test_the_demo_pack_installs_equipment_and_installing_twice_changes_nothing(): void
    {
        $this->assertSame([3, 8], [AssetCategory::count(), Asset::count()]);
        $this->assertSame('vehicle', AssetCategory::where('key', 'cars')->value('kind'));
        $this->assertSame(Department::where('key', 'it')->value('id'), $this->laptop()->department_id);

        app(PackLoader::class)->install(base_path('packs/demo'));

        $this->assertSame([3, 8], [AssetCategory::count(), Asset::count()]);
    }

    public function test_the_skeleton_and_the_demo_assets_files_are_valid(): void
    {
        foreach (['packs/demo', 'packs/_skeleton'] as $pack) {
            $this->assertSame([], $this->problems(base_path($pack)), $pack);
        }
    }

    private function packWith(string $assets): string
    {
        $dir = sys_get_temp_dir().'/pack-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($dir);
        file_put_contents("$dir/pack.yaml", "slug: t\ncompany: { name: T }\nlocales: [en]\n");
        file_put_contents("$dir/departments.yaml", "- { key: it, name: IT }\n");
        file_put_contents("$dir/people.csv", "name,email,roles,departments,job_title,password\nAnn,ann@example.test,admin,,,\n");
        file_put_contents("$dir/assets.yaml", $assets);

        return $dir;
    }

    /** @return string[] */
    private function problems(string $dir): array
    {
        try {
            app(PackLoader::class)->read($dir);
        } catch (PackException $e) {
            return $e->errors;
        }

        return [];
    }

    public function test_a_pack_with_a_mistake_in_assets_yaml_is_refused_in_plain_words(): void
    {
        $text = implode(' | ', $this->problems($this->packWith(<<<'YAML'
categories:
  - { key: "Bad Key", name: X }
  - { key: boats, name: Boats, kind: boat, icon: not-an-icon }
items:
  - { key: a, name: A, category: nope }
  - { key: b, name: B, category: boats, department: ghosts }
  - { key: c, name: C, category: boats, tag: LT-001 }
  - { key: d, name: D, category: boats, tag: DUP }
  - { key: e, name: E, category: boats, tag: DUP }
  - { key: a, name: Again, category: boats }
YAML)));

        foreach (["'key' is required", 'kind must be one of', "icon 'not-an-icon' is not a Boxicons icon", "unknown category 'nope'", "unknown department 'ghosts'", "tag 'LT-001' is already used by another item", "tag 'DUP' appears twice", "duplicate key 'a'"] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_an_empty_assets_file_is_refused(): void
    {
        $this->assertSame(["assets.yaml: needs 'categories' and/or 'items'."], $this->problems($this->packWith("foo: bar\n")));
    }

    // ── Module wiring ─────────────────────────────────────────────────────────────────

    public function test_the_default_grants_give_each_role_what_it_needs(): void
    {
        $this->assertTrue($this->makeUser()->can('assets.view'));
        $this->assertTrue($this->makeUser()->can('assets.use'));
        $this->assertFalse($this->makeUser()->can('assets.record_for_others'));
        $this->assertFalse($this->makeUser()->can('assets.history'));
        $this->assertTrue($this->makeUser(['manager'])->can('assets.history'));
        $this->assertTrue($this->makeUser(['auditor'])->can('assets.view'));
        $this->assertFalse($this->makeUser(['auditor'])->can('assets.use'));
        $this->assertTrue($this->makeUser(['admin'])->can('assets.manage'));
        $this->assertFalse($this->makeUser(['manager'])->can('assets.manage'));
    }

    public function test_the_dock_offers_equipment_to_signed_in_people_who_may_see_it_and_nobody_else(): void
    {
        $this->actingAs($this->makeUser())->get('/')->assertSee(route('assets.index'), false);

        $this->app['auth']->forgetGuards();
        $this->get('/')->assertDontSee(route('assets.index'), false);
    }
}
