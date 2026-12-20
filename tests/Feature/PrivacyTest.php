<?php

namespace Tests\Feature;

use App\Livewire\Admin\Privacy as PrivacyPage;
use App\Livewire\Admin\Settings;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Board;
use App\Models\BoardComment;
use App\Models\Department;
use App\Models\PushSubscription;
use App\Models\Reminder;
use App\Models\Todo;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\ReminderDue;
use App\Services\Assets\Equipment;
use App\Services\Audit;
use App\Services\Boards\BoardSocial;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\PersonalData;
use App\Services\Push\Push;
use App\Services\Rooms\Bookings;
use App\Services\Visitors\Visitors;
use App\Support\Privacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

/** GDPR tools: retention, nightly deletion, my data, anonymising people who left, the notice, and an audit trail with little personal data. */
class PrivacyTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms(); // Monday 14 December 2026, 09:00 in Athens
    }

    private function admin(): User
    {
        return $this->makeUser(['admin'], ['locale' => 'en', 'name' => 'Admin Anna']);
    }

    private function leaver(string $name = 'Leaving Larry'): User
    {
        $user = $this->makeUser(['employee'], ['locale' => 'en', 'name' => $name, 'email' => 'larry@company.example', 'job_title' => 'Driver']);
        $user->departments()->attach(Department::where('key', 'logistics')->first());

        return $user;
    }

    private function privacy(): Privacy
    {
        return app(Privacy::class);
    }

    // ── Retention ─────────────────────────────────────────────────────────────────────

    public function test_the_defaults_are_short_and_a_change_is_kept_within_limits(): void
    {
        $p = $this->privacy();
        $this->assertSame([90, 90, 90, 12], [$p->value('visitors'), $p->value('notifications'), $p->value('devices'), $p->value('leavers')]);

        $p->save(['visitors' => 30, 'notifications' => 5, 'devices' => 9999, 'leavers' => 0]);
        $this->assertSame(30, $p->value('visitors'));
        $this->assertSame(90, $p->value('notifications'), 'below the smallest allowed: the default stays');
        $this->assertSame(90, $p->value('devices'));
        $this->assertSame(0, $p->value('leavers'), '0 switches automatic anonymising off');
        $this->assertTrue($p->isCustom('visitors'));

        $p->reset();
        $this->assertSame(90, $p->value('visitors'));
        $this->assertSame(12, $p->value('leavers'));
    }

    public function test_the_nightly_deletion_uses_the_periods(): void
    {
        $user = $this->makeUser(['employee'], ['locale' => 'en']);
        $note = fn (int $daysAgo, string $id) => DB::table('notifications')->insert(['id' => $id, 'type' => 'x', 'notifiable_type' => 'user', 'notifiable_id' => $user->id, 'data' => '{"title":"t"}', 'created_at' => now()->subDays($daysAgo), 'updated_at' => now()]);
        $note(120, '11111111-1111-1111-1111-111111111111');
        $note(10, '22222222-2222-2222-2222-222222222222');
        $push = app(Push::class);
        $old = $push->subscribe($user, 'https://fcm.googleapis.com/fcm/send/old', 'k', 'a');
        $old->forceFill(['updated_at' => now()->subDays(120), 'last_used_at' => null])->saveQuietly();
        $fresh = $push->subscribe($user, 'https://fcm.googleapis.com/fcm/send/fresh', 'k', 'a');
        $used = $push->subscribe($user, 'https://fcm.googleapis.com/fcm/send/used', 'k', 'a');
        $used->forceFill(['updated_at' => now()->subDays(120), 'last_used_at' => now()->subDays(5)])->saveQuietly();

        $this->artisan('privacy:prune')->assertSuccessful();

        $this->assertSame(['22222222-2222-2222-2222-222222222222'], DB::table('notifications')->pluck('id')->all());
        $this->assertNull(PushSubscription::find($old->id));
        $this->assertNotNull(PushSubscription::find($fresh->id));
        $this->assertNotNull(PushSubscription::find($used->id), 'a device that received something recently is in use');

        $this->privacy()->save(['notifications' => 7]);
        $this->artisan('privacy:prune')->assertSuccessful();
        $this->assertSame(0, DB::table('notifications')->count(), 'ten days old is past the new seven');
    }

    public function test_a_device_that_checks_in_again_is_kept_alive(): void
    {
        $user = $this->makeUser(['employee'], ['locale' => 'en']);
        $sub = app(Push::class)->subscribe($user, 'https://fcm.googleapis.com/fcm/send/dev', 'k', 'a');
        $sub->forceFill(['updated_at' => now()->subDays(100)])->saveQuietly();

        $this->travelTo(now()->addDay());
        app(Push::class)->subscribe($user, 'https://fcm.googleapis.com/fcm/send/dev', 'k', 'a'); // the browser says it is still there

        $this->assertTrue($sub->fresh()->updated_at->greaterThan(now()->subHour()));
        $this->artisan('privacy:prune')->assertSuccessful();
        $this->assertNotNull(PushSubscription::find($sub->id));
    }

    public function test_visitor_records_follow_the_visitor_period(): void
    {
        $host = $this->makeUser(['employee'], ['locale' => 'en']);
        $v = app(Visitors::class)->register($host, ['name' => 'Old Ollie', 'expected_on' => '2026-12-14']);
        $v->update(['expected_on' => now()->subDays(40)->format('Y-m-d')]);
        $this->artisan('visitors:purge')->assertSuccessful();
        $this->assertNotNull(Visitor::find($v->id), '40 days is within 90');

        $this->privacy()->save(['visitors' => 30]);
        $this->artisan('visitors:purge')->assertSuccessful();
        $this->assertNull(Visitor::find($v->id));
    }

    // ── People who left ───────────────────────────────────────────────────────────────

    public function test_deactivating_remembers_the_date_and_reactivating_forgets_it(): void
    {
        $user = $this->leaver();
        $this->assertNull($user->deactivated_at);
        $user->update(['is_active' => false]);
        $this->assertNotNull($user->fresh()->deactivated_at);
        $first = $user->fresh()->deactivated_at;

        $this->travel(5)->days();
        $user->fresh()->update(['name' => 'Renamed']);
        $this->assertTrue($user->fresh()->deactivated_at->equalTo($first), 'other changes do not move the date');

        $user->fresh()->update(['is_active' => true]);
        $this->assertNull($user->fresh()->deactivated_at);
    }

    public function test_the_nightly_job_anonymises_only_those_who_left_long_enough_ago(): void
    {
        $old = $this->leaver('Left Long Ago');
        $old->forceFill(['is_active' => false])->save();
        $old->forceFill(['deactivated_at' => now()->subMonths(13)])->saveQuietly();
        $recent = $this->makeUser(['employee'], ['locale' => 'en', 'name' => 'Left Recently', 'email' => 'recent@company.example']);
        $recent->forceFill(['is_active' => false])->save();
        $recent->forceFill(['deactivated_at' => now()->subMonths(3)])->saveQuietly();
        $active = $this->makeUser(['employee'], ['locale' => 'en', 'name' => 'Still Here']);

        $this->artisan('privacy:anonymise-leavers')->assertSuccessful();

        $this->assertTrue($old->fresh()->isAnonymised());
        $this->assertFalse($recent->fresh()->isAnonymised());
        $this->assertSame('Still Here', $active->fresh()->name);
        $this->assertSame(1.0, (float) User::whereNotNull('anonymised_at')->count());

        $this->privacy()->save(['leavers' => 0]);
        $recent->forceFill(['deactivated_at' => now()->subMonths(60)])->saveQuietly();
        $this->artisan('privacy:anonymise-leavers')->assertSuccessful();
        $this->assertFalse($recent->fresh()->isAnonymised(), 'switched off');
    }

    public function test_anonymising_removes_what_identifies_and_keeps_the_records(): void
    {
        $admin = $this->admin();
        $larry = $this->leaver();
        $other = $this->makeUser(['employee'], ['locale' => 'en', 'name' => 'Other Olga']);
        // what Larry has
        Todo::create(['user_id' => $larry->id, 'title' => 'Private errand']);
        Reminder::create(['user_id' => $larry->id, 'title' => 'Private reminder', 'remind_at' => now()->addDay(), 'send_email' => false]);
        app(Push::class)->subscribe($larry, 'https://fcm.googleapis.com/fcm/send/larry', 'k', 'a');
        $larry->notify(new ReminderDue(Reminder::first()));
        $booking = app(Bookings::class)->create($larry, $this->input($this->room('room-2a'), ['title' => 'Route planning', 'date' => '2026-12-15']))->first();
        $loan = app(Equipment::class)->take($larry, Asset::where('key', 'car-01')->first(), ['purpose' => 'Delivery', 'fuel' => 'full']);
        app(Visitors::class)->register($larry, ['name' => 'Vera Visitor', 'expected_on' => '2026-12-14']);
        $personal = Board::create(['title' => 'My private ideas', 'scope' => Board::PERSONAL, 'owner_id' => $larry->id, 'members_can_edit' => false, 'rev' => 1]);
        $shared = Board::create(['title' => 'Team plan', 'scope' => Board::EVERYONE, 'owner_id' => $larry->id, 'members_can_edit' => false, 'rev' => 1]);
        app(BoardSocial::class)->comment($shared, $larry, ['body' => 'Looks good', 'x' => 1, 'y' => 1]);
        $larry->update(['is_active' => false]);

        $result = app(Anonymiser::class)->anonymise($larry->fresh(), $admin);

        $this->assertSame([__('privacy.former_employee', ['number' => $larry->id], 'el'), "anonymised-{$larry->id}@anonymised.invalid", null, null], [$result->name, $result->email, $result->job_title, $result->microsoft_id]);
        $this->assertNotNull($result->anonymised_at);
        $this->assertNull($result->password);
        $this->assertSame([0, 0, 0, 0, 0, 0], [Todo::where('user_id', $larry->id)->count(), Reminder::where('user_id', $larry->id)->count(), PushSubscription::where('user_id', $larry->id)->count(),
            DB::table('notifications')->where('notifiable_id', $larry->id)->count(), $larry->departments()->count(), $larry->roles()->count()]);
        $this->assertSame(0, Visitor::where('host_id', $larry->id)->count());
        $this->assertNull(Board::find($personal->id), 'a personal board is deleted');
        $this->assertNotNull(Board::find($shared->id), 'a shared board stays');
        $this->assertSame('Looks good', BoardComment::first()->body);
        $this->assertSame($larry->id, $booking->fresh()->user_id, 'the booking stays, now of nobody in particular');
        $this->assertSame($larry->id, $loan->fresh()->user_id);
        $this->assertSame('Route planning', $booking->fresh()->title);

        $entry = AuditLog::where('action', 'privacy.anonymised')->firstOrFail();
        $this->assertSame([$larry->id, $admin->id], [$entry->target_user_id, $entry->actor_user_id]);
        $this->assertNull(Audit::firstBrokenLink(), 'the audit trail is still intact');
        $this->assertNotNull($other->fresh()->name);
    }

    public function test_only_deactivated_people_can_be_anonymised_and_only_once(): void
    {
        $admin = $this->admin();
        $active = $this->leaver();
        $service = app(Anonymiser::class);

        $this->expectException(InvalidArgumentException::class);
        try {
            $service->anonymise($active, $admin);
        } finally {
            $this->assertFalse($active->fresh()->isAnonymised());
        }
    }

    public function test_nobody_can_anonymise_themselves_or_somebody_twice(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['is_active' => false])->save();
        try {
            app(Anonymiser::class)->anonymise($admin->fresh(), $admin->fresh());
            $this->fail('self');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('yourself', $e->getMessage());
        }

        $user = $this->leaver();
        $user->update(['is_active' => false]);
        app(Anonymiser::class)->anonymise($user->fresh());
        $this->expectException(InvalidArgumentException::class);
        app(Anonymiser::class)->anonymise($user->fresh());
    }

    // ── My data ───────────────────────────────────────────────────────────────────────

    public function test_my_data_has_what_is_mine_and_not_what_belongs_to_others_or_is_secret(): void
    {
        $me = $this->leaver('Data Dana');
        $other = $this->makeUser(['employee'], ['locale' => 'en', 'name' => 'Other Olga', 'email' => 'olga@company.example']);
        Todo::create(['user_id' => $me->id, 'title' => 'Renew passport']);
        Todo::create(['user_id' => $other->id, 'title' => 'Olga secret']);
        app(Bookings::class)->create($me, $this->input($this->room('room-2a'), ['title' => 'My meeting', 'date' => '2026-12-15']));
        app(Visitors::class)->register($me, ['name' => 'Vera Visitor', 'company' => 'ACME', 'phone' => '+30 210 1234567', 'plate' => 'IAB1234', 'expected_on' => '2026-12-14']);
        app(Push::class)->subscribe($me, 'https://fcm.googleapis.com/fcm/send/secret-endpoint', 'secret-p256dh', 'secret-auth', null, 'Chrome on Android');
        $me->update(['password' => 'a-secret-password']);

        $data = app(PersonalData::class)->for($me->fresh());
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);

        $this->assertSame(['Data Dana', 'larry@company.example', 'Driver'], [$data['account']['name'], $data['account']['email'], $data['account']['job_title']]);
        $this->assertSame(['Renew passport'], array_column($data['todos'], 'title'));
        $this->assertSame(['My meeting'], array_column($data['room_bookings'], 'title'));
        $this->assertSame([['date' => '2026-12-14', 'time' => null, 'company' => 'ACME', 'purpose' => null]], $data['visitors_you_hosted']);
        $this->assertSame('Chrome on Android', $data['devices_for_notifications'][0]['browser']);
        foreach (['Olga secret', 'olga@', 'Vera Visitor', '1234567', 'IAB1234', 'secret-endpoint', 'secret-p256dh', 'secret-auth', 'a-secret-password', 'remember_token'] as $never) {
            $this->assertStringNotContainsString($never, $json, $never);
        }
    }

    public function test_download_my_data_is_a_file_for_signed_in_people_and_is_recorded(): void
    {
        $this->get('/me/data')->assertRedirect();

        $me = $this->makeUser(['employee'], ['locale' => 'en', 'name' => 'Data Dana']);
        $response = $this->actingAs($me)->get('/me/data')->assertOk();
        $this->assertStringContainsString('attachment; filename="my-data-'.$me->id.'-', $response->headers->get('Content-Disposition'));
        $this->assertSame('Data Dana', json_decode($response->getContent(), true)['account']['name']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'privacy.exported', 'target_user_id' => $me->id]);
    }

    public function test_an_administrator_can_produce_somebodys_data_and_nobody_else_can(): void
    {
        $person = $this->makeUser(['employee'], ['locale' => 'en', 'name' => 'Asked Alex']);
        $this->actingAs($this->makeUser(['employee'], ['locale' => 'en']))->get('/admin/privacy/export/'.$person->id)->assertForbidden();

        $this->actingAs($this->admin())->get('/admin/privacy/export/'.$person->id)->assertOk()->assertJsonPath('account.name', 'Asked Alex');
        $entry = AuditLog::where('action', 'privacy.exported')->first();
        $this->assertSame(['admin', $person->id], [$entry->metadata['by'], $entry->target_user_id]);

        $person->update(['is_active' => false]);
        app(Anonymiser::class)->anonymise($person->fresh());
        $this->get('/admin/privacy/export/'.$person->id)->assertNotFound();
    }

    // ── The notice and the page ───────────────────────────────────────────────────────

    public function test_the_privacy_notice_is_public_and_says_what_is_kept_for_how_long(): void
    {
        $this->privacy()->save(['visitors' => 30]);
        $this->withSession(['locale' => 'en'])->get('/privacy')->assertOk()->assertSee('How the Hub treats your data', false)->assertSee('Visitors')->assertSee('30 days')->assertDontSee('[2,*]', false)->assertDontSee('{1}', false)
            ->assertSee('Audit trail')->assertSee('does not sell data')->assertDontSee('Download my data');

        $this->actingAs($this->makeUser(['employee'], ['locale' => 'en']))->get('/privacy')->assertOk()->assertSee('Download my data');
    }

    public function test_the_notice_names_the_data_protection_contact_when_there_is_one(): void
    {
        $this->withSession(['locale' => 'en'])->get('/privacy')->assertSee('it@helios-foods.example');

        Livewire::actingAs($this->admin())->test(Settings::class)
            ->set('privacyContact', 'dpo@helios-foods.example')->call('saveCompany')->assertHasNoErrors();
        $this->assertSame('dpo@helios-foods.example', setting('company.privacy_contact'));
        $this->withSession(['locale' => 'en'])->get('/privacy')->assertSee('dpo@helios-foods.example');
    }

    public function test_the_page_is_for_administrators_and_does_the_work(): void
    {
        $this->actingAs($this->makeUser(['employee'], ['locale' => 'en']))->get('/admin/privacy')->assertForbidden();
        $admin = $this->admin();
        $leaver = $this->leaver('Page Pete');
        $leaver->update(['is_active' => false]);
        $this->actingAs($admin)->get('/admin/privacy')->assertOk()->assertSee('Privacy and data')->assertSee('Page Pete')->assertSee('anonymised automatically on');

        Livewire::test(PrivacyPage::class)->set('values.visitors', 45)->set('values.leavers', 6)->call('saveRetention')->assertHasNoErrors();
        $this->assertSame([45, 6], [$this->privacy()->value('visitors'), $this->privacy()->value('leavers')]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'privacy.retention_changed']);

        Livewire::test(PrivacyPage::class)->set('values.visitors', 2)->call('saveRetention')->assertHasErrors('values.visitors');
        Livewire::test(PrivacyPage::class)->call('resetRetention');
        $this->assertSame(90, $this->privacy()->value('visitors'));

        Livewire::test(PrivacyPage::class)->call('anonymise', $leaver->id)->assertDontSee('Page Pete');
        $this->assertTrue($leaver->fresh()->isAnonymised());
        Livewire::test(PrivacyPage::class)->call('anonymise', $admin->id); // an active person: refused with a message, nothing happens
        $this->assertFalse($admin->fresh()->isAnonymised());
        Livewire::test(PrivacyPage::class)->call('verifyAudit')->assertSee('The audit trail is intact.');
    }

    public function test_a_visitor_who_asks_to_be_forgotten_is_deleted_by_an_administrator(): void
    {
        $host = $this->makeUser(['employee'], ['locale' => 'en']);
        $v = app(Visitors::class)->register($host, ['name' => 'Forgetful Fiona', 'company' => 'ACME', 'email' => 'fiona@example.com', 'expected_on' => '2026-12-14']);
        app(Visitors::class)->register($host, ['name' => 'Keep Kevin', 'expected_on' => '2026-12-14']);

        $this->actingAs($this->makeUser(['employee'], ['locale' => 'en']));
        Livewire::test(PrivacyPage::class)->assertForbidden();

        $page = Livewire::actingAs($this->admin())->test(PrivacyPage::class);
        $page->set('findVisitor', 'fi')->assertDontSee('Forgetful Fiona'); // too short to search
        $page->set('findVisitor', 'fiona@')->assertSee('Forgetful Fiona')->assertDontSee('Keep Kevin');
        $page->call('eraseVisitor', $v->id)->assertDontSee('Forgetful Fiona');
        $this->assertNull(Visitor::find($v->id));
        $this->assertSame(1, Visitor::count());
        $entry = AuditLog::where('action', 'privacy.visitor_erased')->firstOrFail();
        $this->assertSame($v->id, $entry->metadata['visitor']);
        $this->assertStringNotContainsString('Fiona', json_encode($entry->metadata));
    }

    public function test_the_page_finds_people_for_a_data_request(): void
    {
        $this->makeUser(['employee'], ['locale' => 'en', 'name' => 'Findable Fay', 'email' => 'fay@company.example']);
        Livewire::actingAs($this->admin())->test(PrivacyPage::class)->set('find', 'fay@')->assertSee('Findable Fay')->set('find', '%')->assertDontSee('Findable Fay');
    }

    // ── The audit trail holds little personal data ───────────────────────────────────

    public function test_ip_addresses_are_shortened_when_written(): void
    {
        $this->assertSame('203.0.113.0', Audit::ip('203.0.113.77'));
        $this->assertSame('2001:db8:abcd::', Audit::ip('2001:db8:abcd:12:34:56:78:9a'));
        $this->assertNull(Audit::ip(null));
        config(['portal.audit.ip' => 'full']);
        $this->assertSame('203.0.113.77', Audit::ip('203.0.113.77'));
        config(['portal.audit.ip' => 'none']);
        $this->assertNull(Audit::ip('203.0.113.77'));
    }

    public function test_a_failed_sign_in_records_a_code_not_the_address(): void
    {
        config(['portal.local_auth' => true]);
        $this->makeUser(['employee'], ['locale' => 'en', 'email' => 'real.person@company.example']);

        $this->post('/login', ['email' => 'real.person@company.example', 'password' => 'wrong'])->assertSessionHasErrors();

        $entry = AuditLog::where('action', 'auth.login_failed')->firstOrFail();
        $this->assertSame(Audit::pseudonym('real.person@company.example'), $entry->metadata['who']);
        $this->assertStringNotContainsString('real.person', json_encode($entry->metadata));
        $this->assertSame(Audit::pseudonym(' REAL.person@company.example '), $entry->metadata['who'], 'the same person gives the same code');
        $this->assertSame('127.0.0.0', $entry->ip_address);
    }

    public function test_no_audit_call_writes_an_email_or_a_persons_name(): void
    {
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'))) as $file) {
            if (! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }
            foreach (file($file->getPathname()) as $n => $line) {
                if (str_contains($line, 'Audit::log(') && preg_match("/'(email|to|name|job_title)' =>\s*\\\$(user|member|candidate|c|u|person)->/", $line)) {
                    $offenders[] = basename($file).':'.($n + 1);
                }
            }
        }
        $this->assertSame([], $offenders, 'the audit trail cannot be edited: keep personal data out of it');
    }
}
