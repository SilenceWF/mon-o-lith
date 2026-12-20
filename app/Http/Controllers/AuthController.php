<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class AuthController extends Controller
{
    public function show(Request $request)
    {
        $this->rememberReturn($request);

        return view('auth.login', [
            'localAuth' => config('portal.local_auth'),
            'microsoft' => filled(config('services.microsoft.client_id')),
        ]);
    }

    public function login(Request $request)
    {
        abort_unless(config('portal.local_auth'), 404);

        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $email = Str::lower($data['email']);
        // Three limits, so that neither one password tried on many accounts (one IP) nor one account hit from many
        // addresses gets past them: per account and address, per address, and per account.
        $limits = [
            ['login:'.$email.'|'.$request->ip(), 5, 300],
            ['login-ip:'.$request->ip(), 30, 300],
            ['login-account:'.$email, 20, 900],
        ];
        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages(['email' => __('ui.auth.throttled', ['seconds' => RateLimiter::availableIn($key)])]);
            }
        }

        if (! Auth::attempt(['email' => $email, 'password' => $data['password'], 'is_active' => true], true)) {
            foreach ($limits as [$key, , $decay]) {
                RateLimiter::hit($key, $decay);
            }
            Audit::log('auth.login_failed', null, ['who' => Audit::pseudonym($email)]);
            throw ValidationException::withMessages(['email' => __('ui.auth.failed')]);
        }

        RateLimiter::clear($limits[0][0]);

        return $this->signedIn($request, 'local');
    }

    public function redirectToMicrosoft(Request $request)
    {
        abort_unless(filled(config('services.microsoft.client_id')), 404);
        $this->rememberReturn($request);

        return Socialite::driver('microsoft')->redirect();
    }

    public function microsoftCallback(Request $request)
    {
        abort_unless(filled(config('services.microsoft.client_id')), 404);

        try {
            $ms = Socialite::driver('microsoft')->user();
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('login')->withErrors(['email' => __('ui.auth.sso_failed')]);
        }

        $email = Str::lower((string) ($ms->getEmail() ?: ($ms->user['userPrincipalName'] ?? '')));
        // The Microsoft account id is the identity. An address only links a first sign-in to a roster entry, and only
        // when sign-in is pinned to the company's tenant: with "common" anybody's tenant can send any address, and a
        // person already linked to one Microsoft account is never taken over by another that carries their address.
        $user = User::where('microsoft_id', $ms->getId())->first();
        if (! $user && $email && $this->tenantIsPinned()) {
            $candidate = User::where('email', $email)->first();
            $user = $candidate && blank($candidate->microsoft_id) ? $candidate : null;
        }

        if (! $user || ! $user->is_active) {
            Audit::log('auth.sso_rejected', null, ['who' => Audit::pseudonym((string) $email)]);

            return redirect()->route('login')->withErrors(['email' => __('ui.auth.not_in_roster', ['email' => $email])]);
        }

        $user->forceFill(['microsoft_id' => $ms->getId()])->save();
        Auth::login($user, true);

        return $this->signedIn($request, 'microsoft');
    }

    private function tenantIsPinned(): bool
    {
        return ! in_array((string) config('services.microsoft.tenant'), ['', 'common', 'organizations', 'consumers'], true);
    }

    public function logout(Request $request)
    {
        Audit::log('auth.logout', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    /** Guests may switch language too; the choice is kept in the session and, once signed in, on the account. */
    public function locale(Request $request)
    {
        $data = $request->validate(['locale' => 'required|string|max:5']);
        if (in_array($data['locale'], ui_locales(), true)) {
            $request->session()->put('locale', $data['locale']);
            $request->user()?->forceFill(['locale' => $data['locale']])->save();
        }

        return back();
    }

    /** Light, dark or follow the device. Kept on the account so it follows the person (guests keep it in the browser). */
    public function theme(Request $request)
    {
        $data = $request->validate(['theme' => 'required|in:'.implode(',', User::THEMES)]);
        $request->user()?->forceFill(['theme' => $data['theme']])->save();

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    /**
     * "Sign in, then bring me back to where I was": accepts only a path on this site
     * (never a full address), so the sign-in page cannot be used to send people elsewhere.
     */
    private function rememberReturn(Request $request): void
    {
        $return = $request->query('return');
        if (is_string($return) && str_starts_with($return, '/') && ! str_starts_with($return, '//') && ! str_contains($return, '\\')) {
            $request->session()->put('url.intended', url($return));
        }
    }

    private function signedIn(Request $request, string $method)
    {
        $request->session()->regenerate();
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();
        if ($user->locale) {
            $request->session()->put('locale', $user->locale);
        }
        Audit::log('auth.login', $user, ['method' => $method]);

        return redirect()->intended(route('home'));
    }
}
