<?php

namespace Tests;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** Install the fictional demo company (departments, roles, tiles, five people). */
    protected function installDemo(): void
    {
        $this->artisan('pack:install', ['path' => base_path('packs/demo')])->assertSuccessful();
        app(Settings::class)->flush();
    }

    /** Mark the app as installed without a full pack (enough for pages that only need "installed"). */
    protected function markInstalled(): void
    {
        app(Settings::class)->set('pack', ['slug' => 'test', 'version' => '1']);
        app(Settings::class)->set('company', ['name' => 'Test Co']);
        app(Settings::class)->set('locales', ['en']);
        app(Settings::class)->set('default_locale', 'en');
    }

    /**
     * @param  array<int, string|array{0: string, 1: string}>  $roles  role keys, or [role key, department key] for a scoped role
     */
    protected function makeUser(array $roles = ['employee'], array $attributes = []): User
    {
        static $n = 0;
        $n++;
        $user = User::create($attributes + ['name' => "Person $n", 'email' => "person$n@example.test", 'is_active' => true]);
        foreach ($roles as $assignment) {
            [$role, $department] = is_array($assignment) ? $assignment : [$assignment, null];
            $user->assignRole(Role::where('key', $role)->firstOrFail(), $department ? $this->department($department) : null);
        }

        return $user;
    }

    protected function department(string $key): Department
    {
        return Department::firstOrCreate(['key' => $key], ['name' => ['en' => ucfirst($key)]]);
    }
}
