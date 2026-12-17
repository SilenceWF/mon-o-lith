<?php

namespace Tests\Feature;

use App\Models\EntraCandidate;
use App\Models\User;
use App\Services\EntraSync;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EntraSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.microsoft' => ['client_id' => 'c', 'client_secret' => 's', 'tenant' => 'tenant-guid']]);
        app(Settings::class)->set('entra_sync', ['enabled' => true]);
    }

    private function directory(array $accounts): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok']),
            'graph.microsoft.com/*' => Http::response(['value' => array_map(fn ($a) => $a + [
                'accountEnabled' => true, 'assignedLicenses' => [['skuId' => 'x']], 'userType' => 'Member',
            ], $accounts)]),
        ]);
    }

    public function test_new_people_wait_for_approval_and_nobody_is_added_automatically(): void
    {
        $this->directory([['id' => 'm1', 'displayName' => 'New Person', 'mail' => 'new@example.test', 'userPrincipalName' => 'new@example.test', 'department' => 'Quality']]);

        $report = app(EntraSync::class)->run();

        $this->assertSame(['New Person <new@example.test>'], $report['new_candidates']);
        $this->assertSame(0, User::count());
        $this->assertSame('Quality', EntraCandidate::first()->department_hint);
    }

    public function test_existing_people_are_linked_by_email(): void
    {
        $person = $this->makeUser(['employee'], ['email' => 'ann@example.test']);
        $this->directory([['id' => 'm2', 'displayName' => 'Ann', 'mail' => 'ann@example.test', 'userPrincipalName' => 'ann@example.test']]);

        app(EntraSync::class)->run();

        $this->assertSame('m2', $person->fresh()->microsoft_id);
        $this->assertSame(0, EntraCandidate::count());
    }

    public function test_a_linked_person_is_not_handed_to_another_account_that_now_holds_their_address(): void
    {
        $person = $this->makeUser(['employee'], ['email' => 'recycled@example.test', 'microsoft_id' => 'm-old']);
        $this->directory([['id' => 'm-new', 'displayName' => 'Namesake', 'mail' => 'recycled@example.test', 'userPrincipalName' => 'recycled@example.test']]);

        app(EntraSync::class)->run();

        $this->assertSame('m-old', $person->fresh()->microsoft_id, 'the link follows the account, not the address');
    }

    public function test_people_whose_account_was_disabled_are_deactivated_but_administrators_never(): void
    {
        $leaver = $this->makeUser(['employee'], ['email' => 'gone@example.test', 'microsoft_id' => 'm3']);
        $boss = $this->makeUser(['admin'], ['email' => 'boss@example.test', 'microsoft_id' => 'm4']);
        $stay = $this->makeUser(['employee'], ['email' => 'stay@example.test', 'microsoft_id' => 'm5']);
        $this->directory([
            ['id' => 'm3', 'displayName' => 'Gone', 'mail' => 'gone@example.test', 'userPrincipalName' => 'gone@example.test', 'accountEnabled' => false],
            ['id' => 'm4', 'displayName' => 'Boss', 'mail' => 'boss@example.test', 'userPrincipalName' => 'boss@example.test', 'accountEnabled' => false],
            ['id' => 'm5', 'displayName' => 'Stay', 'mail' => 'stay@example.test', 'userPrincipalName' => 'stay@example.test'],
        ]);

        $report = app(EntraSync::class)->run();

        $this->assertFalse($leaver->fresh()->is_active);
        $this->assertTrue($boss->fresh()->is_active, 'administrators are never deactivated by the sync');
        $this->assertTrue($stay->fresh()->is_active);
        $this->assertTrue($report['applied_deactivations']);
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        $this->makeUser(['employee'], ['email' => 'gone@example.test', 'microsoft_id' => 'm3']);
        $this->directory([['id' => 'm3', 'displayName' => 'Gone', 'mail' => 'gone@example.test', 'userPrincipalName' => 'gone@example.test', 'accountEnabled' => false]]);

        $report = app(EntraSync::class)->run(dryRun: true);

        $this->assertTrue($report['dry_run']);
        $this->assertTrue(User::first()->is_active);
        $this->assertSame(0, EntraCandidate::count());
    }

    public function test_the_safety_brake_stops_mass_deactivation(): void
    {
        foreach (range(1, 12) as $i) {
            $this->makeUser(['employee'], ['email' => "p$i@example.test", 'microsoft_id' => "id$i"]);
        }
        // The directory suddenly lists only one person (wrong tenant, lost permission…).
        $this->directory([['id' => 'id1', 'displayName' => 'P1', 'mail' => 'p1@example.test', 'userPrincipalName' => 'p1@example.test']]);

        $report = app(EntraSync::class)->run();

        $this->assertTrue($report['brake']);
        $this->assertFalse($report['applied_deactivations']);
        $this->assertSame(12, User::where('is_active', true)->count());
    }
}
