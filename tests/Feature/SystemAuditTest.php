<?php

namespace Tests\Feature;

use App\Exports\AuditExport;
use App\Livewire\Admin\Audit;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit as Trail;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class SystemAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function auditor(): User
    {
        return User::where('email', 'auditor@helios-foods.example')->firstOrFail();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@helios-foods.example')->firstOrFail();
    }

    private function page(?User $as = null)
    {
        return Livewire::actingAs($as ?? $this->auditor())->test(Audit::class);
    }

    /** @return string the body of a streamed download */
    private function body($response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    // ── Access ───────────────────────────────────────────────────────────────────

    public function test_auditors_and_administrators_read_the_trail_nobody_else_does(): void
    {
        $this->get(route('admin.audit'))->assertRedirect(route('login'));
        $this->actingAs($this->makeUser(['employee']))->get(route('admin.audit'))->assertForbidden();
        $this->actingAs($this->auditor())->get(route('admin.audit'))->assertOk();
        $this->actingAs($this->admin())->get(route('admin.audit'))->assertOk();
    }

    public function test_an_auditor_sees_nothing_else_of_the_administration(): void
    {
        $this->actingAs($this->auditor())->get(route('admin.audit'))
            ->assertDontSee(route('admin.settings'))->assertDontSee(route('admin.roles'))->assertDontSee(route('admin.entra'));
    }

    public function test_actions_check_permission_on_their_own(): void
    {
        $component = $this->page();
        $this->actingAs($this->makeUser(['employee']));

        $component->call('verify')->assertForbidden();
    }

    // ── The table ────────────────────────────────────────────────────────────────

    public function test_entries_show_a_readable_name_and_the_raw_action(): void
    {
        Trail::log('auth.login', $this->admin());
        Trail::log('something.custom');
        app()->setLocale('en');

        $this->page()->assertSee('Signed in')->assertSee('auth.login')->assertSee('something.custom');
    }

    public function test_metadata_is_available_per_entry(): void
    {
        Trail::log('entra.settings_changed', null, ['after' => ['enabled' => true, 'note' => 'Ελληνικά']]);

        $this->page()->assertSee('Ελληνικά')->assertSee(__('admin.audit.details'));
    }

    public function test_the_trail_is_paged_newest_first(): void
    {
        foreach (range(1, Audit::PER_PAGE + 5) as $i) {
            Trail::log('bulk.entry', null, ['n' => $i]);
        }

        $this->page()->assertSee(__('admin.audit.page_of', ['page' => 1, 'pages' => 2]))
            ->call('next')->assertSee(__('admin.audit.page_of', ['page' => 2, 'pages' => 2]))
            ->call('previous')->assertSee(__('admin.audit.page_of', ['page' => 1, 'pages' => 2]));
    }

    // ── Filters ──────────────────────────────────────────────────────────────────

    public function test_filter_by_area_and_by_text(): void
    {
        Trail::log('auth.login', $this->admin());
        Trail::log('entra.sync');
        Trail::log('pack.installed');

        $this->page()->set('area', 'entra')->assertSee('entra.sync')->assertDontSee('auth.login')->assertDontSee('pack.installed')
            ->set('area', '')->set('search', 'pack')->assertSee('pack.installed')->assertDontSee('entra.sync')
            ->set('search', 'Δάφνη')->assertSee('auth.login')->assertDontSee('pack.installed')
            ->call('clearFilters')->assertSee('entra.sync')->assertSee('pack.installed');
    }

    public function test_an_area_that_is_not_a_plain_word_is_ignored(): void
    {
        Trail::log('entra.sync');

        $this->page()->set('area', "entra' OR 1=1 --")->assertSee('entra.sync');
    }

    public function test_filter_by_who_did_it(): void
    {
        Trail::log('by.admin', null, [], $this->admin());
        Trail::log('by.auditor', null, [], $this->auditor());

        $this->page()->set('actor', (string) $this->admin()->id)->assertSee('by.admin')->assertDontSee('by.auditor');
    }

    public function test_filter_by_date_uses_the_company_time_zone(): void
    {
        Carbon::setTestNow('2026-03-10 21:30:00'); // 23:30 in Athens, still the 10th there
        Trail::log('night.entry');
        Carbon::setTestNow('2026-03-11 10:00:00');
        Trail::log('day.entry');

        $this->page()->set('from', '2026-03-11')->assertSee('day.entry')->assertDontSee('night.entry')
            ->set('from', '')->set('to', '2026-03-10')->assertSee('night.entry')->assertDontSee('day.entry')
            ->set('to', '2026-03-12')->assertSee('night.entry')->assertSee('day.entry');
    }

    public function test_garbage_dates_are_ignored(): void
    {
        Trail::log('entra.sync');

        $this->page()->set('from', 'yesterday')->set('to', '31/12/2026')->assertSee('entra.sync');
    }

    // ── Integrity ────────────────────────────────────────────────────────────────

    public function test_an_intact_chain_is_confirmed_when_the_page_opens(): void
    {
        Trail::log('a.one');

        $this->page()->assertSet('integrity.ok', true)->assertSee(__('admin.settings.integrity_ok'));
        $this->assertFalse(AuditLog::where('action', 'audit.verified')->exists(), 'opening the page does not write to the trail');
    }

    public function test_a_forged_entry_is_reported_with_its_number(): void
    {
        Trail::log('a.one');
        $forged = DB::table('audit_logs')->insertGetId([
            'action' => 'forged', 'prev_hash' => 'x', 'hash' => 'y', 'created_at' => now()->utc()->format('Y-m-d H:i:s'),
        ]);

        $this->page()->assertSet('integrity.ok', false)->assertSet('integrity.broken', $forged)
            ->assertSee(__('admin.settings.integrity_broken', ['id' => $forged]));
    }

    public function test_the_check_button_records_that_it_ran(): void
    {
        Trail::log('a.one');

        $this->page()->call('verify')->assertSet('integrity.ok', true);

        $log = AuditLog::where('action', 'audit.verified')->firstOrFail();
        $this->assertSame($this->auditor()->id, $log->actor_user_id);
        $this->assertTrue($log->metadata['ok']);
        $this->assertNull(Trail::firstBrokenLink(), 'checking does not break the chain');
    }

    // ── Export ───────────────────────────────────────────────────────────────────

    public function test_the_trail_can_be_exported_as_csv_and_excel_and_the_export_is_audited(): void
    {
        Trail::log('auth.login', $this->admin());

        $this->page()->call('export', 'csv')->assertFileDownloaded();
        $this->page()->call('export', 'xlsx')->assertFileDownloaded();

        $this->assertSame(2, AuditLog::where('action', 'audit.exported')->count());
        $this->assertSame('csv', AuditLog::where('action', 'audit.exported')->orderBy('id')->first()->metadata['format']);
    }

    public function test_an_unknown_export_format_is_refused(): void
    {
        $this->page()->call('export', 'pdf')->assertNotFound();
    }

    public function test_the_export_follows_the_filters_and_carries_the_hash_chain(): void
    {
        Trail::log('auth.login', $this->admin());
        Trail::log('entra.sync');

        $csv = $this->body((new AuditExport(AuditLog::query()->where('action', 'like', 'entra.%'), fn ($a) => $a))->csv('x.csv'));
        $lines = array_values(array_filter(explode("\n", $csv)));

        $this->assertStringStartsWith("\xEF\xBB\xBF#,", $lines[0]);
        $this->assertCount(2, $lines, 'header and the one matching entry');
        $this->assertStringContainsString('entra.sync', $lines[1]);
        $this->assertSame(64, strlen(trim(substr($lines[1], strrpos($lines[1], ',') + 1), '"')), 'the last column is the entry hash');
    }

    public function test_names_that_look_like_formulas_cannot_run_in_a_spreadsheet(): void
    {
        $evil = $this->makeUser(['employee'], ['name' => '=HYPERLINK("http://evil.example")', 'email' => 'evil@example.test']);
        Trail::log('auth.login', $evil, [], $evil);

        $csv = $this->body((new AuditExport(AuditLog::query(), fn ($a) => $a))->csv('x.csv'));

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertDoesNotMatchRegularExpression('/(^|,)"?=HYPERLINK/m', $csv);
    }

    public function test_the_export_names_actions_in_words(): void
    {
        Trail::log('auth.login', $this->admin());
        app()->setLocale('en');

        $csv = $this->body((new AuditExport(AuditLog::query(), fn ($a) => __('admin.audit.actions.'.$a)))->csv('x.csv'));

        $this->assertStringContainsString('Signed in', $csv);
    }

    public function test_the_excel_export_is_a_real_workbook(): void
    {
        Trail::log('auth.login', $this->admin());

        $bytes = $this->body((new AuditExport(AuditLog::query(), fn ($a) => $a))->xlsx('x.xlsx'));

        $this->assertStringStartsWith('PK', $bytes, 'xlsx files are zip archives');
        $this->assertGreaterThan(1000, strlen($bytes));
    }
}
