<?php

namespace App\Providers;

use App\Auth\Permissions;
use App\Mail\GraphTransport;
use App\Models\ConnectedApp;
use App\Models\Department;
use App\Models\HubApp;
use App\Models\Role;
use App\Models\Screen;
use App\Models\User;
use App\Modules\ModuleRegistry;
use App\Services\Push\MinishlinkTransport;
use App\Services\Push\PushTransport;
use App\Support\Settings;
use App\Support\Urls;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Microsoft\MicrosoftExtendSocialite;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
        $this->app->bind(PushTransport::class, MinishlinkTransport::class);

        // Modules are listed in config/portal.php. Registering one adds its permissions to the catalogue.
        $this->app->singleton(ModuleRegistry::class, function () {
            Permissions::flush();
            $registry = new ModuleRegistry;
            foreach ((array) config('portal.modules', []) as $class) {
                $registry->register(new $class);
            }

            return $registry;
        });
    }

    public function boot(): void
    {
        Urls::pinIfNeeded();
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        // Short, stable names in polymorphic columns (audit subjects).
        Relation::enforceMorphMap([
            'user' => User::class,
            'department' => Department::class,
            'role' => Role::class,
            'app' => HubApp::class,
            'screen' => Screen::class,
            'connected_app' => ConnectedApp::class,
        ]);

        $modules = $this->app->make(ModuleRegistry::class);

        // One place decides every "can('area.action')" in the application (and, with a department or a
        // record owned by one as argument, department-scoped roles). Abilities outside the catalogue
        // fall through to ordinary policies.
        Gate::before(function (?Authenticatable $user, string $ability, array $arguments = []) {
            if (! Permissions::exists($ability)) {
                return null;
            }

            return $user instanceof User && $user->is_active && $user->hasPermission($ability, $arguments[0] ?? null);
        });

        Event::listen(SocialiteWasCalled::class, [MicrosoftExtendSocialite::class, 'handle']);

        Mail::extend('graph', fn () => new GraphTransport(
            (string) config('services.microsoft.tenant'),
            (string) config('services.microsoft.client_id'),
            (string) config('services.microsoft.client_secret'),
        ));

        foreach ($modules->all() as $module) {
            $module->boot();
        }
    }
}
