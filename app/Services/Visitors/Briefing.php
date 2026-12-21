<?php

namespace App\Services\Visitors;

use App\Models\Visitor;
use App\Services\Audit;

/**
 * The site safety briefing for visitors (fire exits, protective equipment, where not to go): a short text in Settings (company.visitor_briefing),
 * shown on the ticket with an "I have read it" button, or marked as given at the front desk. It is about safety on site, not a policy
 * acknowledgement: what is kept is only that, and when, for this visit, and it goes with the visit.
 */
class Briefing
{
    public const NONE = 'none';       // the company has no briefing

    public const MISSING = 'missing'; // not read yet

    public const OLD = 'old';         // read, but the text has changed since

    public const READ = 'read';

    /** The text in the current language. */
    public function text(): string
    {
        return trim(loc(setting('company.visitor_briefing')));
    }

    public function exists(): bool
    {
        return $this->text() !== '';
    }

    /** Changes when any language's text changes, so an acknowledgement of an older text can be told from one of today's. */
    public function version(): string
    {
        return substr(sha1((string) json_encode(setting('company.visitor_briefing'))), 0, 12);
    }

    public function status(Visitor $visitor): string
    {
        return match (true) {
            ! $this->exists() => self::NONE,
            $visitor->briefing_ack_at === null => self::MISSING,
            $visitor->briefing_hash !== $this->version() => self::OLD,
            default => self::READ,
        };
    }

    /** For every day of the pass: they read it once. @param  'self'|'desk'  $via */
    public function acknowledge(Visitor $visitor, string $via): void
    {
        if (! $this->exists()) {
            return;
        }
        $visitor->days()->update(['briefing_ack_at' => now(), 'briefing_via' => $via, 'briefing_hash' => $this->version()]);
        Audit::log('visitor.briefing', $visitor, ['via' => $via]);
        $visitor->refresh();
    }
}
