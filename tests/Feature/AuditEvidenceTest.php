<?php

namespace Tests\Feature;

use App\Livewire\Admin\Audit as AuditPage;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use App\Services\Audit;
use App\Services\Audit\Evidence;
use App\Services\Audit\TrailQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Evidence for auditors: a file that can be checked without the Hub, a printed report, and the access review. */
class AuditEvidenceTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms(); // Monday 14 December 2026, 09:00 in Athens
    }

    private function auditor(): User
    {
        return $this->makeUser(['auditor'], ['locale' => 'en', 'name' => 'Audit Alex']);
    }

    private function filled(int $n = 6): void
    {
        for ($i = 1; $i <= $n; $i++) {
            Audit::log($i % 2 ? 'auth.login' : 'room.created', $this->makeUser(['employee']), ['n' => $i, 'note' => 'Ελληνικά/slash']);
        }
    }

    /** @return array{path: string, sha256: string, entries: int} */
    private function evidence(array $filters = []): array
    {
        return app(Evidence::class)->write(TrailQuery::build($filters), $filters, $this->auditor(), fn ($a) => $a);
    }

    private function lines(string $path): array
    {
        return array_values(array_filter(explode("\n", (string) file_get_contents($path))));
    }

    // ── The evidence file ─────────────────────────────────────────────────────────────

    public function test_the_evidence_file_describes_itself_and_checks_out_on_its_own(): void
    {
        $this->filled();
        $made = $this->evidence();
        $lines = $this->lines($made['path']);
        $header = json_decode($lines[0], true);

        $this->assertSame([Evidence::FORMAT, 'Audit Alex', true, true, AuditLog::count()], [$header['format'], $header['exported_by']['name'], $header['contiguous'], $header['chain']['ok'], $header['entries']]);
        $this->assertSame(AuditLog::orderByDesc('id')->value('hash'), $header['trail']['last_hash']);
        $this->assertStringContainsString('Helios Foods', $header['company']);
        $this->assertSame(['type' => 'end', 'entries' => AuditLog::count()], json_decode(end($lines), true));
        $this->assertSame(hash_file('sha256', $made['path']), $made['sha256']);

        $check = app(Evidence::class)->verifyFile($made['path']);
        $this->assertTrue($check['ok'], implode(' ', $check['problems']));
        $this->assertTrue($check['contiguous']);
        $this->assertSame(AuditLog::count() - 1, $check['links_checked']);
        unlink($made['path']);
    }

    public function test_any_change_to_an_entry_the_order_or_the_length_is_noticed(): void
    {
        $this->filled();
        $made = $this->evidence();
        $lines = $this->lines($made['path']);
        $verify = fn (array $changed) => app(Evidence::class)->verifyFile($this->save($changed));

        $tampered = $lines;
        $e = json_decode($tampered[3], true);
        $e['action'] = 'auth.nothing_to_see';
        $tampered[3] = json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('was changed', $verify($tampered)['problems'][0]);

        $moved = $lines;
        $e = json_decode($moved[3], true);
        $e['actor_user_id'] = 999;
        $moved[3] = json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertFalse($verify($moved)['ok'], 'who did it is covered too');

        $dropped = $lines;
        unset($dropped[3]);
        $this->assertStringContainsString('header says', implode(' ', $verify(array_values($dropped))['problems']));

        $cut = array_slice($lines, 0, -1);
        $this->assertStringContainsString('cut short', implode(' ', $verify($cut)['problems']));

        $relinked = $lines;
        $e = json_decode($relinked[4], true);
        $e['prev_hash'] = str_repeat('a', 64);
        $relinked[4] = json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertFalse($verify($relinked)['ok']);

        $swapped = $lines;
        [$swapped[3], $swapped[4]] = [$swapped[4], $swapped[3]];
        $this->assertStringContainsString('out of order', implode(' ', $verify($swapped)['problems']));
    }

    private function save(array $lines): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'hub-evidence-test-');
        file_put_contents($path, implode("\n", $lines)."\n");

        return $path;
    }

    public function test_a_selection_is_authentic_but_cannot_prove_the_gaps(): void
    {
        $this->filled(8);
        $made = $this->evidence(['q' => 'room.created']);
        $check = app(Evidence::class)->verifyFile($made['path']);

        $this->assertTrue($check['ok']);
        $this->assertFalse($check['contiguous']);
        $this->assertSame(['room.created'], array_unique(array_column(array_map(fn ($l) => json_decode($l, true), array_slice($this->lines($made['path']), 1, -1)), 'action')));
        $this->artisan('audit:verify-file', ['file' => $made['path']])->expectsOutputToContain('holds a selection')->assertSuccessful();
    }

    public function test_the_command_checks_a_file_and_prints_its_hash(): void
    {
        $this->filled(3);
        $made = $this->evidence();

        $this->artisan('audit:verify-file', ['file' => $made['path']])->expectsOutputToContain('Every entry matches its hash')->expectsOutputToContain($made['sha256'])->assertSuccessful();

        $lines = $this->lines($made['path']);
        $e = json_decode($lines[2], true);
        $e['metadata'] = ['n' => 'forged'];
        $lines[2] = json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->artisan('audit:verify-file', ['file' => $this->save($lines)])->expectsOutputToContain('was changed')->assertFailed();
        $this->artisan('audit:verify-file', ['file' => '/does/not/exist'])->assertFailed();
    }

    public function test_the_page_hands_out_the_file_and_writes_its_hash_into_the_trail(): void
    {
        $this->filled();
        $page = Livewire::actingAs($this->auditor())->test(AuditPage::class);

        $page->call('export', 'evidence')->assertFileDownloaded();
        $page->call('export', 'csv')->assertFileDownloaded();

        $entries = AuditLog::where('action', 'audit.exported')->orderBy('id')->get();
        $this->assertSame(['evidence', 'csv'], $entries->pluck('metadata.format')->all());
        foreach ($entries as $entry) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $entry->metadata['sha256']);
        }
        $page->call('export', 'pdf')->assertNotFound();
        $this->assertNull(Audit::firstBrokenLink());
    }

    // ── Finding things ────────────────────────────────────────────────────────────────

    public function test_a_person_is_found_as_the_one_who_did_it_and_as_the_one_it_concerned(): void
    {
        $alice = $this->makeUser(['employee'], ['name' => 'Alice Actor']);
        $bob = $this->makeUser(['employee'], ['name' => 'Bob Target']);
        Audit::log('user.updated', $bob, [], $alice);
        Audit::log('auth.login', $alice, [], $alice);
        Audit::log('auth.login', $this->makeUser(['employee']));

        $ids = fn (User $u) => TrailQuery::build(['actor' => (string) $u->id])->pluck('action')->all();
        $this->assertEqualsCanonicalizing(['user.updated', 'auth.login'], $ids($alice));
        $this->assertSame(['user.updated'], $ids($bob), 'the person it concerned finds it too');
    }

    public function test_the_period_buttons_fill_in_the_dates_in_company_time(): void
    {
        $page = Livewire::actingAs($this->auditor())->test(AuditPage::class);

        $page->call('period', 'last_month')->assertSet('from', '2026-11-01')->assertSet('to', '2026-11-30');
        $page->call('period', 'this_month')->assertSet('from', '2026-12-01')->assertSet('to', '2026-12-14');
        $page->call('period', 'last_quarter')->assertSet('from', '2026-07-01')->assertSet('to', '2026-09-30');
        $page->call('period', 'this_year')->assertSet('from', '2026-01-01');
        $page->call('period', 'someday')->assertNotFound();
    }

    public function test_the_page_offers_the_evidence_the_report_and_the_access_review(): void
    {
        $this->actingAs($this->auditor())->get('/admin/audit')->assertOk()->assertSee('Evidence file')->assertSee('Report (print)')->assertSee('Access review')->assertSee('Last quarter');
    }

    // ── The printed report ────────────────────────────────────────────────────────────

    public function test_the_report_states_the_selection_and_that_the_trail_checks_out(): void
    {
        $this->filled(4);
        $auditor = $this->auditor();

        $this->actingAs($auditor)->get('/admin/audit/report?area=room')->assertOk()->assertSee('Audit trail report')->assertSee('The audit trail is intact.')
            ->assertSee('room.created')->assertDontSee('auth.login</code>', false)->assertSee('Audit Alex')->assertSee('Print or save as PDF');
        $this->assertDatabaseHas('audit_logs', ['action' => 'audit.report']);

        DB::table('audit_logs')->insert(['action' => 'forged', 'prev_hash' => 'x', 'hash' => 'y', 'created_at' => now()->utc()->format('Y-m-d H:i:s')]);
        $this->get('/admin/audit/report')->assertSee('BROKEN');
    }

    public function test_only_people_who_may_read_the_trail_get_the_reports(): void
    {
        $employee = $this->makeUser(['employee']);
        foreach (['/admin/audit/report', '/admin/audit/access', '/admin/audit/access.csv'] as $url) {
            $this->actingAs($employee)->get($url)->assertForbidden();
        }
        auth()->logout();
        $this->get('/admin/audit/report')->assertRedirect();
    }

    // ── The access review ─────────────────────────────────────────────────────────────

    public function test_the_access_review_lists_who_can_do_what_and_what_looks_wrong(): void
    {
        $lead = $this->makeUser(['manager'], ['name' => 'Manager Mia', 'last_login_at' => now()->subDays(2)]);
        DB::table('role_user')->where('user_id', $lead->id)->update(['department_id' => Department::where('key', 'logistics')->value('id')]);
        $lead->departments()->attach(Department::where('key', 'logistics')->value('id'), ['is_lead' => true]);
        $this->makeUser(['employee'], ['name' => 'Never Nick']);
        $this->makeUser(['employee'], ['name' => 'Old Olga', 'last_login_at' => now()->subDays(200)]);
        $left = $this->makeUser(['manager'], ['name' => 'Left Larry', 'is_active' => false]);
        $auditor = $this->auditor();

        $this->actingAs($auditor)->get('/admin/audit/access')->assertOk()->assertSee('Access review')->assertSee('Manager Mia')->assertSee('(Logistics)')->assertSee('Logistics*')
            ->assertSee('Deactivated')->assertSee('never')->assertSee('Reviewed by')->assertSee('everything');
        $page = $this->get('/admin/audit/access');
        $page->assertSee('Deactivated people who still hold roles');
        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/Deactivated people who still hold roles<\/dt><dd>1</', $html);
        $this->assertDatabaseHas('audit_logs', ['action' => 'audit.access_review']);
        $this->assertNotNull($left);
    }

    public function test_the_access_review_as_a_spreadsheet_cannot_run_a_formula(): void
    {
        $this->makeUser(['employee'], ['name' => '=HYPERLINK("http://evil.example")', 'email' => 'evil@example.test']);
        $csv = $this->actingAs($this->auditor())->get('/admin/audit/access.csv')->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBFName,Email,Status", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('Audit Alex', $csv);
    }
}
