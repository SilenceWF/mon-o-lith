<?php

namespace App\Services\Visitors;

use App\Mail\Visitors\VisitorInvitation;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Audit;
use App\Services\Rooms\Zone;
use App\Support\MailStatus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Invitations for visitors: a ticket (a secret address with a QR code) that the visitor shows at the front desk, sent by email
 * or copied by the host. Who may send is the same as who may change the visit; the number per host and day is limited so the
 * Hub cannot be used to send mail to strangers in bulk.
 */
class Invitations
{
    public function __construct(private Visitors $visitors, private MailStatus $mail) {}

    public function canSendMail(): bool
    {
        return $this->mail->canSend();
    }

    /** How many invitations one person may send per day. */
    public function dailyLimit(): int
    {
        return max(1, (int) config('portal.visitors.invites_per_day', 30));
    }

    public function url(Visitor $visitor): string
    {
        return route('visitors.ticket', ['token' => $visitor->ensureTicket()->token]);
    }

    /**
     * Email the invitation to the address on the visit.
     *
     * @throws ValidationException when it cannot be sent (no address, mail not set up, limit reached, mail server refused)
     */
    public function send(User $by, Visitor $visitor): Visitor
    {
        abort_unless($this->visitors->canChange($by, $visitor), 403);
        if (blank($visitor->email)) {
            throw ValidationException::withMessages(['email' => __('visitors.invite.errors.no_email')]);
        }
        if (! $this->mail->canSend()) {
            throw ValidationException::withMessages(['email' => __('visitors.invite.errors.mail_off')]);
        }
        // A pass for many days is one invitation.
        $sentToday = Visitor::where('host_id', $visitor->host_id)->where('invited_at', '>=', Zone::now()->startOfDay()->utc())->get(['id', 'pass_id'])->unique(fn (Visitor $v) => $v->pass_id ?? 'v'.$v->id)->count();
        if ($sentToday >= $this->dailyLimit() && ! ($visitor->invited_at && $visitor->invited_at->gte(Zone::now()->startOfDay()->utc()))) {
            throw ValidationException::withMessages(['email' => __('visitors.invite.errors.limit', ['max' => $this->dailyLimit()])]);
        }

        $visitor->ensureTicket()->loadMissing('host');
        try {
            Mail::to($visitor->email)->send(new VisitorInvitation($visitor, $this->url($visitor)));
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['email' => __('visitors.invite.errors.failed')]);
        }
        $visitor->days()->update(['invited_at' => now()]);
        $visitor->refresh();
        Audit::log('visitor.invited', $visitor, ['by' => $by->id]);

        return $visitor;
    }

    /**
     * Find a visit from what a scanner or a person typed at the front desk: the ticket address, the long secret, or the short code.
     */
    public function lookup(string $input): ?Visitor
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }
        if (preg_match('~(?:^|/)v/([A-Za-z0-9]{'.Visitor::TOKEN_LENGTH.'})(?:[/?#]|$)~', $input, $m) || preg_match('/^([A-Za-z0-9]{'.Visitor::TOKEN_LENGTH.'})$/', $input, $m)) {
            return Visitor::ticketRow($m[1]);
        }
        $code = strtoupper(preg_replace('/[\s-]+/', '', $input));
        if (preg_match('/^['.Visitor::CODE_ALPHABET.']{6}$/', $code)) {
            return Visitor::pick(Visitor::where('code', $code)->get(), Zone::now()->format('Y-m-d'));
        }

        return null;
    }
}
