<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * How long the Hub keeps personal data. The law (GDPR art. 5(1)(e)) says "no longer than necessary" and gives no figures, so the
 * defaults below are the Hub's own, deliberately short ones; the organisation (with its data protection officer) changes them
 * in Administration → Privacy and data. Only what the Hub itself collects is on a timer; business records (room bookings,
 * equipment history, shared boards) stay, and stop being about anybody when the person is anonymised.
 */
class Privacy
{
    /** key => default, smallest, largest, unit. A smallest of 0 means "0 switches it off". */
    public const RETENTION = [
        'visitors' => ['default' => 90, 'min' => 7, 'max' => 365, 'unit' => 'days'],
        'notifications' => ['default' => 90, 'min' => 7, 'max' => 730, 'unit' => 'days'],
        'devices' => ['default' => 90, 'min' => 30, 'max' => 365, 'unit' => 'days'],
        'onboarding' => ['default' => 180, 'min' => 30, 'max' => 730, 'unit' => 'days'],
        'leavers' => ['default' => 12, 'min' => 0, 'max' => 120, 'unit' => 'months'],
    ];

    public function __construct(private Settings $settings) {}

    public function default(string $key): int
    {
        $default = self::RETENTION[$key]['default'];

        return $key === 'visitors' ? max(self::RETENTION['visitors']['min'], (int) config('portal.visitors.retention_days', $default)) : $default;
    }

    /** The figure in force: the organisation's choice, or the default. */
    public function value(string $key): int
    {
        $set = (array) $this->settings->get('privacy.retention', []);
        $r = self::RETENTION[$key];
        if (! isset($set[$key]) || ! is_numeric($set[$key])) {
            return $this->default($key);
        }
        $v = (int) $set[$key];

        return ($v === 0 && $r['min'] === 0) ? 0 : max(max($r['min'], 1), min($r['max'], $v));
    }

    public function isCustom(string $key): bool
    {
        return $this->value($key) !== $this->default($key);
    }

    /** @param  array<string, int|string>  $values */
    public function save(array $values): void
    {
        $clean = [];
        foreach (self::RETENTION as $key => $r) {
            if (! isset($values[$key]) || ! is_numeric($values[$key])) {
                continue;
            }
            $v = (int) $values[$key];
            if (($v === 0 && $r['min'] === 0) || ($v >= max($r['min'], 1) && $v <= $r['max'])) {
                $clean[$key] = $v;
            }
        }
        // only what differs from the default is stored: the defaults keep following the Hub
        $this->settings->set('privacy.retention', array_filter($clean, fn ($v, $k) => $v !== $this->default($k), ARRAY_FILTER_USE_BOTH) ?: null);
    }

    public function reset(): void
    {
        $this->settings->set('privacy.retention', null);
    }

    /** When a deactivated person will be anonymised by the nightly job, or null when that is switched off or does not apply. */
    public function anonymiseOn(User $user): ?Carbon
    {
        $months = $this->value('leavers');
        if ($months === 0 || $user->is_active || $user->isAnonymised() || ! $user->deactivated_at) {
            return null;
        }

        return $user->deactivated_at->copy()->addMonths($months);
    }
}
