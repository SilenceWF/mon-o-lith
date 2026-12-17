<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Packs\PackException;
use App\Packs\PackLoader;
use App\Support\Settings;
use App\Support\SetupToken;
use App\Support\SystemCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * First-run screen, available only until a company pack has been installed, and only with the setup code
 * (see App\Support\SetupToken): it creates the first administrator.
 */
class SetupController extends Controller
{
    public function show(Settings $settings)
    {
        if ($settings->installed()) {
            return redirect()->route('login');
        }

        return view('setup', ['hasDemo' => is_file(base_path('packs/demo/pack.yaml'))]);
    }

    public function install(Request $request, PackLoader $loader, Settings $settings, SetupToken $token)
    {
        // Fail closed: never open the door because something could not be read.
        abort_if($settings->installed() || $settings->unavailable(), 403);
        try {
            $anyone = User::query()->exists();
        } catch (Throwable) {
            abort(503);
        }
        abort_if($anyone, 403);

        $key = 'setup:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['token' => __('ui.auth.throttled', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        if (! $token->matches($request->input('token'))) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['token' => __('pack.setup.bad_token')]);
        }

        // The demo has well-known passwords, so it is installed only when asked for explicitly.
        $useDemo = $request->boolean('demo');
        $request->validate(['pack' => ($useDemo ? 'nullable' : 'required').'|file|mimes:zip|max:51200']);
        if (! $useDemo && ($missing = app(SystemCheck::class)->missingFor('zip'))) {
            return back()->withErrors(['pack' => __('admin.system.missing', ['ext' => implode(', ', $missing)])]);
        }

        try {
            $summary = $loader->install($useDemo ? base_path('packs/demo') : $request->file('pack')->getRealPath());
        } catch (PackException $e) {
            return back()->withErrors($e->errors);
        }
        $token->forget();

        return redirect()->route('login')->with('status', __('pack.installed', $summary));
    }
}
