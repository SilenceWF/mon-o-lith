<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Mockery;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        config(['portal.local_auth' => true]);
    }

    private function fakeMicrosoft(string $id, string $email, string $tenant = 'tenant-guid'): void
    {
        config(['services.microsoft.client_id' => 'client', 'services.microsoft.tenant' => $tenant]);
        $social = new SocialUser;
        $social->id = $id;
        $social->email = $email;
        $social->user = ['userPrincipalName' => $email];
        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andReturn($social);
        Socialite::shouldReceive('driver')->with('microsoft')->andReturn($provider);
    }

    public function test_the_sign_in_page_is_shown_to_visitors(): void
    {
        $this->get('/login')->assertOk()->assertSee(__('ui.auth.title'));
    }

    public function test_local_sign_in_works_and_is_audited(): void
    {
        $this->post('/login', ['email' => 'admin@helios-foods.example', 'password' => 'password'])->assertRedirect('/');

        $this->assertAuthenticated();
        $this->assertTrue(AuditLog::where('action', 'auth.login')->exists());
    }

    public function test_wrong_password_and_inactive_accounts_are_refused(): void
    {
        $this->post('/login', ['email' => 'admin@helios-foods.example', 'password' => 'wrong'])->assertSessionHasErrors('email');
        User::where('email', 'employee@helios-foods.example')->update(['is_active' => false]);
        $this->post('/login', ['email' => 'employee@helios-foods.example', 'password' => 'password'])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_repeated_failures_are_throttled(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/login', ['email' => 'admin@helios-foods.example', 'password' => 'nope']);
        }
        $this->post('/login', ['email' => 'admin@helios-foods.example', 'password' => 'password'])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_microsoft_sign_in_matches_the_roster_by_email_and_links_the_account(): void
    {
        $this->fakeMicrosoft('ms-123', 'employee@helios-foods.example');

        $this->get('/auth/microsoft/callback')->assertRedirect('/');

        $this->assertAuthenticated();
        $this->assertSame('ms-123', User::where('email', 'employee@helios-foods.example')->value('microsoft_id'));
    }

    public function test_microsoft_sign_in_refuses_people_who_are_not_on_the_roster(): void
    {
        $this->fakeMicrosoft('ms-999', 'stranger@elsewhere.example');

        $this->get('/auth/microsoft/callback')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertTrue(AuditLog::where('action', 'auth.sso_rejected')->exists());
    }

    public function test_microsoft_sign_in_does_not_link_by_address_unless_the_tenant_is_pinned(): void
    {
        $this->fakeMicrosoft('ms-evil', 'employee@helios-foods.example', 'common');

        $this->get('/auth/microsoft/callback')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertNull(User::where('email', 'employee@helios-foods.example')->value('microsoft_id'));
    }

    public function test_a_person_linked_to_one_microsoft_account_is_not_taken_over_by_another_with_their_address(): void
    {
        User::where('email', 'employee@helios-foods.example')->update(['microsoft_id' => 'ms-real']);
        $this->fakeMicrosoft('ms-impostor', 'employee@helios-foods.example');

        $this->get('/auth/microsoft/callback')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertSame('ms-real', User::where('email', 'employee@helios-foods.example')->value('microsoft_id'));
    }

    public function test_a_linked_person_signs_in_by_their_microsoft_account_id(): void
    {
        User::where('email', 'employee@helios-foods.example')->update(['microsoft_id' => 'ms-real']);
        $this->fakeMicrosoft('ms-real', 'changed-address@helios-foods.example', 'common');

        $this->get('/auth/microsoft/callback')->assertRedirect('/');

        $this->assertAuthenticated();
    }

    public function test_trying_one_password_on_many_accounts_from_one_address_is_throttled(): void
    {
        foreach (range(1, 30) as $i) {
            $this->post('/login', ['email' => "person$i@helios-foods.example", 'password' => 'Spring2026!']);
        }

        // Even the right password is refused for this address now, whichever account it is for.
        $this->post('/login', ['email' => 'admin@helios-foods.example', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_one_account_attacked_from_many_addresses_is_throttled(): void
    {
        foreach (range(1, 20) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.$i"])->post('/login', ['email' => 'admin@helios-foods.example', 'password' => 'guess'.$i]);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])->post('/login', ['email' => 'admin@helios-foods.example', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_microsoft_sign_in_refuses_deactivated_people(): void
    {
        User::where('email', 'employee@helios-foods.example')->update(['is_active' => false]);
        $this->fakeMicrosoft('ms-5', 'employee@helios-foods.example');

        $this->get('/auth/microsoft/callback')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_return_to_only_accepts_paths_on_this_site(): void
    {
        $this->get('/login?return=/rooms')->assertOk();
        $this->assertSame(url('/rooms'), session('url.intended'));

        $this->flushSession();
        foreach (['https://evil.example/x', '//evil.example', '/\\evil.example', 'javascript:alert(1)'] as $bad) {
            $this->get('/login?return='.urlencode($bad));
            $this->assertNull(session('url.intended'), $bad);
        }
    }

    public function test_signing_out_returns_to_the_open_home_page(): void
    {
        $this->actingAs($this->makeUser())->post('/logout')->assertRedirect('/');

        $this->assertGuest();
    }
}
