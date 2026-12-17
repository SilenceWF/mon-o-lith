<?php

namespace Tests\Feature;

use App\Livewire\Home;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    public function test_visitors_see_the_open_shell_with_a_sign_in_button_and_no_admin_entry(): void
    {
        $this->get('/')->assertOk()
            ->assertSee(__('ui.auth.sign_in'))
            ->assertSee('hub:signin', false)
            ->assertDontSee(route('admin.home'));
    }

    public function test_the_admin_entry_is_shown_only_to_people_who_can_use_it(): void
    {
        $this->actingAs($this->makeUser(['employee']))->get('/')->assertDontSee(route('admin.home'));
        $this->actingAs($this->makeUser(['auditor']))->get('/')->assertSee(route('admin.home'));
        $this->actingAs($this->makeUser(['admin']))->get('/')->assertSee(route('admin.home'));
        // A manager of one department has no company-wide administration rights, so no entry either.
        $this->actingAs($this->makeUser([['manager', 'quality']]))->get('/')->assertDontSee(route('admin.home'));
    }

    public function test_visitors_are_sent_to_sign_in_for_the_administration(): void
    {
        foreach (['admin.home', 'admin.users', 'admin.roles', 'admin.audit', 'admin.settings'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
    }

    public function test_every_admin_page_checks_its_own_permission(): void
    {
        $employee = $this->makeUser(['employee']);
        $auditor = $this->makeUser(['auditor']);
        $admin = $this->makeUser(['admin']);

        foreach (['admin.home', 'admin.users', 'admin.departments', 'admin.roles', 'admin.apps', 'admin.entra', 'admin.settings', 'admin.audit'] as $route) {
            $this->actingAs($employee)->get(route($route))->assertForbidden();
            $this->actingAs($admin)->get(route($route))->assertOk();
        }
        $this->actingAs($auditor)->get(route('admin.audit'))->assertOk();
        $this->actingAs($auditor)->get(route('admin.settings'))->assertForbidden();
        $this->actingAs($auditor)->get(route('admin.home'))->assertOk()->assertDontSee(route('admin.settings'));
    }

    public function test_the_home_page_greets_by_first_name_and_lists_allowed_tiles(): void
    {
        $person = $this->makeUser(['employee'], ['name' => 'Ελένη Καραγιάννη']);
        app()->setLocale('el'); // component tests skip the locale middleware

        Livewire::actingAs($person)->test(Home::class)
            ->assertSee('Ελένη')
            ->assertDontSee('Καραγιάννη')
            ->assertSee('Εκπαίδευση')
            ->assertSee(__('ui.home.soon'));
    }

    public function test_visitors_are_told_how_many_apps_wait_behind_sign_in(): void
    {
        Livewire::test(Home::class)->assertSee('5');
    }
}
