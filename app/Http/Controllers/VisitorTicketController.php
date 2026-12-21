<?php

namespace App\Http\Controllers;

use App\Models\Visitor;
use App\Services\Assets\Qr;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Briefing;
use App\Services\Visitors\Invitations;
use App\Services\Visitors\Visitors;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The ticket a visitor shows at the front desk: reached by a secret address (from the invitation email), no sign-in. The page says
 * only what the visitor needs (their own name, the day, where to go, a code). Nothing about the host's number, plate or notes.
 * The front desk, signed in, sees the same address as a visitor card with a one-tap "arrived".
 */
class VisitorTicketController extends Controller
{
    public function show(Request $request, string $token, Visitors $visitors, Invitations $invitations, Qr $qr, Briefing $briefing): Response
    {
        $visitor = $this->find($token);
        $this->useVisitorsLanguage($request, $visitor);

        $today = Zone::now()->format('Y-m-d');
        $state = match (true) {
            $visitor->cancelled_at !== null => 'cancelled',
            $visitor->expected_on->format('Y-m-d') < Zone::now()->subDay()->format('Y-m-d') => 'expired',
            default => 'valid',
        };
        $url = $invitations->url($visitor);
        $desk = $visitors->isFrontDesk($request->user());

        return response()->view('visitors.ticket', [
            'visitor' => $visitor->loadMissing('host:id,name'), 'state' => $state, 'desk' => $desk, 'url' => $url,
            'qr' => $state === 'valid' && $qr->available() ? $qr->svg($url, 260, __('visitors.ticket.qr_alt')) : null,
            'isToday' => $visitor->expected_on->format('Y-m-d') === $today,
            'when' => $visitor->expected_on->copy()->locale(app()->getLocale())->isoFormat('dddd D MMMM YYYY'),
            'address' => loc(setting('company.address')), 'info' => loc(setting('company.visitor_info')),
            'briefing' => $briefing->text(), 'briefingStatus' => $briefing->status($visitor),
            'first' => $visitor->isPass() ? $visitor->days()->min('expected_on') : null,
            'title' => __('visitors.ticket.title'), 'noindex' => true,
        ])->withHeaders(['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Referrer-Policy' => 'no-referrer']);
    }

    /** The front desk taps "Arrived" on the visitor card. */
    public function arrived(Request $request, string $token, Visitors $visitors): RedirectResponse
    {
        $visitor = $this->find($token);
        $visitors->checkIn($request->user(), $visitor);

        return redirect()->route('visitors.ticket', $token)->with('status', __('visitors.checked_in', ['name' => $visitor->name]));
    }

    /** The visitor says they have read the safety briefing. The secret address is the proof of who they are. */
    public function briefing(Request $request, string $token, Briefing $briefing): RedirectResponse
    {
        $visitor = $this->find($token);
        abort_if($visitor->cancelled_at !== null || ! $briefing->exists(), 404);
        $briefing->acknowledge($visitor, 'self');

        return redirect()->route('visitors.ticket', $token); // the page itself says when it was read
    }

    private function find(string $token): Visitor
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{'.Visitor::TOKEN_LENGTH.'}$/', $token) === 1, 404);

        return Visitor::ticketRow($token) ?? abort(404);
    }

    /** A visitor who has not chosen a language sees the page in the language of their invitation. */
    private function useVisitorsLanguage(Request $request, Visitor $visitor): void
    {
        if (! $request->user() && ! $request->session()->has('locale') && $visitor->locale && in_array($visitor->locale, ui_locales(), true)) {
            app()->setLocale($visitor->locale);
        }
    }
}
