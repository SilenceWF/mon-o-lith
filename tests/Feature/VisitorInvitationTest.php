<?php

namespace Tests\Feature;

use App\Livewire\Admin\Settings as SettingsPage;
use App\Livewire\Visitors\Desk;
use App\Livewire\Visitors\Index;
use App\Mail\Visitors\VisitorInvitation;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Assets\Qr;
use App\Services\Privacy\PersonalData;
use App\Services\Visitors\Invitations;
use App\Services\Visitors\Visitors;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Invitations: a ticket with a QR code (a secret address), sent by email or copied, scanned or typed at the front desk. */
class VisitorInvitationTest extends TestCase
{
    use RefreshDatabase;
    use RoomsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRooms(); // Monday 14 December 2026, 09:00 in Athens
    }

    private function host(string $name = 'Host Hannah'): User
    {
        return $this->makeUser(['employee'], ['locale' => 'en', 'name' => $name]);
    }

    private function desk(): User
    {
        return $this->makeUser(['reception'], ['locale' => 'en', 'name' => 'Desk Dora']);
    }

    private function announce(User $host, array $over = []): Visitor
    {
        return app(Visitors::class)->register($host, $over + ['name' => 'Vera Visitor', 'company' => 'ACME', 'phone' => '+30 210 1234567', 'plate' => 'IAB1234', 'notes' => 'Needs a ramp', 'expected_on' => '2026-12-14', 'expected_time' => '11:00']);
    }

    private function mailOn(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'hub@example.test']);
        app(Settings::class)->set('mail', ['sending_enabled' => true]);
        Mail::fake();
    }

    // ── The ticket ────────────────────────────────────────────────────────────────────

    public function test_every_visit_gets_an_unguessable_address_and_a_short_code_people_can_read_out(): void
    {
        $host = $this->host();
        $codes = [];
        for ($i = 0; $i < 25; $i++) {
            $v = $this->announce($host, ['name' => "Visitor $i"]);
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $v->token);
            $this->assertMatchesRegularExpression('/^['.Visitor::CODE_ALPHABET.']{6}$/', $v->code);
            $this->assertMatchesRegularExpression('/^[A-Z2-9]{3}-[A-Z2-9]{3}$/', $v->codeLabel());
            $codes[] = $v->code;
        }
        $this->assertCount(25, array_unique($codes));
        $this->assertStringNotContainsString('0', Visitor::CODE_ALPHABET.Visitor::CODE_ALPHABET);
        $this->assertSame(0, preg_match('/[01ILO]/', Visitor::CODE_ALPHABET), 'no look-alikes');
    }

    public function test_the_ticket_page_shows_a_visitor_what_they_need_and_nothing_else(): void
    {
        $host = $this->host();
        $v = $this->announce($host, ['locale' => 'en']);

        $response = $this->get('/v/'.$v->token)->assertOk()
            ->assertSee('Vera Visitor')->assertSee('Monday 14 December 2026')->assertSee('11:00')->assertSee('Host Hannah')
            ->assertSee($v->codeLabel())->assertSee('Example Street')->assertSee('class="qr"', false)->assertSee('noindex', false)
            ->assertDontSee('IAB1234')->assertDontSee('1234567')->assertDontSee('Needs a ramp')->assertDontSee($host->email);
        $this->assertStringContainsString('lang="en"', $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('noindex, nofollow, noarchive', $response->headers->get('X-Robots-Tag'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        $expected = app(Qr::class)->svg(route('visitors.ticket', $v->token), 260, 'QR code for the front desk');
        $this->assertStringContainsString($expected, $response->getContent(), 'the QR code carries the ticket address');
    }

    public function test_a_visitor_gets_a_clean_page_and_staff_keep_the_app_around_it(): void
    {
        $host = $this->host();
        $v = $this->announce($host, ['locale' => 'en']);

        $guest = $this->get('/v/'.$v->token)->assertOk()->assertSee('Vera Visitor')->assertSee('Privacy')->getContent();
        foreach (['hub:palette', 'hub:signin', 'dock-panel', 'class="tabbar"'] as $shell) {
            $this->assertStringNotContainsString($shell, $guest, "the visitor does not need $shell");
        }

        $staff = $this->actingAs($host)->get('/v/'.$v->token)->assertOk()->getContent();
        $this->assertStringContainsString('hub:palette', $staff);
    }

    public function test_the_ticket_speaks_the_language_of_the_invitation(): void
    {
        $v = $this->announce($this->host(), ['locale' => 'el']);
        $this->get('/v/'.$v->token)->assertOk()->assertSee('Δείξτε αυτόν τον κωδικό');
    }

    public function test_unknown_or_malformed_addresses_are_not_found(): void
    {
        $this->get('/v/'.str_repeat('a', 32))->assertNotFound();
        $this->get('/v/short')->assertNotFound();
        $this->get('/v/'.str_repeat('a', 33))->assertNotFound();
    }

    public function test_a_cancelled_old_or_used_ticket_says_so_and_shows_no_code(): void
    {
        $host = $this->host();
        $cancelled = $this->announce($host, ['locale' => 'en']);
        app(Visitors::class)->cancel($host, $cancelled);
        $this->get('/v/'.$cancelled->token)->assertOk()->assertSee('This visit was cancelled')->assertDontSee('class="qr"', false);

        $old = $this->announce($host, ['expected_on' => '2026-12-14', 'locale' => 'en']);
        $this->travelTo(now()->addDays(3));
        $this->get('/v/'.$old->token)->assertOk()->assertSee('no longer valid')->assertDontSee('class="qr"', false);

        $this->travelTo(Carbon::parse('2026-12-14 07:00:00', 'UTC'));
        $here = $this->announce($host, ['name' => 'Already Here', 'locale' => 'en']);
        app(Visitors::class)->checkIn($this->desk(), $here);
        $this->get('/v/'.$here->token)->assertOk()->assertSee('You are checked in')->assertDontSee('class="qr"', false);
    }

    public function test_the_front_desk_sees_a_visitor_card_and_taps_arrived(): void
    {
        $host = $this->host();
        $v = $this->announce($host);
        $desk = $this->desk();

        $this->actingAs($desk)->get('/v/'.$v->token)->assertOk()->assertSee('IAB1234')->assertSee('Needs a ramp')->assertSee('Arrived');
        $this->post('/v/'.$v->token.'/arrived')->assertRedirect('/v/'.$v->token);
        $this->assertSame('arrived', $v->fresh()->status());
        $this->assertSame(1, $host->notifications()->count());
        $this->get('/v/'.$v->token)->assertSee('On site')->assertDontSee('<button class="btn-primary">', false);
    }

    public function test_only_the_front_desk_can_check_somebody_in_from_a_ticket(): void
    {
        $host = $this->host();
        $v = $this->announce($host);

        $this->post('/v/'.$v->token.'/arrived')->assertRedirect('/login');
        $this->actingAs($host)->post('/v/'.$v->token.'/arrived')->assertForbidden();
        $this->actingAs($this->host('Other Olga'))->post('/v/'.$v->token.'/arrived')->assertForbidden();
        $this->assertSame('expected', $v->fresh()->status());
        // A host looking at their own visitor's address sees what the visitor sees.
        $this->actingAs($host)->get('/v/'.$v->token)->assertOk()->assertDontSee('IAB1234');
    }

    // ── The email ─────────────────────────────────────────────────────────────────────

    public function test_the_invitation_is_emailed_with_the_ticket_and_replies_go_to_the_host(): void
    {
        $this->mailOn();
        $host = $this->host();
        $v = $this->announce($host, ['email' => ' Vera@Example.COM ', 'locale' => 'en']);
        $this->assertSame('vera@example.com', $v->email);

        app(Invitations::class)->send($host, $v);

        Mail::assertSent(VisitorInvitation::class, function (VisitorInvitation $mail) use ($host, $v) {
            $html = $mail->render();
            $this->assertTrue($mail->hasTo('vera@example.com'));
            $this->assertTrue($mail->hasReplyTo($host->email));
            foreach (['Hello Vera Visitor', 'Host Hannah', 'Monday 14 December 2026 at 11:00', 'Example Street', $v->codeLabel(), '/v/'.$v->token] as $expected) {
                $this->assertStringContainsString($expected, $html, $expected);
            }
            foreach (['IAB1234', '1234567', 'Needs a ramp'] as $private) {
                $this->assertStringNotContainsString($private, $html);
            }

            return true;
        });
        $this->assertNotNull($v->fresh()->invited_at);
        $entry = AuditLog::where('action', 'visitor.invited')->firstOrFail();
        $this->assertStringNotContainsString('example.com', json_encode($entry->metadata));
    }

    public function test_the_mail_is_in_the_language_chosen_for_the_invitation(): void
    {
        $this->mailOn();
        $host = $this->host();
        $v = $this->announce($host, ['email' => 'vera@example.com', 'locale' => 'el']);
        app(Invitations::class)->send($host, $v);
        Mail::assertSent(VisitorInvitation::class, fn (VisitorInvitation $m) => str_contains($m->render(), 'Γεια σας Vera Visitor') && str_contains($m->render(), 'lang="el"'));
    }

    public function test_the_sent_message_carries_the_qr_picture_inside_it(): void
    {
        $host = $this->host();
        $v = $this->announce($host, ['email' => 'vera@example.com', 'locale' => 'en']);

        $mailer = app('mail.manager')->mailer('array');
        $mailer->to($v->email)->send(new VisitorInvitation($v->ensureTicket()->load('host'), app(Invitations::class)->url($v)));

        $messages = $mailer->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $email = $messages[0]->getOriginalMessage();
        $this->assertCount(1, $email->getAttachments());
        $this->assertSame('image', $email->getAttachments()[0]->getMediaType());
        $this->assertStringContainsString('cid:', $email->getHtmlBody());
        $this->assertStringContainsString('/v/'.$v->token, $email->getTextBody());
        $this->assertSame($host->email, $email->getReplyTo()[0]->getAddress());
    }

    public function test_the_qr_code_is_a_real_picture_the_mail_can_embed(): void
    {
        $png = app(Qr::class)->png('https://hub.example.test/v/'.str_repeat('a', 32));
        $this->assertSame("\x89PNG", substr($png, 0, 4));
        $this->assertGreaterThan(200, imagesx(imagecreatefromstring($png)));
    }

    public function test_nothing_is_sent_when_mail_is_not_set_up_or_there_is_no_address(): void
    {
        Mail::fake();
        $host = $this->host();
        $withEmail = $this->announce($host, ['email' => 'vera@example.com']);
        try {
            app(Invitations::class)->send($host, $withEmail);
            $this->fail('mail is off');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('not set up', $e->errors()['email'][0]);
        }

        $this->mailOn();
        try {
            app(Invitations::class)->send($host, $this->announce($host, ['name' => 'No Email']));
            $this->fail('no address');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('email address', $e->errors()['email'][0]);
        }
        Mail::assertNothingSent();
        $this->assertNull($withEmail->fresh()->invited_at);
    }

    public function test_the_number_of_invitations_per_person_and_day_is_limited(): void
    {
        $this->mailOn();
        config(['portal.visitors.invites_per_day' => 2]);
        $host = $this->host();
        $a = $this->announce($host, ['name' => 'A', 'email' => 'a@example.com']);
        $b = $this->announce($host, ['name' => 'B', 'email' => 'b@example.com']);
        $c = $this->announce($host, ['name' => 'C', 'email' => 'c@example.com']);
        $invitations = app(Invitations::class);
        $invitations->send($host, $a);
        $invitations->send($host, $b);
        $invitations->send($host, $a->fresh()); // the same visitor again is not a new person
        $this->expectException(ValidationException::class);
        try {
            $invitations->send($host, $c);
        } finally {
            Mail::assertSent(VisitorInvitation::class, 3);
        }
    }

    public function test_only_the_host_or_the_front_desk_can_invite_and_not_after_arrival(): void
    {
        $this->mailOn();
        $host = $this->host();
        $v = $this->announce($host, ['email' => 'vera@example.com']);
        $invitations = app(Invitations::class);

        $this->expectException(HttpException::class);
        try {
            $invitations->send($this->host('Other Olga'), $v);
        } finally {
            $invitations->send($this->desk(), $v); // the desk may
            app(Visitors::class)->checkIn($this->desk(), $v);
            try {
                $invitations->send($host, $v->fresh());
                $this->fail('already arrived');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    // ── The form ──────────────────────────────────────────────────────────────────────

    public function test_a_host_can_announce_and_invite_in_one_step(): void
    {
        $this->mailOn();
        $host = $this->host();

        Livewire::actingAs($host)->test(Index::class)->call('openSheet')
            ->assertSee('Invitation')->assertSee('Send the invitation by email')
            ->set('name', 'Vera Visitor')->set('email', 'vera@example.com')->set('date', '2026-12-15')->set('sendInvite', true)
            ->call('saveVisitor')->assertHasNoErrors()->assertSet('sheet', false);

        $v = Visitor::firstOrFail();
        $this->assertSame('vera@example.com', $v->email);
        $this->assertNotNull($v->invited_at);
        Mail::assertSent(VisitorInvitation::class, 1);
    }

    public function test_a_bad_address_is_refused_and_a_failed_send_keeps_the_visit_and_the_sheet(): void
    {
        $this->mailOn();
        $host = $this->host();

        Livewire::actingAs($host)->test(Index::class)->call('openSheet')
            ->set('name', 'Vera Visitor')->set('email', 'not-an-address')->set('date', '2026-12-15')->call('saveVisitor')->assertHasErrors('email');
        $this->assertSame(0, Visitor::count());

        // The mail server refuses: the visit is still written down, the sheet stays open with the reason.
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        Livewire::actingAs($host)->test(Index::class)->call('openSheet')
            ->set('name', 'Vera Visitor')->set('email', 'vera@example.com')->set('date', '2026-12-15')->set('sendInvite', true)
            ->call('saveVisitor')->assertHasErrors('email')->assertSet('sheet', true);
        $this->assertSame(1, Visitor::count());
        $this->assertNull(Visitor::first()->invited_at);
    }

    public function test_without_mail_the_form_offers_the_link_to_copy(): void
    {
        $host = $this->host();
        $v = $this->announce($host);
        Livewire::actingAs($host)->test(Index::class)->call('openSheet', $v->id)
            ->assertSee('Email is not set up on this Hub')->assertDontSee('Send the invitation by email')
            ->assertSee('/v/'.$v->token)->assertSee($v->codeLabel());
    }

    public function test_the_list_marks_who_has_been_invited(): void
    {
        $this->mailOn();
        $host = $this->host();
        $v = $this->announce($host, ['email' => 'vera@example.com']);
        Livewire::actingAs($host)->test(Index::class)->assertDontSee('Invited');
        app(Invitations::class)->send($host, $v);
        Livewire::actingAs($host)->test(Index::class)->assertSee('Invited');
    }

    // ── The front desk finds a visit ──────────────────────────────────────────────────

    public function test_typing_a_scanned_address_or_the_short_code_jumps_to_that_visit(): void
    {
        $host = $this->host();
        $later = $this->announce($host, ['name' => 'Later Larry', 'expected_on' => '2026-12-18']);
        $desk = $this->desk();
        $url = route('visitors.ticket', $later->token);

        foreach ([$url, $later->token, strtolower($later->code), $later->codeLabel(), ' '.$later->code.' '] as $typed) {
            Livewire::actingAs($desk)->test(Desk::class)->set('find', $typed)
                ->assertSet('day', '2026-12-18')->assertSet('highlight', $later->id)->assertSet('find', '')->assertSee('Later Larry');
        }

        Livewire::actingAs($desk)->test(Desk::class)->set('find', 'ZZZZZZ')->assertSet('highlight', null)->assertSet('day', '2026-12-14');
        Livewire::actingAs($desk)->test(Desk::class)->set('find', 'Later')->assertSet('highlight', null)->assertSet('find', 'Later');
    }

    public function test_a_scan_of_a_cancelled_visit_does_not_highlight_it(): void
    {
        $host = $this->host();
        $v = $this->announce($host);
        app(Visitors::class)->cancel($host, $v);
        Livewire::actingAs($this->desk())->test(Desk::class)->set('find', $v->code)->assertSet('highlight', null)->assertSet('find', '')->assertDispatched('toast');
    }

    public function test_the_desk_list_shows_the_short_code_of_expected_visitors(): void
    {
        $v = $this->announce($this->host());
        Livewire::actingAs($this->desk())->test(Desk::class)->assertSee($v->codeLabel());
    }

    // ── Personal data ─────────────────────────────────────────────────────────────────

    public function test_the_email_is_removed_after_the_day_of_the_visit_and_the_record_after_the_retention_period(): void
    {
        $host = $this->host();
        $today = $this->announce($host, ['name' => 'Today', 'email' => 'today@example.com']);
        $later = $this->announce($host, ['name' => 'Later', 'email' => 'later@example.com', 'expected_on' => '2026-12-20']);
        $past = $this->announce($host, ['name' => 'Past', 'email' => 'past@example.com']);
        $past->update(['expected_on' => '2026-12-10']);

        $this->artisan('visitors:purge')->assertSuccessful();

        $this->assertSame('today@example.com', $today->fresh()->email);
        $this->assertSame('later@example.com', $later->fresh()->email);
        $this->assertNull($past->fresh()->email);
        $this->assertSame('Past', $past->fresh()->name, 'the record itself is kept for the retention period');
    }

    public function test_a_visitors_email_is_not_shown_in_search_the_wall_display_or_a_host_export(): void
    {
        $host = $this->host();
        $this->announce($host, ['email' => 'secret.visitor@example.com']);

        $this->assertStringNotContainsString('secret.visitor', json_encode(app(Visitors::class)->welcomeList()));
        $this->assertStringNotContainsString('secret.visitor', json_encode(app(PersonalData::class)->for($host)));
        $this->assertStringNotContainsString('secret.visitor', $this->actingAs($host)->getJson('/palette/search?q=Vera')->assertOk()->getContent());
    }

    public function test_the_privacy_notice_says_the_visitors_email_goes_early(): void
    {
        $this->withSession(['locale' => 'en'])->get('/privacy')->assertSee('removed after the day of the visit');
    }

    // ── Settings and strings ──────────────────────────────────────────────────────────

    public function test_the_address_and_information_for_visitors_are_set_in_settings_and_shown_on_the_ticket(): void
    {
        $admin = $this->makeUser(['admin'], ['locale' => 'en']);
        $v = $this->announce($this->host(), ['locale' => 'en']);

        Livewire::actingAs($admin)->test(SettingsPage::class)->set('visitorAddress', '5 Harbour Road, Piraeus')->set('visitorInfo.en', 'Use the blue door.')->set('visitorInfo.el', '')->call('saveCompany')->assertHasNoErrors();
        auth()->logout(); // the visitor is not signed in

        $this->assertSame(['en' => 'Use the blue door.'], setting('company.visitor_info'));
        $this->get('/v/'.$v->token)->assertSee('5 Harbour Road, Piraeus')->assertSee('Use the blue door.')->assertDontSee('Example Street');
    }

    public function test_english_and_greek_have_the_same_visitor_strings(): void
    {
        $en = array_keys(Arr::dot(require base_path('lang/en/visitors.php')));
        $el = array_keys(Arr::dot(require base_path('lang/el/visitors.php')));
        $this->assertSame([], array_values(array_diff($en, $el)), 'missing in Greek');
        $this->assertSame([], array_values(array_diff($el, $en)), 'missing in English');
    }
}
