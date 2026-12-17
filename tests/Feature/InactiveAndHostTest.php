<?php

namespace Tests\Feature;

use App\Models\HubApp;
use App\Support\Urls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class InactiveAndHostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    public function test_a_deactivated_person_holds_no_permission_and_sees_no_tiles(): void
    {
        $admin = $this->makeUser(['admin']);
        $tile = HubApp::create(['key' => 'secret-app', 'kind' => 'link', 'name' => ['en' => 'Secret'], 'url' => 'https://x.example', 'visibility' => 'auth', 'sort_order' => 1])->fresh();
        $this->assertTrue($tile->visibleTo($admin));

        $admin->update(['is_active' => false]);
        $admin = $admin->fresh();

        $this->assertFalse($admin->isAdmin());
        $this->assertFalse($admin->hasPermissionAnywhere('users.view'));
        $this->assertFalse($admin->can('users.view'));
        $this->assertFalse($tile->visibleTo($admin));
    }

    public function test_deactivating_ends_every_session_and_the_remember_cookie(): void
    {
        $person = $this->makeUser(['employee']);
        $person->forceFill(['remember_token' => 'old-token'])->save();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $person->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('sessions')->insert(['id' => 's2', 'user_id' => $person->id, 'payload' => '', 'last_activity' => time()]);

        $person->update(['is_active' => false]);

        $this->assertSame(0, DB::table('sessions')->where('user_id', $person->id)->count());
        $this->assertNotSame('old-token', $person->fresh()->remember_token);
    }

    public function test_a_session_that_was_open_when_the_person_was_deactivated_is_signed_out_on_the_next_request(): void
    {
        $person = $this->makeUser(['employee']);
        $this->actingAs($person)->get('/rooms/mine')->assertOk();

        $person->update(['is_active' => false]);

        $this->actingAs($person->fresh())->get('/rooms/mine')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_livewire_style_requests_from_a_deactivated_person_get_401_so_the_page_asks_to_sign_in(): void
    {
        $person = $this->makeUser(['employee'], ['is_active' => false]);

        $this->actingAs($person)->withHeader('X-Livewire', '1')->get('/rooms/mine')->assertUnauthorized();
    }

    public function test_links_are_built_from_app_url_not_from_the_host_header(): void
    {
        config(['app.url' => 'https://hub.company.example']);
        Urls::pin((string) config('app.url'));

        $this->withServerVariables(['HTTP_HOST' => 'evil.example'])->get('/');

        $this->assertStringStartsWith('https://hub.company.example', route('home'));
        $this->assertStringNotContainsString('evil.example', route('rooms.index'));
        URL::forceRootUrl(null);
    }

    public function test_pinning_is_skipped_in_local_development_and_tests(): void
    {
        config(['app.url' => 'https://hub.company.example']);

        Urls::pinIfNeeded(); // the test environment

        $this->assertStringNotContainsString('hub.company.example', route('home'));
    }
}
