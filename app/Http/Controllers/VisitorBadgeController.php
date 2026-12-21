<?php

namespace App\Http\Controllers;

use App\Models\Visitor;
use App\Services\Assets\Qr;
use App\Services\Rooms\Zone;
use App\Services\Visitors\Invitations;
use App\Services\Visitors\Visitors;
use App\Support\MailBrand;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * The badge a visitor wears: name, company, who they visit, the day(s), and a QR code of their ticket that the front desk scans when they
 * leave. Never the plate, phone or notes. One badge (card size) or a sheet of the day's badges (A4), printed from the browser.
 */
class VisitorBadgeController extends Controller
{
    public function show(Request $request, Visitor $visitor, Visitors $visitors, Invitations $invitations, Qr $qr)
    {
        abort_unless($visitors->canSee($request->user(), $visitor) && $visitor->cancelled_at === null, 403);

        return $this->page([$this->badge($visitor, $invitations, $qr)], sheet: false, title: __('visitors.badges.title'));
    }

    public function sheet(Request $request, Visitors $visitors, Invitations $invitations, Qr $qr)
    {
        abort_unless($visitors->isFrontDesk($request->user()), 403);
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('day')) ? (string) $request->query('day') : Zone::now()->format('Y-m-d');
        $rows = Visitor::onDay($day)->live()->whereNull('left_at')->with('host:id,name')->inDayOrder()->limit(200)->get();

        return $this->page($rows->map(fn (Visitor $v) => $this->badge($v, $invitations, $qr))->all(), sheet: true,
            title: __('visitors.badges.sheet_title', ['day' => Carbon::parse($day)->locale(app()->getLocale())->isoFormat('dddd D MMMM')]));
    }

    /** @return array<string, mixed> */
    private function badge(Visitor $v, Invitations $invitations, Qr $qr): array
    {
        $v->loadMissing('host:id,name');
        $locale = app()->getLocale();
        $day = fn ($d) => Carbon::parse($d)->locale($locale)->isoFormat('ddd D MMM YYYY');
        $first = $v->days()->min('expected_on');
        $valid = $v->isPass() && $v->pass_until
            ? __('visitors.badges.valid_range', ['from' => $day($first), 'until' => $day($v->pass_until)])
            : __('visitors.badges.valid', ['day' => $day($v->expected_on)]);

        return [
            'name' => $v->name, 'company' => $v->company, 'host' => $v->host?->name, 'valid' => $valid, 'number' => $v->badge, 'code' => $v->codeLabel(),
            'qr' => $qr->available() ? $qr->svg($invitations->url($v), 220, __('visitors.badges.qr_alt')) : null,
        ];
    }

    private function page(array $badges, bool $sheet, string $title)
    {
        return response()->view('visitors.badge', [
            'badges' => $badges, 'sheet' => $sheet, 'title' => $title, 'brand' => app(MailBrand::class)->data(),
        ])->withHeaders(['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex']);
    }
}
