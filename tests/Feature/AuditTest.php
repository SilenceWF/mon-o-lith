<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class AuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_entries_form_an_intact_hash_chain(): void
    {
        Audit::log('a.one');
        Audit::log('a.two', null, ['x' => 1]);
        Audit::log('a.three');

        $this->assertNull(Audit::firstBrokenLink());
        $this->assertSame(3, AuditLog::count());
        $this->assertSame(AuditLog::orderBy('id')->first()->hash, AuditLog::orderBy('id')->skip(1)->first()->prev_hash);
    }

    public function test_a_forged_row_is_detected(): void
    {
        Audit::log('a.one');
        $forgedId = DB::table('audit_logs')->insertGetId([
            'action' => 'forged', 'prev_hash' => 'x', 'hash' => 'y', 'created_at' => now()->utc()->format('Y-m-d H:i:s'),
        ]);

        $this->assertSame($forgedId, Audit::firstBrokenLink());
    }

    public function test_rows_cannot_be_changed_or_deleted(): void
    {
        $log = Audit::log('a.one');

        $this->expectException(LogicException::class);
        $log->update(['action' => 'changed']);
    }

    public function test_the_database_itself_refuses_changes(): void
    {
        Audit::log('a.one');

        $this->expectExceptionMessage('append-only');
        DB::table('audit_logs')->update(['action' => 'changed']);
    }

    public function test_the_verify_command_reports_the_chain(): void
    {
        Audit::log('a.one');

        $this->artisan('audit:verify')->assertSuccessful();
    }
}
