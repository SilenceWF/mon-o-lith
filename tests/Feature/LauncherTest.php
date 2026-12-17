<?php

namespace Tests\Feature;

use App\Models\HubApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LauncherTest extends TestCase
{
    use RefreshDatabase;

    private function tile(string $key, array $attributes = []): HubApp
    {
        return HubApp::create($attributes + [
            'key' => $key, 'kind' => 'link', 'name' => ['en' => ucfirst($key)], 'url' => "https://$key.example", 'visibility' => 'auth', 'sort_order' => 1,
        ]);
    }

    public function test_until_a_pack_is_installed_everything_leads_to_setup(): void
    {
        $this->get('/')->assertRedirect('/setup');
        $this->get('/setup')->assertOk();

        config(['portal.setup_token' => 'letmein']);
        $this->post('/setup', ['token' => 'letmein', 'demo' => 1])->assertRedirect('/login');
        $this->get('/setup')->assertRedirect('/login');
    }

    public function test_visitors_see_only_public_tiles(): void
    {
        $this->markInstalled();
        $this->tile('news', ['visibility' => 'public']);
        $this->tile('payroll', ['visibility' => 'auth']);
        $this->tile('audit', ['visibility' => 'permission', 'permission' => 'audit.view']);

        $this->get('/')->assertOk()->assertSee('News')->assertDontSee('Payroll')->assertDontSee('Audit');
    }

    public function test_signed_in_people_see_auth_tiles_and_permission_tiles_they_hold(): void
    {
        $this->markInstalled();
        $this->tile('news', ['visibility' => 'public']);
        $this->tile('payroll', ['visibility' => 'auth']);
        $this->tile('audit', ['visibility' => 'permission', 'permission' => 'audit.view']);

        $this->actingAs($this->makeUser(['employee']))->get('/')->assertSee('News')->assertSee('Payroll')->assertDontSee('Audit');
        $this->actingAs($this->makeUser(['auditor']))->get('/')->assertSee('Audit');
    }

    public function test_a_department_scoped_permission_is_enough_to_see_a_tile(): void
    {
        $this->markInstalled();
        $this->tile('people', ['visibility' => 'permission', 'permission' => 'users.view']);

        $this->actingAs($this->makeUser([['manager', 'logistics']]))->get('/')->assertSee('People');
    }

    public function test_disabled_tiles_are_hidden_from_everyone(): void
    {
        $this->markInstalled();
        $tile = $this->tile('old', ['visibility' => 'public', 'is_enabled' => false]);

        $this->assertFalse($tile->visibleTo(null));
        $this->assertFalse($tile->visibleTo($this->makeUser(['admin'])));
    }

    public function test_coming_soon_tiles_do_not_link_anywhere(): void
    {
        $this->markInstalled();
        $soon = $this->tile('expenses', ['kind' => 'soon', 'url' => null, 'visibility' => 'public']);

        $this->assertNull($soon->href());
        $this->get('/')->assertOk()->assertSee('Expenses');
    }
}
