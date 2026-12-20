<?php

namespace Tests\Feature;

use App\Livewire\Assets\Deadlines as DeadlinesPage;
use App\Livewire\Assets\NowWidget;
use App\Models\Asset;
use App\Models\AssetDeadline;
use App\Models\User;
use App\Services\Assets\Deadlines;
use App\Services\Assets\Equipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Insurance, KTEO, services…: dates that run out for equipment and vehicles, and the nudges before they do. */
class AssetDeadlinesTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    private Carbon $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms(); // Monday 14 December 2026, 09:00 in Athens; the demo pack's Fiat Panda has its KTEO in 12 days (26 Dec)
        $this->base = Carbon::now();

        // The pack counts "in 12 days" from the day it was installed (the real today); pin the dates to the test's own calendar.
        $dates = ['car-01' => ['inspection' => '2026-12-26', 'insurance' => '2027-07-02'], 'car-02' => ['service' => '2027-01-08', 'insurance' => '2026-12-19']];
        foreach ($dates as $key => $kinds) {
            foreach ($kinds as $kind => $date) {
                AssetDeadline::where('asset_id', Asset::where('key', $key)->value('id'))->where('kind', $kind)->update(['due_on' => $date]);
            }
        }
    }

    private function admin(): User
    {
        return $this->makeUser(['admin'], ['locale' => 'en', 'name' => 'Admin Anna']);
    }

    private function panda(): Asset
    {
        return Asset::where('key', 'car-01')->firstOrFail();
    }

    private function kteo(): AssetDeadline
    {
        return AssetDeadline::where('asset_id', $this->panda()->id)->where('kind', 'inspection')->firstOrFail();
    }

    private function day(int $plus): void
    {
        $this->travelTo($this->base->copy()->addDays($plus));
    }

    private function remind(): int
    {
        return app(Deadlines::class)->remind();
    }

    // ── Which step a date has reached ─────────────────────────────────────────────────

    #[DataProvider('steps')]
    public function test_which_step_a_date_has_reached(int $daysLeft, ?int $stage): void
    {
        $this->assertSame($stage, Deadlines::stageFor($daysLeft));
    }

    public static function steps(): array
    {
        return [
            'far away' => [200, null], 'just over a month' => [31, null], 'a month' => [30, 30], 'three weeks' => [21, 30], 'a fortnight' => [14, 14], 'ten days' => [10, 14],
            'a week' => [7, 7], 'three days' => [3, 7], 'tomorrow' => [1, 1], 'today' => [0, 0], 'yesterday' => [-1, -1], 'long overdue' => [-90, -1],
        ];
    }

    // ── The reminders ─────────────────────────────────────────────────────────────────

    public function test_each_step_is_announced_once_and_overdue_repeats_weekly(): void
    {
        $admin = $this->admin();
        $kteo = $this->kteo();
        $this->assertSame('2026-12-26', $kteo->due_on->format('Y-m-d'));
        $told = fn () => $admin->notifications()->where('data->deadline_id', $kteo->id)->count();

        // 12 days: first step reached (within 14), once
        $this->assertGreaterThanOrEqual(1, $this->remind());
        $this->assertSame(1, $told());
        $this->assertSame(0, $this->remind(), 'the same day again tells nobody');
        $this->day(3);
        $this->assertSame(0, $this->remind(), '9 days left: still the same step');

        foreach ([['plus' => 5, 'count' => 2], ['plus' => 11, 'count' => 3], ['plus' => 12, 'count' => 4], ['plus' => 13, 'count' => 5]] as $step) { // 7 d, 1 d, 0 d, overdue
            $this->day($step['plus']);
            $this->remind();
            $this->assertSame($step['count'], $told(), 'day +'.$step['plus']);
        }

        $this->day(15);
        $this->remind();
        $this->assertSame(5, $told(), 'overdue: not again within a week');
        $this->day(20);
        $this->remind();
        $this->assertSame(6, $told(), 'overdue: a week later it is repeated');
    }

    public function test_the_message_says_what_is_due_and_when_in_the_readers_language(): void
    {
        $anna = $this->admin();
        $greek = $this->makeUser(['admin'], ['locale' => 'el']);
        $this->day(5); // 7 days left
        $this->remind();

        $title = $anna->notifications()->where('data->kind', 'asset_deadline')->get()->pluck('data.title')->first(fn ($t) => str_contains($t, 'Fiat Panda'));
        $this->assertSame('Fiat Panda: Inspection (KTEO) is due in 7 days', $title);
        $this->assertStringContainsString('Έλεγχος (ΚΤΕΟ)', $greek->notifications()->where('data->kind', 'asset_deadline')->get()->pluck('data.title')->first(fn ($t) => str_contains($t, 'Fiat Panda')));
        $this->assertStringContainsString('26/12/2026', $anna->notifications()->where('data->kind', 'asset_deadline')->get()->first(fn ($n) => str_contains($n->data['title'], 'Fiat Panda'))->data['body']);
    }

    public function test_whoever_has_the_car_is_told_too_but_other_employees_are_not(): void
    {
        $driver = $this->makeUser(['employee'], ['locale' => 'en']);
        $other = $this->makeUser(['employee'], ['locale' => 'en']);
        app(Equipment::class)->take($driver, $this->panda(), ['purpose' => 'Delivery run', 'fuel' => 'full']);
        $this->admin();

        $this->remind();

        $this->assertGreaterThan(0, $driver->notifications()->where('data->kind', 'asset_deadline')->count());
        $this->assertSame(0, $other->notifications()->count());
    }

    public function test_retired_items_and_dates_far_away_are_left_alone(): void
    {
        $admin = $this->admin();
        Asset::whereIn('key', ['car-01', 'car-02'])->update(['is_active' => false]);
        $this->assertSame(0, $this->remind(), 'retired items say nothing');
        $this->assertSame(0, $admin->notifications()->count());

        $this->panda()->update(['is_active' => true]);
        $this->remind();
        $titles = $admin->notifications()->get()->pluck('data.title')->implode(' | ');
        $this->assertStringContainsString('Inspection (KTEO)', $titles);
        $this->assertStringNotContainsString('Insurance', $titles, 'the insurance is 200 days away');
    }

    public function test_renewing_starts_the_reminders_over(): void
    {
        $admin = $this->admin();
        $this->day(13); // overdue
        $this->remind();
        $deadline = $this->kteo()->fresh();
        $this->assertSame(-1, $deadline->notified_stage);

        app(Deadlines::class)->renew($admin, $deadline, '2027-12-26');

        $deadline = $deadline->fresh();
        $this->assertSame(['2027-12-26', null, null], [$deadline->due_on->format('Y-m-d'), $deadline->notified_stage, $deadline->notified_at]);
        $before = $admin->notifications()->where('data->deadline_id', $deadline->id)->count();
        $this->day(40);
        $this->remind();
        $this->assertSame($before, $admin->notifications()->where('data->deadline_id', $deadline->id)->count(), 'a year away: quiet');
    }

    public function test_the_command_runs(): void
    {
        $this->admin();
        $this->artisan('assets:remind-deadlines')->expectsOutputToContain('Sent')->assertSuccessful();
    }

    // ── The page ──────────────────────────────────────────────────────────────────────

    public function test_only_catalogue_managers_open_the_page(): void
    {
        $this->actingAs($this->makeUser(['employee'], ['locale' => 'en']))->get('/equipment/deadlines')->assertForbidden();
        $this->actingAs($this->admin())->get('/equipment/deadlines')->assertOk()->assertSee('Fiat Panda')->assertSee('Inspection (KTEO)')->assertSee('in 12 days')
            ->assertDontSee('assets.nav.', false)->assertDontSee('assets.deadlines.', false); // no untranslated keys
    }

    public function test_adding_changing_renewing_and_removing(): void
    {
        $this->actingAs($this->admin());
        $van = Asset::where('key', 'pj-001')->firstOrFail();

        Livewire::test(DeadlinesPage::class)->call('openSheet')
            ->set('assetId', $van->id)->set('kind', 'warranty')->set('due', '2027-02-01')->set('notes', 'Policy 123')->call('save')->assertHasNoErrors();
        $deadline = AssetDeadline::where('asset_id', $van->id)->firstOrFail();
        $this->assertSame(['warranty', '2027-02-01', 'Policy 123'], [$deadline->kind, $deadline->due_on->format('Y-m-d'), $deadline->notes]);

        Livewire::test(DeadlinesPage::class)->call('openSheet', $deadline->id)->assertSet('kind', 'warranty')->set('due', '2027-03-01')->call('save');
        $this->assertSame('2027-03-01', $deadline->fresh()->due_on->format('Y-m-d'));

        Livewire::test(DeadlinesPage::class)->call('openRenew', $deadline->id)->assertSet('renewDate', '2028-03-01')->set('renewDate', '2028-06-01')->call('renew')->assertHasNoErrors();
        $this->assertSame('2028-06-01', $deadline->fresh()->due_on->format('Y-m-d'));

        Livewire::test(DeadlinesPage::class)->call('remove', $deadline->id);
        $this->assertNull(AssetDeadline::find($deadline->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'asset.deadline_renewed']);
    }

    public function test_the_form_checks_what_it_is_given(): void
    {
        $this->actingAs($this->admin());
        $van = Asset::where('key', 'pj-001')->firstOrFail();
        $sheet = fn () => Livewire::test(DeadlinesPage::class)->call('openSheet')->set('assetId', $van->id);

        $sheet()->set('kind', 'virus')->call('save')->assertHasErrors('kind');
        $sheet()->set('kind', 'other')->set('title', '')->call('save')->assertHasErrors('title');
        $sheet()->set('due', 'next week')->call('save')->assertHasErrors('due');
        $sheet()->set('assetId', 999999)->call('save')->assertHasErrors('assetId');
        $sheet()->set('kind', 'other')->set('title', 'Fire extinguisher check')->call('save')->assertHasNoErrors();
        $this->assertSame('Fire extinguisher check', AssetDeadline::where('asset_id', $van->id)->first()->label());

        Livewire::test(DeadlinesPage::class)->call('openRenew', $this->kteo()->id)->set('renewDate', '2020-01-01')->call('renew')->assertHasErrors('renewDate');
    }

    public function test_the_filters_and_the_home_widget_count(): void
    {
        $admin = $this->admin();
        $this->day(30); // KTEO overdue, Yaris insurance overdue, service (25 d) overdue
        $this->actingAs($admin);

        Livewire::test(DeadlinesPage::class)->call('filter', 'overdue')->assertSee('Fiat Panda')->assertDontSee('in 170 days')->call('filter', 'all')->assertSee('in 170 days');
        Livewire::test(NowWidget::class)->assertSee('need attention');

        $employee = $this->makeUser(['employee'], ['locale' => 'en']);
        Livewire::actingAs($employee)->test(NowWidget::class)->assertDontSee('need attention');
    }

    public function test_actions_check_the_permission_themselves(): void
    {
        $deadline = $this->kteo();
        $employee = $this->makeUser(['employee'], ['locale' => 'en']);
        $service = app(Deadlines::class);

        foreach ([fn () => $service->renew($employee, $deadline, '2030-01-01'), fn () => $service->delete($employee, $deadline),
            fn () => $service->save($employee, ['asset_id' => $deadline->asset_id, 'kind' => 'service', 'due_on' => '2030-01-01'])] as $try) {
            try {
                $try();
                $this->fail('should have been refused');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertSame('2026-12-26', $deadline->fresh()->due_on->format('Y-m-d'));
    }

    // ── The pack ──────────────────────────────────────────────────────────────────────

    public function test_installing_the_pack_again_does_not_undo_a_renewal(): void
    {
        $count = AssetDeadline::count();
        $this->assertSame(4, $count);

        app(Deadlines::class)->renew($this->admin(), $this->kteo(), '2028-01-01');
        $this->installDemo();

        $this->assertSame($count, AssetDeadline::count());
        $this->assertSame('2028-01-01', $this->kteo()->due_on->format('Y-m-d'));
    }
}
