<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PublicDemo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The bar on a public demo: look at the company as somebody else, or start again with a new copy. */
class DemoController extends Controller
{
    public function become(Request $request): RedirectResponse
    {
        abort_unless(PublicDemo::on(), 404);
        $data = $request->validate(['who' => 'required|in:guest,'.implode(',', PublicDemo::PEOPLE)]);
        $locale = $request->session()->get('locale');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($locale) {
            $request->session()->put('locale', $locale);
        }
        if ($data['who'] !== 'guest') {
            Auth::login(User::where('email', $data['who'].'@helios-foods.example')->where('is_active', true)->firstOrFail());
        }

        return redirect()->route('home');
    }

    public function restart(Request $request, PublicDemo $demo): RedirectResponse
    {
        abort_unless(PublicDemo::on(), 404);
        $id = $request->attributes->get(PublicDemo::COOKIE);
        app()->terminating(fn () => $demo->forget($id)); // the session is still written to it

        return redirect()->route('home')->withoutCookie(PublicDemo::COOKIE);
    }
}
